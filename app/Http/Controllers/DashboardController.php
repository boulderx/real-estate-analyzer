<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'total'      => Listing::count(),
            'active'     => Listing::where('is_active', true)->count(),
            'incomplete' => Listing::where('is_incomplete', true)->count(),
            'by_source'  => Listing::selectRaw('source, count(*) as count')
                ->groupBy('source')
                ->orderByDesc('count')
                ->pluck('count', 'source'),
        ];

        return Inertia::render('Dashboard', [
            'stats' => $stats,
        ]);
    }
}