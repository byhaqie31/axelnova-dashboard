<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The client-facing submit on /feedback/{token}. Two things are always
 * required: the overall score and a line on what we got right (`praise`) —
 * every review then carries the quote the wall would print. The dimensions,
 * NPS and "where to improve" stay optional so a hurried client can still
 * finish. Opting in to the wall also demands the name to publish under.
 */
class PublicFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the unguessable token is the credential
    }

    public function rules(): array
    {
        return [
            'overall' => ['required', 'integer', 'between:1,5'],
            'rating_design' => ['nullable', 'integer', 'between:1,5'],
            'rating_communication' => ['nullable', 'integer', 'between:1,5'],
            'rating_delivery' => ['nullable', 'integer', 'between:1,5'],
            'rating_value' => ['nullable', 'integer', 'between:1,5'],
            'nps' => ['nullable', 'integer', 'between:0,10'],
            'praise' => ['required', 'string', 'max:2000'],
            'improve' => ['nullable', 'string', 'max:2000'],
            'publish_consent' => ['boolean'],
            'attribution_name' => [
                Rule::requiredIf(fn () => $this->boolean('publish_consent')),
                'nullable', 'string', 'max:255',
            ],
            'attribution_role' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'attribution_name.required' => 'Add the name to publish under (or turn off the publish permission).',
            'praise.required' => 'Tell us in a line what worked — even a short answer helps.',
        ];
    }
}
