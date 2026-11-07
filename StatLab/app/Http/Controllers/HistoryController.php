<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Riwayat aktivitas dataset milik researcher yang sedang login. */
class HistoryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $activities = $user->activities()
            ->with('dataset:id,name')
            ->when($request->string('action')->toString(), function ($query, string $action) {
                if (array_key_exists($action, Activity::ACTIONS)) {
                    $query->where('action', $action);
                }
            })
            ->when($request->string('q')->toString(), fn ($query, string $keyword) => $query->where('dataset_name', 'like', "%{$keyword}%"))
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $summary = [
            'created' => $user->activities()->where('action', 'uploaded')->count(),
            'active' => $user->datasets()->count(),
            'deleted' => $user->activities()->where('action', 'deleted')->count(),
            'cleaned' => $user->activities()->where('action', 'cleaned')->count(),
        ];

        return view('history.index', [
            'activities' => $activities,
            'grouped' => $activities->getCollection()->groupBy(fn (Activity $a) => $a->created_at->toDateString()),
            'summary' => $summary,
        ]);
    }
}
