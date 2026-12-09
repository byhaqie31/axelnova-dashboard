<?php

namespace App\Http\Requests\Admin;

use App\Models\Feedback;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Admin edit / moderate. Status can arrive here too, but the controller runs
 * the resulting row through the same publish guard as the /status endpoint —
 * publishing an incomplete or non-consented review is rejected on every path.
 *
 * Consent switched on here is permission the client gave elsewhere (WhatsApp,
 * a call): switching it ON needs the name they approved and a quote. The rule
 * judges what a save CHANGES, not the row as it stands — an older review that
 * was consented without a quote (the client form allowed it before the quote
 * became compulsory) still saves; it just can't be published.
 */
class AdminFeedbackUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route group enforces auth:sanctum + cockpit
    }

    public function rules(): array
    {
        return [
            'order_id' => [
                'nullable', 'integer', 'exists:orders,id',
                Rule::unique('feedback', 'order_id')
                    ->whereNull('deleted_at')
                    ->ignore($this->route('feedback')),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'project_label' => ['nullable', 'string', 'max:255'],

            'overall' => ['nullable', 'integer', 'between:1,5'],
            'rating_design' => ['nullable', 'integer', 'between:1,5'],
            'rating_communication' => ['nullable', 'integer', 'between:1,5'],
            'rating_delivery' => ['nullable', 'integer', 'between:1,5'],
            'rating_value' => ['nullable', 'integer', 'between:1,5'],
            'nps' => ['nullable', 'integer', 'between:0,10'],
            'praise' => ['nullable', 'string', 'max:2000'],
            'improve' => ['nullable', 'string', 'max:2000'],

            'publish_consent' => ['sometimes', 'boolean'],
            'attribution_name' => ['nullable', 'string', 'max:255'],
            'attribution_role' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:pending,approved,published,archived'],
            'featured' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Feedback $feedback */
            $feedback = $this->route('feedback');
            $after = fn (string $key) => $this->exists($key) ? $this->input($key) : $feedback->{$key};
            $consentAfter = $this->has('publish_consent') ? $this->boolean('publish_consent') : $feedback->publish_consent;

            // Switching consent ON: the name they approved + a quote to publish.
            if ($consentAfter && ! $feedback->publish_consent) {
                if (blank($after('attribution_name'))) {
                    $validator->errors()->add('attribution_name', 'Add the name the client approved to publish under (or leave consent off).');
                }
                if (blank($after('praise'))) {
                    $validator->errors()->add('publish_consent', 'This review has no quote, so there’s nothing to publish — leave consent off.');
                }

                return;
            }

            // Consent stays on: the approved name can't be removed (re-sending
            // an empty name that was never set changes nothing and passes).
            if ($consentAfter && $this->exists('attribution_name')
                && blank($this->input('attribution_name')) && filled($feedback->attribution_name)) {
                $validator->errors()->add('attribution_name', 'A consented review keeps the name the client approved — edit it, or turn consent off.');
            }
        }];
    }
}
