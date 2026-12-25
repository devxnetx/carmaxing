<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\ActingProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileSwitchController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'profile' => ['required', 'string', 'max:32'],
        ]);
        $user = $request->user();

        if ($data['profile'] === 'personal') {
            abort_if($user->isCompany(), 403);
            ActingProfile::remember($request, 'personal');

            return redirect()->route('dashboard');
        }

        abort_unless(ctype_digit($data['profile']), 422);
        $company = Company::query()->find((int) $data['profile']);
        abort_unless($company && ActingProfile::allows($user, $company), 403);
        ActingProfile::remember($request, (string) $company->id);

        return redirect()->route('dashboard');
    }
}
