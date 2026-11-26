<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\NexoSso\NexoAuthMode;
use App\Services\NexoSso\NexoSsoFlows;
use App\Services\NexoSso\NexoSsoLinkRefusedException;
use App\Services\NexoSso\NexoSsoRequest;
use App\Services\NexoSso\NexoSsoRevocations;
use App\Services\NexoSso\NexoSsoService;
use App\Services\NexoSso\NexoSsoSession;
use App\Services\NexoSso\NexoSsoUserResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * The Nexo ID client endpoints (nexo-sso-client v2). Identical in every tool:
 * what differs per tool lives in config('nexo-sso.home') and the
 * silent exclusions (adaptation points), and in NexoSsoUserResolver::newUser().
 */
class NexoSsoController extends Controller
{
    /** Provider errors that mean "there is no Nexo ID session" after prompt=none. */
    private const NO_SESSION_ERRORS = ['login_required', 'interaction_required'];

    /** Re-validation retry after a provider hiccup (seconds). */
    private const RECHECK_RETRY = 300;

    /** Interactive sign-in ("Continue with Nexo ID"). Back to url.intended, else the panel. */
    public function redirect(Request $request, NexoSsoService $sso, NexoSsoFlows $flows): RedirectResponse
    {
        abort_unless(config('nexo-sso.enabled'), 404); // AC-CFG-1 (defense in depth)

        try {
            $url = $this->authorizeUrl($request, $sso, $flows, NexoSsoFlows::INTERACTIVE);
        } catch (Throwable) {
            // Provider unreachable: friendly failure, never a 500. (AC-DEGRADE-2)
            return $this->failed(__('Sign-in with Nexo ID is temporarily unavailable. Please try again later.'));
        }

        return redirect()->away($url);
    }

    /**
     * Silent attempt (OIDC prompt=none): same authorize request plus
     * `prompt=none`, marked in the session so it runs at most once per session
     * (the NexoSsoSilentLogin middleware checks the mark BEFORE redirecting
     * here — no retry loop). `?to=` is the page the attempt started from.
     * Every failure here is invisible by design: the user never asked for
     * anything, so on any hiccup they stay on that page. (AC-SILENT-1, AC-SILENT-2)
     */
    public function silent(Request $request, NexoSsoService $sso, NexoSsoFlows $flows): RedirectResponse
    {
        abort_unless(config('nexo-sso.enabled') && config('nexo-sso.silent'), 404);

        // Idempotent (the middleware already set it); also covers direct hits.
        $request->session()->put('nexo_sso.silent_attempted', true);

        $to = NexoSsoRequest::safePath($request->query('to'));

        try {
            $url = $this->authorizeUrl($request, $sso, $flows, NexoSsoFlows::SILENT, return: $to, prompt: 'none');
        } catch (Throwable) {
            // Provider unreachable: back to the page, no error UI.
            return $this->silentFallback($to);
        }

        return redirect()->away($url);
    }

    /**
     * Entry from another Nexo app: GET /auth/nexo/enter?to=/path. Signed in →
     * `to`. Guest → authorize WITHOUT prompt: 0 clicks with a live Nexo ID
     * session, the Nexo ID login otherwise — and back to `to` either way. `to`
     * must be a path of this origin; anything else lands on the panel.
     *
     * A signed-in session Nexo ID does not govern (a password login) goes
     * through Nexo ID too in transition/sso: entering "with Nexo ID" is how an
     * unlinked account gets linked. In local mode it's simply let in. (AC-ENTER)
     */
    public function enter(Request $request, NexoSsoService $sso, NexoSsoFlows $flows): RedirectResponse
    {
        abort_unless(config('nexo-sso.enabled'), 404);

        $to = NexoSsoRequest::safePath($request->query('to')) ?? NexoSsoRequest::home();

        if (Auth::check() && (NexoSsoSession::isSso($request) || NexoAuthMode::isLocal())) {
            return redirect()->to(url($to));
        }

        try {
            $url = $this->authorizeUrl($request, $sso, $flows, NexoSsoFlows::INTERACTIVE, return: $to);
        } catch (Throwable) {
            return $this->failed(__('Sign-in with Nexo ID is temporarily unavailable. Please try again later.'));
        }

        return redirect()->away($url);
    }

    /**
     * Periodic re-validation, started by NexoSsoSessionGuard on a GET page
     * navigation: authorize with prompt=none, back to `to`. (AC-RECHECK)
     */
    public function recheck(Request $request, NexoSsoService $sso, NexoSsoFlows $flows): RedirectResponse
    {
        abort_unless(config('nexo-sso.enabled'), 404);

        $to = NexoSsoRequest::safePath($request->query('to')) ?? NexoSsoRequest::home();

        if ((int) config('nexo-sso.recheck_minutes') <= 0) {
            return redirect()->to(url($to)); // re-validation is off: nothing to do
        }

        // Other tabs navigating during this bounce wait for it instead of
        // starting their own. (NexoSsoSessionGuard)
        $request->session()->put(NexoSsoSession::RECHECK_STARTED_AT, now()->getTimestamp());

        try {
            $url = $this->authorizeUrl($request, $sso, $flows, NexoSsoFlows::RECHECK, return: $to, prompt: 'none');
        } catch (Throwable) {
            NexoSsoSession::deferRecheck($request, self::RECHECK_RETRY); // fail-open (R8)

            return redirect()->to(url($to));
        }

        return redirect()->away($url);
    }

