<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WebsitePublishingController extends Controller
{
    public function __construct(
        private readonly WebsitePublishingService $publishingService
    ) {}

    public function publish(Request $request, Website $website): RedirectResponse
    {
        $website->load('business');
        $this->authorizeWebsite($request, $website);

        $request->validate([
            'publish_consent' => ['accepted'],
        ], [
            'publish_consent.accepted' => 'Please confirm that your website details and selected photos may become publicly accessible.',
        ]);

        $redirectTarget = $this->redirectRouteForRequest($request, $website);
        $lock = Cache::lock("business-research-{$website->business_id}", 120);

        if (! $lock->get()) {
            return redirect()
                ->route($redirectTarget['route'], $redirectTarget['params'])
                ->withErrors(['publish' => 'Another research, fact update, or website task is currently running. Please wait and try again.']);
        }

        $wasAlreadyPublished = $website->isPublished();

        try {
            $result = $this->publishingService->publish($website);
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return redirect()
                ->route($redirectTarget['route'], $redirectTarget['params'])
                ->withErrors(['publish' => $result['error'] ?? 'Could not publish this website.']);
        }

        $message = $wasAlreadyPublished
            ? 'Live website updated with your latest validated draft.'
            : 'Website published! Your public URL is now live.';

        return redirect()
            ->route($redirectTarget['route'], $redirectTarget['params'])
            ->with('status', $message);
    }

    public function unpublish(Request $request, Website $website): RedirectResponse
    {
        $website->load('business');
        $this->authorizeWebsite($request, $website);

        $request->validate([
            'unpublish_confirm' => ['accepted'],
        ], [
            'unpublish_confirm.accepted' => 'Please confirm that you want to unpublish this website.',
        ]);

        $redirectTarget = $this->redirectRouteForRequest($request, $website);
        $lock = Cache::lock("business-research-{$website->business_id}", 120);

        if (! $lock->get()) {
            return redirect()
                ->route($redirectTarget['route'], $redirectTarget['params'])
                ->withErrors(['publish' => 'Another task is currently running for this business. Please wait and try again.']);
        }

        try {
            $this->publishingService->unpublish($website);
        } finally {
            $lock->release();
        }

        return redirect()
            ->route($redirectTarget['route'], $redirectTarget['params'])
            ->with('status', 'Website unpublished cleanly. The public URL now returns HTTP 404 while your draft remains saved.');
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        if ($website->business === null || $website->business->user_id !== $request->user()->id) {
            abort(404);
        }
    }

    /**
     * @return array{route: string, params: array<string, mixed>}
     */
    private function redirectRouteForRequest(Request $request, Website $website): array
    {
        $from = (string) $request->input('redirect_to', 'edit');

        if ($from === 'preview') {
            return ['route' => 'websites.preview', 'params' => ['website' => $website]];
        }

        return ['route' => 'websites.edit', 'params' => ['website' => $website]];
    }
}
