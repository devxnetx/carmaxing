<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuthenticatedAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountSwitchController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $id = (int) $request->validate([
            'user' => ['required', 'integer'],
        ])['user'];

        if (! AuthenticatedAccounts::switchTo($id)) {
            abort(403);
        }

        return redirect()->route('dashboard');
    }
}
