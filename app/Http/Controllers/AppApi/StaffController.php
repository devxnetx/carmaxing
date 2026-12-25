<?php

namespace App\Http\Controllers\AppApi;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Services\StaffInvites;
use App\Support\ActingProfile;
use App\Support\AppApi\ListingPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function __construct(private StaffInvites $invites) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->owned($request);
        $members = $this->members($company);

        return response()->json([
            'data' => $members->map(fn (CompanyMember $member) => $this->payload($member))->values()->all(),
            'used' => $members->count(),
            'cap' => StaffInvites::CAP,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->owned($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:staff'],
        ]);
        $member = $this->invites->send($company, $request->user(), $data['email'], $data['role']);

        return response()->json([
            'data' => $this->payload($member),
            'message' => __('messages.staff_invited'),
        ], 201);
    }

    public function destroy(Request $request, CompanyMember $member): JsonResponse
    {
        $company = $this->owned($request);
        abort_unless((int) $member->company_id === (int) $company->id, 404);
        abort_unless(in_array($member->status, [CompanyMember::PENDING, CompanyMember::ACCEPTED], true), 404);
        $member->update([
            'status' => CompanyMember::REVOKED,
            'responded_at' => now(),
        ]);

        return response()->json(['message' => __('messages.staff_revoked')]);
    }

    public function switchProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'profile' => ['required', 'string', 'max:32'],
        ]);
        $user = $request->user();

        if ($data['profile'] === 'personal') {
            abort_if($user->isCompany(), 403);
        } else {
            abort_unless(ctype_digit($data['profile']), 422);
            $company = Company::query()->find((int) $data['profile']);
            abort_unless($company && ActingProfile::allows($user, $company), 403);
        }

        return response()->json(['data' => ['profile' => $data['profile']]]);
    }

    public function accept(Request $request, CompanyMember $member): JsonResponse
    {
        $this->respond($request, $member, CompanyMember::ACCEPTED);

        return response()->json(['data' => ListingPayload::user($request->user()->fresh())]);
    }

    public function decline(Request $request, CompanyMember $member): JsonResponse
    {
        $this->respond($request, $member, CompanyMember::DECLINED);

        return response()->json(['data' => ListingPayload::user($request->user()->fresh())]);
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

    private function owned(Request $request): Company
    {
        $company = ActingProfile::company($request->user(), $request);
        abort_unless($company && (int) $company->user_id === (int) $request->user()->id, 403);

        return $company;
    }

    private function members(Company $company)
    {
        return CompanyMember::query()
            ->where('company_id', $company->id)
            ->whereIn('status', [CompanyMember::PENDING, CompanyMember::ACCEPTED])
            ->orderBy('id')
            ->get();
    }

    /** @return array{id: int, email: string, role: string, status: string} */
    private function payload(CompanyMember $member): array
    {
        return [
            'id' => $member->id,
            'email' => $member->email,
            'role' => $member->role,
            'status' => $member->status,
        ];
    }
}
