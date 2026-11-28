<?php

namespace App\Http\Controllers;

use App\Services\WebsitePublishingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, WebsitePublishingService $publishingService): View
    {
        $businesses = $request->user()
            ->businesses()
            ->with(['website.sections', 'facts.source', 'sources.facts'])
            ->latest()
            ->get();

        $publishingStatuses = [];
        foreach ($businesses as $business) {
            if ($business->website !== null) {
                $business->website->setRelation('business', $business);
                $publishingStatuses[$business->id] = $publishingService->statusSummary($business->website);
            }
        }

        return view('dashboard.index', [
            'businesses' => $businesses,
            'publishingStatuses' => $publishingStatuses,
        ]);
    }
}
