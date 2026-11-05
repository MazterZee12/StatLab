<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $datasets = $user->datasets();

        return view('dashboard', [
            'datasetCount' => $datasets->count(),
            'totalRecords' => $datasets->sum('total_rows'),
            'totalColumns' => $datasets->sum('total_columns'),
            'latestRuns' => \App\Models\AnalysisRun::where('user_id', $user->id)
                ->with('dataset')->latest()->take(5)->get(),
        ]);
    }
}