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
 * a call): it needs the name they approved and a quote, judged on the row as
 * it will be after this save — the request may carry only some fields.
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

            if (! ($this->has('publish_consent') ? $this->boolean('publish_consent') : $feedback->publish_consent)) {
                return;
            }

            if (blank($after('attribution_name'))) {
                $validator->errors()->add('attribution_name', 'Add the name the client approved to publish under (or turn consent off).');
            }
            if (blank($after('praise'))) {
                $validator->errors()->add('publish_consent', 'This review has no quote to publish — turn consent off.');
            }
        }];
    }
}
