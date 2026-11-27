<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $businesses = $request->user()
            ->businesses()
            ->with('website')
            ->latest()
            ->get();

        return view('dashboard.index', [
            'businesses' => $businesses,
        ]);
    }
}
