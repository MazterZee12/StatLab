<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dataset;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Daftar seluruh dataset untuk admin (hanya melihat, mengunduh, dan menghapus). */
class DatasetController extends Controller
{
    public function index(Request $request): View
    {
        $datasets = Dataset::query()
            ->with('user')
            ->when($request->string('q')->toString(), function ($query, string $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%")
                        ->orWhere('original_filename', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->when($request->integer('user'), fn ($query, int $userId) => $query->where('user_id', $userId))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.datasets.index', [
            'datasets' => $datasets,
            'filterUser' => $request->integer('user') ? User::find($request->integer('user')) : null,
        ]);
    }
}
