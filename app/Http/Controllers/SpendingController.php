<?php

namespace App\Http\Controllers;

use App\Services\Wallet\SpendingHistory;
use Illuminate\View\View;

class SpendingController extends Controller
{
    public function __construct(private SpendingHistory $history) {}

    public function index(): View
    {
        return view('spending.index', [
            'rows' => $this->history->forUser(auth()->user()),
        ]);
    }
}
