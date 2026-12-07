<?php

namespace App\Http\Requests\Connector;

use App\Models\Quotation;
use App\Services\Connector\ConnectorCatalog;
use App\Services\Quoting\PaymentPlan;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the MCP connector's draft-quotation contract. Two shapes share one
 * request:
 *   • priced   — package_key set → modifiers/addon_keys/rush are catalog keys.
 *   • bespoke  — package_key null → line_items[] carry the whole quote.
 *
 * Beyond the structural rules, the after() hook enforces the catalog-aware rules
 * (unknown package/modifier/add-on keys, bespoke needs line_items) with
 * INSTRUCTIVE messages that list the valid keys — the MCP surfaces these verbatim
 * to Claude, which self-corrects, so terse errors would waste a round-trip.
 */
class DraftQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Client — name + email required; upserted by email downstream.
            'client' => ['required', 'array'],
            'client.name' => ['required', 'string', 'min:2', 'max:150'],
            'client.email' => ['required', 'email:rfc', 'max:200'],
            'client.phone' => ['nullable', 'string', 'max:30'],
            'client.company' => ['nullable', 'string', 'max:200'],

            // Pricing basis. null / omitted = fully bespoke (validated in after()).
            // Single-package sugar — a convenience for a one-entry packages[].
            'package_key' => ['nullable', 'string'],
            'modifiers' => ['nullable', 'array'],
            'addon_keys' => ['nullable', 'array'],
            'addon_keys.*' => ['string'],
            'rush' => ['nullable', 'boolean'],

            // Canonical multi-package shape. Each entry is a package + its own
            // modifiers/add-ons; mutually exclusive with the top-level sugar.
            'packages' => ['nullable', 'array'],
            'packages.*.package_key' => ['required_with:packages', 'string'],
            'packages.*.modifiers' => ['nullable', 'array'],
            'packages.*.addon_keys' => ['nullable', 'array'],
            'packages.*.addon_keys.*' => ['string'],

            // Document presentation fields written onto document.project / .intro
            // (the quotation's title + lead-in shown on the PDF). Optional — the
            // mapper falls back to a sensible default project when omitted.
            'project' => ['nullable', 'string', 'max:200'],
            'intro' => ['nullable', 'string', 'max:2000'],

            // PDF template language (chrome only: headings, labels, schedule
            // dates) — en (default) | bm. Explicit, never detected from the
            // content, which prints exactly as given. Omit on update to keep it.
            'locale' => ['nullable', 'string', Rule::in(Quotation::LOCALES)],

            // Bespoke line items (also allowed as extras on a priced quote —
            // stored, never added to the engine estimate).
            'line_items' => ['nullable', 'array'],
            'line_items.*.label' => ['required_with:line_items', 'string', 'max:200'],
            'line_items.*.description' => ['nullable', 'string', 'max:1000'],
            'line_items.*.amount_myr' => ['required_with:line_items', 'numeric', 'min:0'],

            // Detailed proposal — the connector's richest mode: a self-priced,
            // multi-section proposal (scope sections + "What's included" + option
            // cards + care plan). Priced from the section row amounts, NOT the
            // engine; mutually exclusive with package_key/packages/line_items
            // (enforced in after()).
            'detailed' => ['nullable', 'array'],
            'detailed.subtitle' => ['nullable', 'string', 'max:200'],
            'detailed.deposit_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
            // Fixed deposit (wins over deposit_pct) + the payment plan. Old
            // clients that only send deposit_pct keep working unchanged.
            'detailed.deposit_amount_myr' => ['nullable', 'numeric', 'min:0'],
            'detailed.payment_plan' => ['nullable', 'string', Rule::in(PaymentPlan::PLANS)],
            'detailed.instalment_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'detailed.instalment_amount_myr' => ['nullable', 'numeric', 'min:0'],
            'detailed.billing_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'detailed.first_instalment_date' => ['nullable', 'date_format:Y-m-d'],
            'detailed.includes_care_plan' => ['nullable', 'boolean'],
            // Lump sum billed by phase (any split totalling 100% — 40/40/20, 50/50,
            // 20×5 …) and a separate monthly Care Plan subscription. See PaymentPlan.
            'detailed.phases' => ['nullable', 'array', 'min:'.PaymentPlan::MIN_PHASES, 'max:'.PaymentPlan::MAX_PHASES],
            'detailed.phases.*.label' => ['nullable', 'string', 'max:80'],
            'detailed.phases.*.pct' => ['required_with:detailed.phases', 'numeric', 'gt:0', 'max:100'],
            // The LAST phase may be a deferred balance (paid off in any amounts).
            'detailed.phases.*.deferred' => ['nullable', 'boolean'],
            'detailed.care_plan_monthly_myr' => ['nullable', 'numeric', 'min:0'],
            'detailed.sections' => ['required_with:detailed', 'array', 'min:1'],
            'detailed.sections.*.title' => ['required', 'string', 'max:200'],
            'detailed.sections.*.rows' => ['required', 'array', 'min:1'],
            'detailed.sections.*.rows.*.title' => ['required', 'string', 'max:200'],
            'detailed.sections.*.rows.*.detail' => ['nullable', 'string', 'max:1000'],
            'detailed.sections.*.rows.*.amount_myr' => ['required', 'numeric', 'min:0'],
            'detailed.included' => ['nullable', 'array'],
            'detailed.included.*.eyebrow' => ['nullable', 'string', 'max:120'],
            'detailed.included.*.items' => ['required_with:detailed.included', 'array', 'min:1'],
            'detailed.included.*.items.*' => ['string', 'max:300'],
            'detailed.included.*.columns' => ['nullable', 'integer', 'in:1,2'],
            'detailed.included.*.note' => ['nullable', 'string', 'max:300'],
            'detailed.options' => ['nullable', 'array'],
            'detailed.options.*.badge' => ['nullable', 'string', 'max:40'],
            'detailed.options.*.title' => ['required_with:detailed.options', 'string', 'max:200'],
            'detailed.options.*.sub' => ['nullable', 'string', 'max:200'],
            'detailed.options.*.amount_myr' => ['required_with:detailed.options', 'numeric', 'min:0'],
            'detailed.options.*.was_myr' => ['nullable', 'numeric', 'min:0'],
            'detailed.options.*.price_note' => ['nullable', 'string', 'max:60'],
            'detailed.options.*.recommended' => ['nullable', 'boolean'],
            'detailed.care' => ['nullable', 'array'],
            'detailed.care.*.label' => ['required_with:detailed.care', 'string', 'max:120'],
            'detailed.care.*.detail' => ['nullable', 'string', 'max:200'],
            'detailed.care.*.amount_myr' => ['required_with:detailed.care', 'numeric', 'min:0'],
            'detailed.care.*.period' => ['nullable', 'string', 'in:month,year'],

            // AI's review aids — stored on the draft for the admin.
            'assumptions' => ['nullable', 'array'],
            'assumptions.*' => ['string', 'max:500'],
            'open_questions' => ['nullable', 'array'],
            'open_questions.*' => ['string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Only run catalog-aware checks once the structural rules hold, so we
            // never read malformed input (e.g. a non-array `modifiers`).
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $catalog = new ConnectorCatalog;
            $packages = $this->input('packages');
            $topKey = $this->input('package_key');
            $topKey = ($topKey === '' ? null : $topKey);
            $lineItems = (array) $this->input('line_items', []);

            // Detailed proposal is self-priced from its own sections — it's a mode of
            // its own and can't be combined with any engine/bespoke pricing basis.
            if (! empty($this->input('detailed')) && is_array($this->input('detailed'))) {
                if ($topKey !== null || ! empty($packages) || $this->input('modifiers') || $this->input('addon_keys') || $lineItems !== []) {
                    $validator->errors()->add(
                        'detailed',
                        'A detailed proposal is self-priced from its own sections — do not also send package_key / packages / modifiers / addon_keys / line_items. Use one pricing mode per draft.',
                    );
                }

                // Phases split a LUMP SUM, and must cover all of it. A deferred
                // phase: lump sum only, at most one, and only the last phase.
                $phases = $this->input('detailed.phases');
                if (is_array($phases) && $phases !== []) {
                    if ($deferred = PaymentPlan::deferredPhaseError($phases, $this->input('detailed.payment_plan'), 'detailed.phases')) {
                        $validator->errors()->add('detailed.phases', $deferred);
                    } elseif (in_array($this->input('detailed.payment_plan'), [PaymentPlan::INSTALMENT, PaymentPlan::PARTNER], true)) {
                        $validator->errors()->add('detailed.phases', 'detailed.phases split a lump_sum — an instalment or partner plan has its own monthly schedule. Drop phases or use payment_plan "lump_sum".');
                    } elseif (abs(array_sum(array_map(fn ($p) => (float) ($p['pct'] ?? 0), $phases)) - 100) >= 0.01) {
                        $validator->errors()->add('detailed.phases', 'detailed.phases must add up to 100% (e.g. 40 / 40 / 20). Phase 1 is billed on acceptance; the last phase absorbs the rounding.');
                    }
                }

                // A scheduled plan needs its schedule: months (instalment) and a monthly figure.
                $plan = $this->input('detailed.payment_plan');
                if (in_array($plan, [PaymentPlan::INSTALMENT, PaymentPlan::PARTNER], true)) {
                    if ($plan === PaymentPlan::INSTALMENT && (int) $this->input('detailed.instalment_months', 0) < 1) {
                        $validator->errors()->add(
                            'detailed.instalment_months',
                            'payment_plan "instalment" needs detailed.instalment_months (how many monthly instalments follow the deposit).',
                        );
                    }
                    if ((float) $this->input('detailed.instalment_amount_myr', 0) <= 0) {
                        $validator->errors()->add(
                            'detailed.instalment_amount_myr',
                            "payment_plan \"{$plan}\" needs detailed.instalment_amount_myr (the monthly amount). Total due = deposit_amount_myr + months × instalment_amount_myr — make it equal the sum of the sections, or the founder sees the variance.",
                        );
                    }
                }

                return;
            }

            // Multi-package: validate each entry; the top-level sugar is off-limits.
            if (! empty($packages) && is_array($packages)) {
                if ($topKey !== null || $this->input('modifiers') || $this->input('addon_keys')) {
                    $validator->errors()->add(
                        'packages',
                        'Provide EITHER packages[] (multi-package) OR the top-level package_key/modifiers/addon_keys (single package), not both.',
                    );

                    return;
                }
                foreach ($packages as $i => $p) {
                    $key = is_array($p) ? ($p['package_key'] ?? null) : null;
                    if (! is_string($key) || ! $catalog->isQuotable($key)) {
                        $validator->errors()->add("packages.{$i}.package_key", $this->unknownPackageMessage((string) $key, $catalog));

                        continue;
                    }
                    $this->checkModifiers($validator, $catalog, $key, (array) ($p['modifiers'] ?? []), "packages.{$i}.modifiers");
                    $this->checkAddons($validator, $catalog, (array) ($p['addon_keys'] ?? []), "packages.{$i}.addon_keys");
                }

                return;
            }

            $modifiers = (array) $this->input('modifiers', []);
            $addonKeys = (array) $this->input('addon_keys', []);

            if ($topKey === null) {
                // Fully bespoke — line items are the whole quote.
                if ($lineItems === []) {
                    $validator->errors()->add(
                        'line_items',
                        'line_items is required and must contain at least one item for a bespoke quote (package_key: null). Each item needs a label and amount_myr.',
                    );
                }
                if ($modifiers !== []) {
                    $validator->errors()->add(
                        'modifiers',
                        'modifiers only apply when package_key is set. Omit modifiers for a bespoke quote (package_key: null).',
                    );
                }
                if ($addonKeys !== []) {
                    $validator->errors()->add(
                        'addon_keys',
                        'addon_keys only apply when package_key is set. Put bespoke extras in line_items instead.',
                    );
                }

                return;
            }

            // Priced path (single-package sugar) — the package must be quotable.
            if (! $catalog->isQuotable($topKey)) {
                $validator->errors()->add('package_key', $this->unknownPackageMessage($topKey, $catalog));

                return;
            }

            $this->checkModifiers($validator, $catalog, $topKey, $modifiers, 'modifiers');
            $this->checkAddons($validator, $catalog, $addonKeys, 'addon_keys');
        });
    }

    private function unknownPackageMessage(string $key, ConnectorCatalog $catalog): string
    {
        return "Unknown package_key '{$key}'. Call list_catalog for the current keys. Valid quotable package keys: "
            .implode(', ', $catalog->packageKeys())
            .'. Pass package_key: null (single, no packages[]) for a fully bespoke quote.';
    }

    /** @param  array<string, mixed>  $modifiers */
    private function checkModifiers(Validator $validator, ConnectorCatalog $catalog, string $packageKey, array $modifiers, string $path): void
    {
        if ($modifiers === []) {
            return;
        }
        $validKeys = $catalog->validModifierKeys($packageKey);
        $unknown = array_values(array_diff(array_keys($modifiers), $validKeys));
        if ($unknown !== []) {
            $validator->errors()->add(
                $path,
                'Unknown modifier key(s) ['.implode(', ', $unknown)."] for package '{$packageKey}'. Valid modifier keys for this package: "
                    .($validKeys === [] ? '(none)' : implode(', ', $validKeys)).'.',
            );
        }
    }

    /** @param  list<string>  $addonKeys */
    private function checkAddons(Validator $validator, ConnectorCatalog $catalog, array $addonKeys, string $path): void
    {
        if ($addonKeys === []) {
            return;
        }
        $validKeys = $catalog->validAddonKeys();
        $unknown = array_values(array_diff($addonKeys, $validKeys));
        if ($unknown !== []) {
            $validator->errors()->add(
                $path,
                'Unknown add-on key(s) ['.implode(', ', $unknown).']. Valid add-on keys: '
                    .($validKeys === [] ? '(none)' : implode(', ', $validKeys)).'.',
            );
        }
    }
}