    /**
     * Provider redirected back. Resolves by the mode saved with the state:
     * interactive or silent sign-in, or the re-validation of a signed-in
     * session. An unknown, replayed or foreign state never signs anyone in or
     * out. (AC-FLOW-2, AC-RECHECK)
     */
    public function callback(Request $request, NexoSsoService $sso, NexoSsoFlows $flows, NexoSsoUserResolver $resolver): RedirectResponse
    {
        abort_unless(config('nexo-sso.enabled'), 404); // AC-CFG-1 (defense in depth)

        $flow = $flows->pull($request, (string) $request->query('state', ''));

        if ($flow === null) {
            if (Auth::check()) {
                return redirect()->to($this->home()); // a stale tab's answer: nothing changes
            }

            return $this->failed(__('The sign-in request could not be validated. Please try again.'));
        }

        if ($flow['mode'] === NexoSsoFlows::RECHECK) {
            return $this->completeRecheck($request, $sso, $flow);
        }

        return $this->completeSignIn($request, $sso, $resolver, $flow, $flow['mode'] === NexoSsoFlows::SILENT);
    }

    /**
     * Local logout with RP-initiated (front-channel) central logout. Ends the
     * tool session first, then — when SSO is enabled and the provider advertises
     * an end_session_endpoint — hands the browser off to it so the Nexo ID
     * session ends too, and Nexo ID tells every other tool of this device over
     * the back channel. Nexo ID returns the browser to post_logout_redirect_uri
     * (default: this tool's signed-out screen). Best-effort: a provider hiccup
     * never blocks the local logout that already happened. (AC-LOGOUT-1)
     */
    public function logout(Request $request, NexoSsoService $sso): RedirectResponse
    {
        $idTokenHint = (string) $request->session()->get(NexoSsoSession::ID_TOKEN, '');

        // A logout must stick: the fresh session carries the silent mark, so
        // the next guest page doesn't sign the user straight back in. (AC-SILENT-5)
        NexoSsoSession::end($request);

        if (config('nexo-sso.enabled')) {
            try {
                $endSessionUrl = $sso->buildEndSessionUrl($idTokenHint !== '' ? $idTokenHint : null);
                if ($endSessionUrl !== null) {
                    return redirect()->away($endSessionUrl);
                }
            } catch (Throwable) {
                // Provider unreachable while building the URL: fall back to the
                // local post-logout page — the tool session is already gone.
            }
        }

        return redirect()->route('login');
    }

