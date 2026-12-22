<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ProductFunnel;
use Illuminate\View\View;

class ProductFunnelController extends Controller
{
    public function __invoke(ProductFunnel $funnel): View
    {
        return view('admin.funnel', [
            'funnel' => $funnel->lastDays(7),
        ]);
    }
}
