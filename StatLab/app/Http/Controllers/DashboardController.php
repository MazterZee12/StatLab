<?php

namespace App\Http\Controllers;

use App\Models\AnalysisRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        // Admin punya dashboard dan tampilan sendiri.
        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        $totals = $user->datasets()
            ->selectRaw('COUNT(*) as dataset_count, COALESCE(SUM(total_rows), 0) as total_rows, COALESCE(SUM(total_columns), 0) as total_columns')
            ->first();

        return view('dashboard', [
            'datasetCount' => (int) $totals->dataset_count,
            'totalRecords' => (int) $totals->total_rows,
            'totalColumns' => (int) $totals->total_columns,
            'cleanedCount' => $user->datasets()->where('status', 'cleaned')->count(),
            'latestDatasets' => $user->datasets()->latest()->take(5)->get(),
            'latestActivities' => $user->activities()->latest('created_at')->latest('id')->take(5)->get(),
            'latestRuns' => AnalysisRun::where('user_id', $user->id)
                ->with('dataset')->latest()->take(5)->get(),
        ]);
    }
}
