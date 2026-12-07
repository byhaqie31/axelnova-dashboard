<?php

namespace App\Http\Requests\Admin;

use App\Models\Quotation;
use App\Services\Quoting\PaymentPlan;
use App\Services\Quoting\PricingEngine;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Validate against the merged builder config (pricing JSON + admin-managed
        // service_packages) — the exact catalog the builder offered — so DB-managed
        // packages (e.g. the Admin portal tiers) aren't rejected as "invalid".
        $config = PricingEngine::cachedFrontendConfig();
        $validAddonKeys = array_keys($config['addons'] ?? []);
        $validPackageKeys = array_keys($config['base_packages'] ?? []);

        return [
            // Client — either an existing id, or enough to upsert a new one.
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'name' => ['required_without:client_id', 'nullable', 'string', 'min:2', 'max:150'],
            'email' => ['required_without:client_id', 'nullable', 'email:rfc', 'max:200'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:200'],

            // Pricing inputs — re-priced server-side with the same engine as the funnel.
            // Two accepted shapes (presence enforced in withValidator, not here, so a
            // detailed quote needs neither): the canonical multi-package `packages[]`,
            // or the single-package sugar (`package_key` + scope_values/modifiers/addon_keys).
            'packages' => ['nullable', 'array'],
            'packages.*.package_key' => ['required_with:packages', 'string', Rule::in($validPackageKeys)],
            'packages.*.service_package_id' => ['nullable', 'integer'],
            'packages.*.scope_values' => ['nullable', 'array'],
            'packages.*.modifiers' => ['nullable', 'array'],
            'packages.*.addon_keys' => ['nullable', 'array'],
            'packages.*.addon_keys.*' => ['string', Rule::in($validAddonKeys)],

            'package_key' => ['nullable', 'string', Rule::in($validPackageKeys)],
            'modifiers' => ['nullable', 'array'],
            // Scope-field values keyed by field_key — loose (the engine gates each
            // key by applies_to, same as modifiers).
            'scope_values' => ['nullable', 'array'],
            'addon_keys' => ['nullable', 'array'],
            'addon_keys.*' => ['string', Rule::in($validAddonKeys)],
            'rush' => ['boolean'],
            'form_payload' => ['nullable', 'array'],

            // Optional custom validity date. When unset, send() defaults it to
            // sent_at + valid_for_days; when set, that custom date is kept.
            'expires_at' => ['nullable', 'date'],

            // PDF template language (chrome only — headings, labels, dates).
            // Explicit, never detected from the content. Absent → unchanged
            // (new rows default to en).
            'locale' => ['nullable', 'string', Rule::in(Quotation::LOCALES)],

            // Presentable document (line items + terms) for the PDF.
            'document' => ['nullable', 'array'],
            'document.project' => ['nullable', 'string', 'max:200'],
            'document.intro' => ['nullable', 'string', 'max:2000'],
            'document.items' => ['nullable', 'array'],
            'document.items.*.title' => ['required_with:document.items', 'string', 'max:200'],
            'document.items.*.desc' => ['nullable', 'string', 'max:500'],
            'document.items.*.qty' => ['nullable', 'numeric', 'min:0'],
            'document.items.*.unit' => ['nullable', 'string', 'max:40'],
            'document.items.*.rate' => ['nullable', 'numeric', 'min:0'],
            'document.terms' => ['nullable', 'array'],
            'document.terms.*' => ['string', 'max:300'],
            'document.deposit_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            // Fixed deposit (wins over deposit_pct) + the payment plan. All live on
            // the document beside deposit_pct — see PaymentPlan for the rules.
            'document.deposit_amount_myr' => ['nullable', 'numeric', 'min:0'],
            'document.payment_plan' => ['nullable', 'string', Rule::in(PaymentPlan::PLANS)],
            'document.instalment_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'document.instalment_amount_myr' => ['nullable', 'numeric', 'min:0'],
            'document.billing_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'document.first_instalment_date' => ['nullable', 'date_format:Y-m-d'],
            'document.includes_care_plan' => ['nullable', 'boolean'],
            // Lump sum by phase (dynamic split — 40/40/20, 50/50, 20×5 …) and a
            // separate monthly Care Plan subscription. See PaymentPlan.
            'document.phases' => ['nullable', 'array', 'min:'.PaymentPlan::MIN_PHASES, 'max:'.PaymentPlan::MAX_PHASES],
            'document.phases.*.label' => ['nullable', 'string', 'max:80'],
            'document.phases.*.pct' => ['required_with:document.phases', 'numeric', 'gt:0', 'max:100'],
            // The LAST phase may be a deferred balance (paid off in any amounts).
            'document.phases.*.deferred' => ['nullable', 'boolean'],
            'document.care_plan_monthly_myr' => ['nullable', 'numeric', 'min:0'],
            'document.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],

            // Layout selector + the detailed/customized presentation blob. The
            // detailed builder stores its full content (sections, options, care,
            // summary, panels…) under document.payload; it's passed straight
            // through to the PDF by DocumentMapper, so it's validated loosely.
            'document.layout' => ['nullable', 'string', Rule::in(['standard', 'detailed'])],
            'document.payload' => ['nullable', 'array'],

            // Link back to the inquiry this was built from.
            'inquiry_id' => ['nullable', 'integer', 'exists:inquiries,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // A standard quote needs a pricing basis — either the canonical
            // packages[] or the single-package package_key. A detailed quote is
            // priced from its own composed sections, so neither is required.
            $isDetailed = $this->input('document.layout') === 'detailed';
            $hasPackages = ! empty($this->input('packages'));
            $hasPackageKey = filled($this->input('package_key'));

            if (! $isDetailed && ! $hasPackages && ! $hasPackageKey) {
                $validator->errors()->add(
                    'package_key',
                    'A package is required unless the document layout is "detailed". Provide packages[] or package_key.',
                );
            }

            // Phases only split a lump sum, and must add up to the whole of it.
            // A deferred phase: lump sum only, one per plan, the last phase.
            $phases = $this->input('document.phases');
            if (is_array($phases) && $phases !== []) {
                if ($deferred = PaymentPlan::deferredPhaseError($phases, $this->input('document.payment_plan'))) {
                    $validator->errors()->add('document.phases', $deferred);
                } elseif (in_array($this->input('document.payment_plan'), [PaymentPlan::INSTALMENT, PaymentPlan::PARTNER], true)) {
                    $validator->errors()->add('document.phases', 'Phases split a lump sum — an instalment or partner plan has its own schedule.');
                } elseif (abs(array_sum(array_map(fn ($p) => (float) ($p['pct'] ?? 0), $phases)) - 100) >= 0.01) {
                    $validator->errors()->add('document.phases', 'The phases must add up to 100%.');
                }
            }

            // A scheduled plan needs its schedule: months and a monthly figure.
            $plan = $this->input('document.payment_plan');
            if (in_array($plan, [PaymentPlan::INSTALMENT, PaymentPlan::PARTNER], true)) {
                if ($plan === PaymentPlan::INSTALMENT && (int) $this->input('document.instalment_months', 0) < 1) {
                    $validator->errors()->add('document.instalment_months', 'An instalment plan needs the number of months.');
                }
                if ((float) $this->input('document.instalment_amount_myr', 0) <= 0) {
                    $validator->errors()->add('document.instalment_amount_myr', 'A '.str_replace('_', ' ', $plan).' plan needs the monthly amount.');
                }
            }
        });
    }
}
