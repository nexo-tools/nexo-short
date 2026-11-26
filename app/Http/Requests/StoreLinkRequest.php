<?php

namespace App\Http\Requests;

use App\Rules\LinkTargetUrl;
use App\Rules\NotFlaggedTargetUrl;
use App\Rules\ReservedSlug;
use Illuminate\Foundation\Http\FormRequest;

class StoreLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * «ejemplo.com» used to be rejected by the browser's own type="url" check
     * (H-nexoshort-08): a bare host gets https:// in front. Anything that
     * already names a scheme (https:, javascript:, mailto:…) is left alone so
     * LinkTargetUrl still rejects every non-web scheme (ADR-005 §3).
     */
    protected function prepareForValidation(): void
    {
        $target = $this->input('target_url');
        if (! is_string($target)) {
            return; // the rules reject a non-string as it is
        }

        $target = trim($target);
        if ($target !== '' && preg_match('#^[a-z][a-z0-9+.-]*:(?!\d)#i', $target) !== 1 && ! str_starts_with($target, '//')) {
            $target = 'https://'.$target;
        }

        $this->merge(['target_url' => $target]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'target_url' => ['required', 'string', 'max:2048', new LinkTargetUrl, new NotFlaggedTargetUrl],
            // Optional custom slug: format + reserved-word check + uniqueness.
            'custom_slug' => ['nullable', 'string', new ReservedSlug, 'unique:links,slug'],
        ];
    }

    /**
     * The framework's messages exist only in English here and name the field
     * «custom slug»: every message the form can show is a whole sentence of
     * this tool, in the person's language (H-nexoshort-08).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_url.required' => __('Paste the address the short link should open.'),
            'target_url.string' => __('That does not look like a web address. Paste the full URL, for example https://example.com/page.'),
            'target_url.max' => __('That address is too long: 2,048 characters at most.'),
            'custom_slug.string' => __('The end of the short link takes 3 to 32 characters: letters, numbers, hyphens (-) and underscores (_).'),
            'custom_slug.unique' => __('That short link is already taken. Try another ending.'),
        ];
    }
}
