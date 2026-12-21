<?php

namespace App\Http\Controllers;

use App\Models\WalletTransaction;
use Illuminate\View\View;

class SpendingController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();

        return view('spending.index', [
            'rows' => WalletTransaction::query()
                ->where('user_id', $user->id)
                ->where('direction', WalletTransaction::DEBIT)
                ->whereIn('reason', [
                    WalletTransaction::BOOST,
                    WalletTransaction::BANNER,
                    WalletTransaction::AUCTION_RENEWAL,
                ])
                ->with('listing')
                ->orderByDesc('id')
                ->get(),
        ]);
    }
}