    /**
     * "You signed out of all of Nexo" (reason=signed_out) or "Your Nexo ID
     * session ended" (reason=ended). Never cached (the back button must not
     * bring a signed-in page back) and never indexed. (AC-SIGNEDOUT)
     */
    public function signedOut(Request $request): Response
    {
        abort_unless(config('nexo-sso.enabled'), 404);

        $reason = $request->query('reason') === 'ended' ? 'ended' : 'signed_out';

        return response()
            ->view('nexo-sso.signed-out', ['reason' => $reason])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Back-channel logout (OIDC Back-Channel Logout 1.0): Nexo ID POSTs a
     * signed logout_token server to server. Stateless (no session, no CSRF, no
     * cookies). 200 empty = revoked; 400 = not a valid token; 501 = switched
     * off; 503 = valid, but the revocation could not be stored (the provider
     * retries the same token, so its jti is released). Always no-store. (AC-BCL-C)
     */
    public function backchannel(Request $request, NexoSsoService $sso, NexoSsoRevocations $revocations): Response|JsonResponse
    {
        abort_unless(config('nexo-sso.enabled'), 404);

        $headers = ['Cache-Control' => 'no-store'];

        if (! config('nexo-sso.backchannel')) {
            return response()->json(['error' => 'backchannel_logout_disabled'], 501, $headers);
        }

        try {
            $claims = $sso->validateLogoutToken((string) $request->input('logout_token', ''));
        } catch (Throwable) {
            return response()->json(['error' => 'invalid_request'], 400, $headers);
        }

        $sid = is_string($claims['sid'] ?? null) ? $claims['sid'] : null;
        $sub = is_string($claims['sub'] ?? null) ? $claims['sub'] : null;

        try {
            $revocations->revoke($sid, $sub);
        } catch (Throwable $e) {
            report($e);
            $sso->releaseLogoutToken($claims);

            return response()->json(['error' => 'temporarily_unavailable'], 503, $headers);
        }

        return response('', 200, $headers);
    }

    /**
     * Interactive or silent sign-in. Interactive failures go to the login page
     * with a `nexo_sso` error; silent ones are invisible (back to where the
     * visitor was going).
     *
     * @param  array{mode: string, verifier: string, nonce: string, return: ?string}  $flow
     */
    private function completeSignIn(Request $request, NexoSsoService $sso, NexoSsoUserResolver $resolver, array $flow, bool $silent): RedirectResponse
    {
        // OIDC error response — the provider declined without issuing a code.
        // After a silent attempt, `login_required`/`interaction_required` is the
        // NORMAL "no Nexo ID session" answer: stay guest, keep the once-per-
        // session mark, continue to the destination with no error UI. (AC-SILENT-2)
        if ($request->filled('error') || ! $request->filled('code')) {
            return $silent
                ? $this->silentFallback($flow['return'])
                : $this->failed(__('Sign-in with Nexo ID failed. Please try again.'));
        }

        try {
            $tokens = $sso->exchangeCode((string) $request->query('code'), $flow['verifier']);
            $idToken = (string) ($tokens['id_token'] ?? '');
            $claims = $sso->validateIdToken($idToken, $flow['nonce']); // AC-FLOW-3, AC-NONCE-1
            $user = $resolver->resolve($claims);
        } catch (NexoSsoLinkRefusedException) {
            return $silent
                ? $this->silentFallback($flow['return']) // they'll see it if they sign in interactively
                : $this->failed(__('An account with this email already exists. Verify your email on Nexo ID first.')); // AC-LINK-2
        } catch (Throwable $e) {
            // Invalid token or provider down mid-flow: safe error, no session. (AC-FLOW-3, AC-DEGRADE-2)
            report($e);

            return $silent
                ? $this->silentFallback($flow['return'])
                : $this->failed(__('Sign-in with Nexo ID failed. Please try again.'));
        }

        // Tool-owned session, never a tool "remember me": Nexo ID governs how
        // long the person stays signed in. (AC-SESS-1)
        Auth::login($user);
        $request->session()->regenerate();

        // sub/sid for the guard, the raw id_token for the logout hint. (AC-LOGOUT-1)
        NexoSsoSession::establish($request, $claims, $idToken);

        // Silent: a deep link `auth` saved before (url.intended) wins over the
        // page the attempt started from. (AC-SILENT-6)
        if ($silent) {
            return redirect()->intended(url($flow['return'] ?? NexoSsoRequest::home()));
        }

        if ($flow['return'] !== null) {
            $request->session()->forget('url.intended');

            return redirect()->to(url($flow['return']));
        }

        return redirect()->intended($this->home());
    }

    /**
     * Re-validation result: same person → renew the check and adopt the sid;
     * no Nexo ID session or another person → close the local session ("Your
     * Nexo ID session ended"); anything else (the provider misbehaving) keeps
     * the session and retries later — fail-open. (AC-RECHECK)
     *
     * @param  array{mode: string, verifier: string, nonce: string, return: ?string}  $flow
     */
    private function completeRecheck(Request $request, NexoSsoService $sso, array $flow): RedirectResponse
    {
        $return = url($flow['return'] ?? NexoSsoRequest::home());

        if (in_array((string) $request->query('error'), self::NO_SESSION_ERRORS, true)) {
            NexoSsoSession::end($request);

            return redirect()->route('nexo-sso.signed-out', ['reason' => 'ended']);
        }

        // Any other error, or no code at all: the provider misbehaved, not the
        // session. Keep it and try again later.
        if ($request->filled('error') || ! $request->filled('code')) {
            NexoSsoSession::deferRecheck($request, self::RECHECK_RETRY);

            return redirect()->to($return);
        }

        try {
            $tokens = $sso->exchangeCode((string) $request->query('code'), $flow['verifier']);
            $idToken = (string) ($tokens['id_token'] ?? '');
            $claims = $sso->validateIdToken($idToken, $flow['nonce']);
        } catch (Throwable $e) {
            report($e);
            NexoSsoSession::deferRecheck($request, self::RECHECK_RETRY);

            return redirect()->to($return);
        }

        $expected = NexoSsoSession::sub($request);
        if ($expected === null || ! hash_equals($expected, (string) ($claims['sub'] ?? ''))) {
            // Nexo ID is now signed in as somebody else: this session is not theirs.
            NexoSsoSession::end($request);

            return redirect()->route('nexo-sso.signed-out', ['reason' => 'ended']);
        }

        NexoSsoSession::renew($request, $claims, $idToken);

        return redirect()->to($return);
    }

    /** Starts a flow (state + PKCE + nonce + mode) and returns the provider URL. (AC-FLOW-1) */
    private function authorizeUrl(Request $request, NexoSsoService $sso, NexoSsoFlows $flows, string $mode, ?string $return = null, ?string $prompt = null): string
    {
        $flow = $flows->start($request, $mode, $return);

        return $sso->buildAuthorizeUrl($flow['state'], $flow['challenge'], $flow['nonce'], $prompt); // discovery may hit the network
    }

    /**
     * A silent attempt that didn't sign anyone in: back to the page it started
     * from (the public root for a direct hit — the panel would bounce a guest
     * straight into a sign-in). Never spends url.intended: a deep link saved
     * before stays for the real sign-in. (AC-SILENT-10)
     */
    private function silentFallback(?string $return): RedirectResponse
    {
        return redirect()->to(url($return ?? '/'));
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['nexo_sso' => $message]);
    }

    private function home(): string
    {
        return url(NexoSsoRequest::home());
    }
}
