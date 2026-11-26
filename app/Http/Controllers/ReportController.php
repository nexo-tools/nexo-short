<?php

namespace App\Http\Controllers;

use App\Mail\LinkReported;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public abuse report channel on the short host (ADR-005 §7): no auth, rate
 * limited, cookieless (so validation is handled inline — there is no session to
 * flash errors to). Reachable from the branded 404 and the landing. noindex.
 */
class ReportController extends Controller
{
    public function show(Request $request): Response
    {
        $slug = $request->query('slug', '');

        return response()->view('report', [
            // From the broken-link page (?slug=): the person should not have to
            // retype the link they were just told does not work.
            'slug' => is_string($slug) ? mb_substr(trim($slug), 0, 32) : '',
            'sent' => false,
            'invalid' => false,
            'reasons' => self::reasons(),
        ]);
    }

    /**
     * The reasons of config('nexo.report_reasons') in the visitor's language.
     * The config keeps the stored keys (and the English labels the operator's
     * mail shows); the labels a visitor reads are literal __() strings here so
     * the translation generator sees them — `__($label)` on a config value never
     * reached es/pt (H-nexoshort-07).
     *
     * @return array<string, string>
     */
    public static function reasons(): array
    {
        $labels = [
            'malicious' => __('Malicious or scam'),
            'spam' => __('Spam'),
            'abusive' => __('Abusive content'),
            'broken' => __('Broken link'),
            'other' => __('Other'),
        ];

        $reasons = [];
        foreach ((array) config('nexo.report_reasons') as $key => $label) {
            $reasons[(string) $key] = $labels[$key] ?? (string) $label;
        }

        return $reasons;
    }

    public function store(Request $request): Response
    {
        $validator = Validator::make($request->all(), [
            'slug' => ['required', 'string', 'max:32'],
            'reason' => ['required', Rule::in(array_keys(config('nexo.report_reasons')))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return response()->view('report', [
                'slug' => is_string($request->input('slug')) ? (string) $request->input('slug') : '',
                'sent' => false,
                'invalid' => true,
                'reasons' => self::reasons(),
            ], 422);
        }

        $report = Report::create($validator->validated() + ['created_at' => now()]);

        // The backlog item ADR-005 left open. A report used to be a row in a
        // table nobody polled, which for an abuse channel means it may as well
        // not exist. The form stays anonymous and gets no acknowledgement of
        // its own: the mail goes to the operator, never back to the reporter.
        Mail::to(config('nexo.support_email'))->queue(new LinkReported($report));

        return response()->view('report', ['slug' => '', 'sent' => true, 'invalid' => false, 'reasons' => self::reasons()]);
    }
}
