<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Dataset;
use App\Models\User;
use Illuminate\Support\Number;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totals = Dataset::query()
            ->selectRaw('COUNT(*) as dataset_count, COALESCE(SUM(file_size), 0) as total_size, COALESCE(SUM(total_rows), 0) as total_rows')
            ->first();

        return view('admin.dashboard', [
            'researcherCount' => User::where('role', Role::Researcher->value)->count(),
            'datasetCount' => (int) $totals->dataset_count,
            'cleanedCount' => Dataset::where('status', 'cleaned')->count(),
            'totalRows' => (int) $totals->total_rows,
            'storage' => Number::fileSize((int) $totals->total_size, precision: 1),
            'latestUsers' => User::where('role', Role::Researcher->value)->withCount('datasets')->latest()->take(6)->get(),
            'latestDatasets' => Dataset::with('user')->latest()->take(6)->get(),
            'latestActivities' => Activity::with('user')->latest('created_at')->latest('id')->take(8)->get(),
        ]);
    }
}
