<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use Illuminate\Support\Collection;

class FactVerificationService
{
    public function refreshConflicts(Business $business): void
    {
        $facts = $business->facts()
            ->where('status', '!=', BusinessFact::STATUS_REJECTED)
            ->orderBy('id')
            ->get();

        $grouped = $facts->groupBy('field');

        foreach ($grouped as $field => $group) {
            if (in_array($field, BusinessFact::SINGLE_VALUE_FIELDS, true)) {
                $this->evaluateSingleValueGroup($business, (string) $field, $group);

                continue;
            }

            if ($field === 'pricing') {
                $this->evaluatePricingGroup($business, $group);

                continue;
            }

            // Multi-value non-pricing fields (products, services, social_links) are not conflicts.
            foreach ($group as $fact) {
                if ($fact->status === BusinessFact::STATUS_CONFLICTING) {
                    $fact->status = BusinessFact::STATUS_PENDING;
                    $fact->save();
                }
            }
        }
    }

    public function normalizeForComparison(string $field, string $value): string
    {
        $trimmed = trim($value);

        if ($field === 'phone') {
            return (string) preg_replace('/[\s\-\(\)\.]+/', '', $trimmed);
        }

        if ($field === 'email') {
            return mb_strtolower($trimmed, 'UTF-8');
        }

        if ($field === 'website') {
            $parts = parse_url($trimmed);
            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
                return mb_strtolower($trimmed, 'UTF-8');
            }

            $scheme = strtolower($parts['scheme']);
            $host = strtolower($parts['host']);
            $port = isset($parts['port']) ? ':'.$parts['port'] : '';
            $path = $parts['path'] ?? '';
            if ($path !== '/' && str_ends_with($path, '/')) {
                $path = rtrim($path, '/');
            }
            $query = isset($parts['query']) ? '?'.$parts['query'] : '';

            return "{$scheme}://{$host}{$port}{$path}{$query}";
        }

