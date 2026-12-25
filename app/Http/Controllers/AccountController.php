<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountData;
use App\Services\AccountDeletion;
use App\Support\AuthenticatedAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountController extends Controller
{
    public function __construct(private AccountDeletion $deletion) {}

    /** Open to everyone: Google Play wants an address where deletion can be asked for without the app. */
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('settings.delete', [
            'summary' => $user ? $this->deletion->summary($user) : null,
        ]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $this->deletion->sendCode($request->user());

        return redirect()->route('account.delete')->with('deletion_code_sent', true);
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Keeps the code field open when the code was wrong.
        $request->session()->flash('deletion_code_sent', true);
        $request->validate(['understood' => ['accepted']]);

        $this->deletion->confirm($request->user(), $request->only(['password', 'code']));

        // Another account that is signed in here stays signed in.
        if (! AuthenticatedAccounts::logoutCurrent()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('home')->with('success', __('messages.account_deleted'));
    }

    public function data(Request $request, AccountData $data): StreamedResponse
    {
        return $this->file($request->user(), $data);
    }

    /** The app opens this in the browser, where the person isn't signed in. */
    public function signedData(User $user, AccountData $data): StreamedResponse
    {
        abort_if($user->isSuspended(), 404);

        return $this->file($user, $data);
    }

    private function file(User $user, AccountData $data): StreamedResponse
    {
        $json = json_encode($data->for($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response()->streamDownload(fn () => print ($json), 'carmaxing-data.json', [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
