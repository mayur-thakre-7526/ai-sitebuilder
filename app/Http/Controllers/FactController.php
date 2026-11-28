<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Services\FactExtractionService;
use App\Services\FactVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FactController extends Controller
{
    public function __construct(
        private readonly FactExtractionService $extraction,
        private readonly FactVerificationService $verification
    ) {}

    public function showIdentity(Request $request, Business $business): View
    {
        $this->authorizeBusiness($request, $business);

        $business->load(['sources' => fn ($query) => $query->orderBy('id')]);

        return view('businesses.identity', [
            'business' => $business,
            'sources' => $business->sources,
        ]);
    }

    public function confirmIdentity(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:150'],
            'none_match' => ['nullable', 'boolean'],
            'decisions' => ['nullable', 'array'],
            'decisions.*' => ['required', Rule::in([
                BusinessSource::IDENTITY_UNREVIEWED,
                BusinessSource::IDENTITY_ACCEPTED,
                BusinessSource::IDENTITY_REJECTED,
            ])],
        ]);

        $businessSources = $business->sources()->get()->keyBy('id');
        $decisions = $validated['decisions'] ?? [];

        foreach (array_keys($decisions) as $sourceId) {
            if (! $businessSources->has((int) $sourceId)) {
                abort(404);
            }
        }

        $noneMatch = (bool) ($validated['none_match'] ?? false);

        DB::transaction(function () use ($business, $businessSources, $decisions, $validated, $noneMatch): void {
            foreach ($businessSources as $sourceId => $source) {
                if (isset($decisions[$sourceId])) {
                    $newStatus = $decisions[$sourceId];
                } elseif ($noneMatch && $source->type === BusinessSource::TYPE_WEB_SEARCH) {
                    $newStatus = BusinessSource::IDENTITY_REJECTED;
                } else {
                    $newStatus = $source->identity_status;
                }

                if ($source->identity_status !== $newStatus) {
                    $source->identity_status = $newStatus;
                    $source->save();
                }

                // Never allow facts from rejected or unreviewed sources to remain confirmed/pending.
                if ($newStatus !== BusinessSource::IDENTITY_ACCEPTED) {
                    $source->facts()
                        ->where('status', '!=', BusinessFact::STATUS_REJECTED)
                        ->update([
                            'status' => BusinessFact::STATUS_REJECTED,
                            'confirmed_at' => null,
                        ]);
                }
            }

            if (array_key_exists('business_name', $validated) && $validated['business_name'] !== null) {
                $trimmedName = trim($validated['business_name']);
                if ($trimmedName !== '') {
                    $business->name = $trimmedName;
                }
            }

            if (array_key_exists('city', $validated) && $validated['city'] !== null) {
                $trimmedCity = trim($validated['city']);
                $business->city = $trimmedCity !== '' ? $trimmedCity : null;
            }

            $business->identity_confirmed_at = now();
            $business->facts_confirmed_at = null;
            $business->status = Business::STATUS_IDENTITY_CONFIRMED;
            $business->save();

            $this->verification->refreshConflicts($business);
        });

        return redirect()
            ->route('businesses.facts.show', $business)
            ->with('status', 'Business identity selection saved. You can now extract and verify facts.');
    }

    public function extract(Request $request, Business $business): RedirectResponse|JsonResponse
    {
        $this->authorizeBusiness($request, $business);

        $request->validate([
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Please confirm permission before sending accepted source text to Gemini.',
        ]);

        if (! $business->hasConfirmedIdentity()) {
            $message = 'Please confirm your business identity before extracting facts.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()
                ->route('businesses.identity.show', $business)
                ->withErrors(['identity' => $message]);
        }

        $lock = Cache::lock("business-research-{$business->id}", 120);

        if (! $lock->get()) {
            $message = 'Another research or extraction task is already running for this business.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()
                ->route('businesses.facts.show', $business)
                ->withErrors(['facts' => $message]);
        }

        try {
            $result = $this->extraction->extract($business);

            if (! $result['ok']) {
                return redirect()
                    ->route('businesses.facts.show', $business)
                    ->withErrors(['facts' => $result['error'] ?? 'Fact extraction failed.']);
            }

            $redirect = redirect()->route('businesses.facts.show', $business);

            if ($result['truncated']) {
                $redirect->with('extraction_warning', 'Some long source excerpts were trimmed to fit prompt bounds. Review all sources carefully.');
            }

            return $redirect->with(
                'status',
                "Fact extraction completed ({$result['created_count']} candidate fact(s) added)."
            );
        } finally {
            $lock->release();
        }
    }

    public function show(Request $request, Business $business): View
    {
        $this->authorizeBusiness($request, $business);

        $business->load([
            'sources' => fn ($query) => $query->orderBy('id'),
            'facts' => fn ($query) => $query->with('source')->orderBy('field')->orderBy('id'),
            'website',
        ]);

        $facts = $business->facts;

        return view('businesses.facts', [
            'business' => $business,
            'conflictingGroups' => $facts->where('status', BusinessFact::STATUS_CONFLICTING)->groupBy('field'),
            'pendingFacts' => $facts->where('status', BusinessFact::STATUS_PENDING),
            'confirmedFacts' => $facts->where('status', BusinessFact::STATUS_CONFIRMED),
            'rejectedFacts' => $facts->where('status', BusinessFact::STATUS_REJECTED),
            'missingFields' => $this->verification->missingFields($business),
            'finalizeCheck' => $this->verification->canFinalize($business),
            'acceptedSourcesCount' => $business->sources->where('identity_status', BusinessSource::IDENTITY_ACCEPTED)->count(),
            'unreviewedSourcesCount' => $business->sources->where('identity_status', BusinessSource::IDENTITY_UNREVIEWED)->count(),
        ]);
    }

    public function confirmFact(Request $request, Business $business, BusinessFact $fact): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);
        $this->authorizeFact($business, $fact);

        DB::transaction(function () use ($business, $fact): void {
            $fact->status = BusinessFact::STATUS_CONFIRMED;
            $fact->confirmed_at = now();
            $fact->save();

            $targetKey = $this->verification->normalizeForComparison($fact->field, $fact->value);

            if (in_array($fact->field, BusinessFact::SINGLE_VALUE_FIELDS, true)) {
                $otherFacts = $business->facts()
                    ->where('field', $fact->field)
                    ->where('id', '!=', $fact->id)
                    ->where('status', '!=', BusinessFact::STATUS_REJECTED)
                    ->get();

                foreach ($otherFacts as $other) {
                    if ($this->verification->normalizeForComparison($other->field, $other->value) !== $targetKey) {
                        $other->status = BusinessFact::STATUS_REJECTED;
                        $other->confirmed_at = null;
                        $other->save();
                    }
                }
            } elseif ($fact->field === 'pricing') {
                // Reject only conflicting siblings (not unrelated product prices).
                $conflictingPricing = $business->facts()
                    ->where('field', 'pricing')
                    ->where('id', '!=', $fact->id)
                    ->where('status', BusinessFact::STATUS_CONFLICTING)
                    ->get();

                foreach ($conflictingPricing as $other) {
                    $other->status = BusinessFact::STATUS_REJECTED;
                    $other->confirmed_at = null;
                    $other->save();
                }
            }

            $business->invalidateFactConfirmation();
            $this->verification->refreshConflicts($business);
        });

        return redirect()
            ->route('businesses.facts.show', $business)
            ->with('status', BusinessFact::fieldLabel($fact->field).' confirmed.');
    }

    public function rejectFact(Request $request, Business $business, BusinessFact $fact): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);
        $this->authorizeFact($business, $fact);

        DB::transaction(function () use ($business, $fact): void {
            $fact->status = BusinessFact::STATUS_REJECTED;
            $fact->confirmed_at = null;
            $fact->save();

            $business->invalidateFactConfirmation();
            $this->verification->refreshConflicts($business);
        });

        return redirect()
            ->route('businesses.facts.show', $business)
            ->with('status', BusinessFact::fieldLabel($fact->field).' rejected.');
    }

    public function addManualFact(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(BusinessFact::ALLOWED_FIELDS)],
            'value' => ['required', 'string', 'max:2000'],
            'resolve_conflicts' => ['nullable', 'boolean'],
        ]);

        $field = $validated['field'];
        $value = trim($validated['value']);

        $this->validateFieldSpecificManualValue($field, $value);

        $resolveConflicts = (bool) ($validated['resolve_conflicts'] ?? false);

        DB::transaction(function () use ($business, $field, $value, $resolveConflicts): void {
            $fact = new BusinessFact([
                'business_source_id' => null,
                'field' => $field,
                'value' => $value,
                'evidence' => 'Manually entered by business owner (user-provided)',
                'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
            ]);
            $fact->business_id = $business->id;
            $fact->status = BusinessFact::STATUS_CONFIRMED;
            $fact->confirmed_at = now();
            $fact->save();

            if ($resolveConflicts && in_array($field, BusinessFact::SINGLE_VALUE_FIELDS, true)) {
                $business->facts()
                    ->where('field', $field)
                    ->where('id', '!=', $fact->id)
                    ->where('status', '!=', BusinessFact::STATUS_REJECTED)
                    ->update([
                        'status' => BusinessFact::STATUS_REJECTED,
                        'confirmed_at' => null,
                    ]);
            }

            if ($field === 'business_name') {
                $business->name = $value;
                $business->save();
            } elseif ($field === 'city') {
                $business->city = $value;
                $business->save();
            }

            $business->invalidateFactConfirmation();
            $this->verification->refreshConflicts($business);
        });

        return redirect()
            ->route('businesses.facts.show', $business)
            ->with('status', 'Manual '.strtolower(BusinessFact::fieldLabel($field)).' saved.');
    }

    public function finalize(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        $request->validate([
            'final_approval' => ['accepted'],
        ], [
            'final_approval.accepted' => 'Please check the final confirmation box to approve your business facts.',
        ]);

        $lock = Cache::lock("business-research-{$business->id}", 30);

        if (! $lock->get()) {
            return redirect()
                ->route('businesses.facts.show', $business)
                ->withErrors(['facts' => 'A research or extraction task is currently running. Please wait and try again.']);
        }

        try {
            $business->refresh();
            $this->verification->refreshConflicts($business);
            $check = $this->verification->canFinalize($business);

            if (! $check['ready']) {
                return redirect()
                    ->route('businesses.facts.show', $business)
                    ->withErrors(['finalize' => implode(' ', $check['reasons'])]);
            }

            $confirmedName = $business->facts()
                ->where('field', 'business_name')
                ->where('status', BusinessFact::STATUS_CONFIRMED)
                ->value('value');

            DB::transaction(function () use ($business, $confirmedName): void {
                if (is_string($confirmedName) && trim($confirmedName) !== '') {
                    $business->name = trim($confirmedName);
                }

                $business->facts_confirmed_at = now();
                $business->status = Business::STATUS_FACTS_CONFIRMED;
                $business->save();
            });

            return redirect()
                ->route('businesses.facts.show', $business)
                ->with('status', 'Business information confirmed and ready for website generation.');
        } finally {
            $lock->release();
        }
    }

    private function validateFieldSpecificManualValue(string $field, string $value): void
    {
        if ($value === '') {
            throw ValidationException::withMessages([
                'value' => 'Please enter a non-empty value.',
            ]);
        }

        if ($field === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([
                'value' => 'Please enter a valid email address.',
            ]);
        }

        if (in_array($field, ['website', 'social_links'], true)) {
            $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
            $host = parse_url($value, PHP_URL_HOST);

            if (filter_var($value, FILTER_VALIDATE_URL) === false || ! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '') {
                throw ValidationException::withMessages([
                    'value' => 'Please enter a valid http:// or https:// URL.',
                ]);
            }
        }

        if ($field === 'phone') {
            $digits = preg_replace('/\D+/', '', $value) ?? '';
            if (preg_match('/^\+?[0-9\s\-\(\)\.]{7,24}$/', $value) !== 1 || strlen($digits) < 7) {
                throw ValidationException::withMessages([
                    'value' => 'Please enter a valid phone number with at least 7 digits.',
                ]);
            }
        }
    }

    private function authorizeBusiness(Request $request, Business $business): void
    {
        if ($business->user_id !== $request->user()->id) {
            abort(404);
        }
    }

    private function authorizeFact(Business $business, BusinessFact $fact): void
    {
        if ($fact->business_id !== $business->id) {
            abort(404);
        }
    }
}
