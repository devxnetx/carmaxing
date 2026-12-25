<?php

namespace App\Http\Controllers;

use App\Models\CompanyMember;
use App\Support\ActingProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffInviteController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $invite = ActingProfile::pendingInvite($request->user());

        if (! $invite || ! $invite->company) {
            return redirect()->route('dashboard');
        }

        return view('company.invite', [
            'invite' => $invite,
            'company' => $invite->company,
        ]);
    }

    public function accept(Request $request, CompanyMember $member): RedirectResponse
    {
        $this->respond($request, $member, CompanyMember::ACCEPTED);

        return $this->next($request);
    }

    public function dismiss(Request $request): RedirectResponse
    {
        $invite = ActingProfile::pendingInvite($request->user());

        if ($invite) {
            $request->session()->put('hide_staff_invite', $invite->id);
        }

        return back();
    }

    public function decline(Request $request, CompanyMember $member): RedirectResponse
    {
        $this->respond($request, $member, CompanyMember::DECLINED);

        return $this->next($request);
    }

    private function respond(Request $request, CompanyMember $member, string $status): void
    {
        ActingProfile::attachPending($request->user());
        $member->refresh();
        abort_unless((int) $member->user_id === (int) $request->user()->id, 403);
        abort_unless($member->status === CompanyMember::PENDING, 404);

        $member->update([
            'status' => $status,
            'responded_at' => now(),
        ]);
    }

    private function next(Request $request): RedirectResponse
    {
        if (ActingProfile::pendingInvite($request->user())) {
            return redirect()->route('staff.invite');
        }

        return redirect()->route('dashboard');
    }
}
