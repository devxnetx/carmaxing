<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Services\StaffInvites;
use App\Support\ActingProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function __construct(private StaffInvites $invites) {}

    public function index(): View
    {
        $company = $this->owned();
        $members = CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED])
            ->orderBy('id')
            ->get();

        return view('company.staff', [
            'company' => $company,
            'members' => $members,
            'used' => $members->count(),
            'cap' => StaffInvites::CAP,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->owned();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:staff'],
        ]);

        $this->invites->send($company, $request->user(), $data['email'], $data['role']);

        return back()->with('success', __('messages.staff_invited'));
    }

    public function destroy(CompanyMember $member): RedirectResponse
    {
        $company = $this->owned();
        abort_unless((int) $member->company_id === (int) $company->id, 404);
        abort_unless(in_array($member->status, [CompanyMember::PENDING, CompanyMember::ACCEPTED], true), 404);

        $member->update([
            'status' => CompanyMember::REVOKED,
            'responded_at' => now(),
        ]);

        return back()->with('success', __('messages.staff_revoked'));
    }

    private function owned(): Company
    {
        $user = auth()->user();
        $company = ActingProfile::company($user);
        abort_unless($company && (int) $company->user_id === (int) $user->id, 403);

        return $company;
    }
}
