<?php

namespace App\Http\Controllers;

use App\Billing\MerchantDashboard;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function show(int $merchant, MerchantDashboard $dashboard): JsonResponse
    {
        abort_unless($merchant === $this->merchant()->id, 404, 'Merchant not found.');

        return response()->json(['data' => $dashboard->build($this->merchant())]);
    }
}