        // Conservative whitespace and case normalization (preserves distinct address wording).
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', $trimmed), 'UTF-8');
    }

    /**
     * @return array<int, array{field: string, label: string, required: bool}>
     */
    public function missingFields(Business $business): array
    {
        $presentFields = $business->facts()
            ->where('status', '!=', BusinessFact::STATUS_REJECTED)
            ->distinct()
            ->pluck('field')
            ->all();

        $missing = [];

        foreach (BusinessFact::ALLOWED_FIELDS as $field) {
            if (! in_array($field, $presentFields, true)) {
                $missing[] = [
                    'field' => $field,
                    'label' => BusinessFact::fieldLabel($field),
                    'required' => $field === 'business_name',
                ];
            }
        }

        return $missing;
    }

    /**
     * @return array{ready: bool, reasons: array<int, string>}
     */
    public function canFinalize(Business $business): array
    {
        $reasons = [];

        if (! $business->hasConfirmedIdentity()) {
            $reasons[] = 'Business identity must be confirmed before finalizing facts.';
        }

        $facts = $business->relationLoaded('facts')
            ? $business->facts->loadMissing('source')
            : $business->facts()->with('source')->get();

        $hasConfirmedName = $facts->contains(
            fn (BusinessFact $fact) => $fact->field === 'business_name' && $fact->status === BusinessFact::STATUS_CONFIRMED
        );

        if (! $hasConfirmedName) {
            $reasons[] = 'A confirmed business name is required before finalizing.';
        }

        if ($facts->where('status', BusinessFact::STATUS_CONFLICTING)->isNotEmpty()) {
            $reasons[] = 'All conflicting business facts must be resolved first.';
        }

        if ($facts->where('status', BusinessFact::STATUS_PENDING)->isNotEmpty()) {
            $reasons[] = 'All pending candidate facts must be confirmed or rejected before finalizing.';
        }

        foreach ($facts->where('status', BusinessFact::STATUS_CONFIRMED) as $confirmedFact) {
            if (! $this->isFactEvidenceValid($confirmedFact)) {
                $reasons[] = 'One or more confirmed extracted facts rely on missing, rejected, or changed source evidence.';
                break;
            }
        }

        return [
            'ready' => count($reasons) === 0,
            'reasons' => $reasons,
        ];
    }

    public function isFactEvidenceValid(BusinessFact $fact): bool
    {
        if ($fact->origin !== BusinessFact::ORIGIN_EXTRACTED_SOURCE) {
            return true;
        }

        $source = $fact->source;

        if ($source === null) {
            return false;
        }

        if ($source->identity_status !== BusinessSource::IDENTITY_ACCEPTED
            || $source->status !== BusinessSource::STATUS_PROCESSED) {
            return false;
        }

        $rawEvidence = trim((string) $fact->evidence);
        $rawEvidence = preg_replace('/^\[AI-extracted source text\]\s*/i', '', $rawEvidence) ?? $rawEvidence;
        $normalizedEvidence = trim((string) preg_replace('/\s+/u', ' ', $rawEvidence));
        $normalizedSource = trim((string) preg_replace('/\s+/u', ' ', (string) $source->extracted_text));

        if ($normalizedEvidence === '' || $normalizedSource === '') {
            return false;
        }

        return mb_stripos($normalizedSource, $normalizedEvidence, 0, 'UTF-8') !== false;
    }

    /**
     * @param  Collection<int, BusinessFact>  $group
     */
    private function evaluateSingleValueGroup(Business $business, string $field, $group): void
    {
        $distinctKeys = $group
            ->map(fn (BusinessFact $fact) => $this->normalizeForComparison($field, $fact->value))
            ->unique()
            ->values();

        $hasConflict = $distinctKeys->count() > 1;

        foreach ($group as $fact) {
            if ($hasConflict) {
                if ($fact->status === BusinessFact::STATUS_PENDING) {
                    $fact->status = BusinessFact::STATUS_CONFLICTING;
                    $fact->save();
                }
            } else {
                if ($fact->status === BusinessFact::STATUS_CONFLICTING) {
                    $fact->status = BusinessFact::STATUS_PENDING;
                    $fact->save();
                }
            }
        }

        if ($hasConflict && $group->contains(fn (BusinessFact $fact) => $fact->status === BusinessFact::STATUS_CONFIRMED)) {
            $business->invalidateFactConfirmation();
        }
    }

    /**
     * Flag pricing contradictions only when the same item and comparable unit have different numeric amounts.
     *
     * @param  Collection<int, BusinessFact>  $group
     */
    private function evaluatePricingGroup(Business $business, $group): void
    {
        $parsed = [];
        foreach ($group as $fact) {
            $parsed[$fact->id] = $this->parseComparablePrice($fact->value);
        }

        $conflictingIds = [];

        foreach ($group as $factA) {
            $infoA = $parsed[$factA->id];
            if ($infoA === null) {
                continue;
            }

            foreach ($group as $factB) {
                if ($factA->id >= $factB->id) {
                    continue;
                }

                $infoB = $parsed[$factB->id];
                if ($infoB === null) {
                    continue;
                }

                if ($infoA['item'] !== '' && $infoA['item'] === $infoB['item'] && $infoA['unit'] === $infoB['unit']) {
                    if (abs($infoA['amount'] - $infoB['amount']) > 0.001) {
                        $conflictingIds[$factA->id] = true;
                        $conflictingIds[$factB->id] = true;
                    }
                }
            }
        }

        foreach ($group as $fact) {
            $isConflicting = isset($conflictingIds[$fact->id]);

            if ($isConflicting && $fact->status === BusinessFact::STATUS_PENDING) {
                $fact->status = BusinessFact::STATUS_CONFLICTING;
                $fact->save();
            } elseif (! $isConflicting && $fact->status === BusinessFact::STATUS_CONFLICTING) {
                $fact->status = BusinessFact::STATUS_PENDING;
                $fact->save();
            }
        }

        if (count($conflictingIds) > 0 && $group->contains(fn (BusinessFact $fact) => isset($conflictingIds[$fact->id]) && $fact->status === BusinessFact::STATUS_CONFIRMED)) {
            $business->invalidateFactConfirmation();
        }
    }

    /**
     * @return ?array{item: string, unit: string, amount: float}
     */
    private function parseComparablePrice(string $value): ?array
    {
        $lower = mb_strtolower($value, 'UTF-8');

        $unit = '';
        $withoutUnit = $lower;

        if (preg_match('/\b(\d+(?:[.,]\d+)?\s*(?:ml|l|ltr|g|gm|kg|pc|pcs|piece|cup|plate|hour|hr|day|month|year))\b/u', $lower, $unitMatch) === 1) {
            $unit = (string) preg_replace('/\s+/', '', $unitMatch[1]);
            $withoutUnit = str_replace($unitMatch[0], ' ', $lower);
        }

        if (preg_match('/(?:rs\.?|inr|usd|eur|₹|\$|€)\s*(\d+(?:[.,]\d+)?)/u', $withoutUnit, $currencyNum) === 1) {
            $amount = (float) str_replace(',', '', $currencyNum[1]);
            $withoutPrice = str_replace($currencyNum[0], ' ', $withoutUnit);
        } elseif (preg_match('/(\d+(?:[.,]\d+)?)/', $withoutUnit, $numMatch) === 1) {
            $amount = (float) str_replace(',', '', $numMatch[1]);
            $withoutPrice = str_replace($numMatch[0], ' ', $withoutUnit);
        } else {
            return null;
        }

        $withoutCurrency = preg_replace('/\b(?:rs\.?|inr|usd|eur)\b|[₹$€]/u', ' ', $withoutPrice) ?? $withoutPrice;
        $item = trim((string) preg_replace('/[^a-z0-9\s]+/u', ' ', $withoutCurrency));
        $item = trim((string) preg_replace('/\s+/u', ' ', $item));

        return [
            'item' => $item,
            'unit' => $unit,
            'amount' => $amount,
        ];
    }
}
