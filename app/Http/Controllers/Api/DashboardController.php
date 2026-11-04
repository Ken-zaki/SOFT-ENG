<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'totals' => [
                'assets' => Asset::count(),
                'available' => Asset::where('status', 'available')->count(),
                'borrowed' => Asset::where('status', 'borrowed')->count(),
                'maintenance' => Asset::where('status', 'maintenance')->count(),
            ],
            'open_maintenance' => MaintenanceRecord::whereIn('status', ['open', 'in_progress'])->count(),
            'recent_transactions' => Transaction::with(['asset:id,name,asset_code', 'user:id,name'])->latest()->limit(8)->get(),
        ]);
    }
}
