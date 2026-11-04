<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncSnapshotController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'staff', 'manager'], true), 403);

        return response()->json([
            'categories' => Category::query()->orderBy('name')->get(),
            'assets' => Asset::query()->with('category')->latest('updated_at')->get(),
            'open_borrows' => Transaction::query()
                ->where('type', 'borrow')
                ->whereNull('completed_at')
                ->with(['asset', 'user', 'processor'])
                ->latest('created_at')
                ->get(),
            'damaged' => Asset::query()->where('damaged_quantity', '>', 0)->with('transactions.user')->get(),
            'maintenance' => MaintenanceRecord::query()->with(['asset', 'reporter'])->latest()->get(),
            'recent_transactions' => Transaction::query()
                ->where(function ($query): void {
                    $query->where('occurred_at', '>=', now()->subDays(30))
                        ->orWhere(function ($query): void {
                            $query->whereNull('occurred_at')->where('created_at', '>=', now()->subDays(30));
                        });
                })
                ->with(['asset', 'user', 'processor'])
                ->latest('created_at')
                ->get(),
            'server_time' => now()->toISOString(),
            'user' => $request->user(),
        ]);
    }
}
