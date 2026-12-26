<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LeadContactedStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ExtractLeadsFromMobileBg;
use App\Jobs\SyncLeadListingCounts;
use App\Mail\LeadInviteMail;
use App\Models\EmailStop;
use App\Models\Lead;
use App\Models\LeadExtractionRun;
use App\Models\Region;
use App\Services\MobileBg\MobileBgDealersDirectoryScraper;
use App\Support\LocationCatalog;
use App\Support\ManagedQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $sort = $request->string('sort')->toString() ?: 'cars_desc';

        $query = Lead::query()
            ->with(['company', 'region']);

        $this->applySort($query, $sort);

        if ($city = $request->string('city')->trim()->toString()) {
            $query->where(function ($cityQuery) use ($city) {
                $cityQuery->where('city', $city)->orWhere('source_city', $city);
            });
        }

        if ($request->string('contacted')->toString() === LeadContactedStatus::PendingInvite->value) {
            $query->where('contacted_status', LeadContactedStatus::PendingInvite);
        } elseif ($request->string('contacted')->toString() === LeadContactedStatus::EmailSent->value) {
            $query->where('contacted_status', LeadContactedStatus::EmailSent);
        }

        if ($request->string('onboarded')->toString() === '1') {
            $query->whereNotNull('company_id');
        } elseif ($request->string('onboarded')->toString() === '0') {
            $query->whereNull('company_id');
        }

        if ($search = $request->string('q')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('mobile_bg_url', 'like', "%{$search}%");
            });
        }

        $leads = $query->paginate(25)->withQueryString();

        $activeRun = LeadExtractionRun::query()
            ->whereIn('status', [LeadExtractionRun::STATUS_PENDING, LeadExtractionRun::STATUS_RUNNING])
            ->latest()
            ->first();

        $recentRuns = LeadExtractionRun::query()->latest()->limit(5)->get();

        return view('admin.leads.index', compact('leads', 'activeRun', 'recentRuns', 'sort'));
    }

    public function create(): View
    {
        return view('admin.leads.create');
    }

    private function uniqueLeadSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'lead';
        $slug = $base;
        $suffix = 1;

        while (Lead::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'cars_asc' => $query->orderBy('listings_count')->orderBy('name'),
            'name_asc' => $query->orderBy('name'),
            'name_desc' => $query->orderByDesc('name'),
            'newest' => $query->latest('extracted_at')->latest('id'),
            'oldest' => $query->oldest('extracted_at')->oldest('id'),
            default => $query->orderByDesc('listings_count')->orderBy('name'),
        };
    }

    public function store(Request $request, MobileBgDealersDirectoryScraper $directoryScraper): RedirectResponse
    {
        $data = $request->validate([
            'source_url' => ['required', 'string', 'max:500'],
        ]);

        $activeRun = LeadExtractionRun::query()
            ->whereIn('status', [LeadExtractionRun::STATUS_PENDING, LeadExtractionRun::STATUS_RUNNING])
            ->exists();

        if ($activeRun) {
            return back()->with('error', __('admin.lead_extraction_running'));
        }

        try {
            $normalizedUrl = $directoryScraper->normalizeDirectoryUrl($data['source_url']);
            $city = $directoryScraper->parseCityFromUrl($normalizedUrl);
        } catch (\InvalidArgumentException $exception) {
            return back()
                ->withInput()
                ->with('error', $exception->getMessage());
        }

        $run = LeadExtractionRun::query()->create([
            'source_url' => $normalizedUrl,
            'city_slug' => $city['slug'],
            'city_label' => $city['label'],
            'status' => LeadExtractionRun::STATUS_PENDING,
        ]);

        ManagedQueue::dispatch(new ExtractLeadsFromMobileBg($run));

        $message = config('queue.default') === 'sync'
            ? __('admin.lead_extraction_completed_sync')
            : __('admin.lead_extraction_started');

        return back()->with('success', $message);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:leads,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'city' => ['nullable', 'string', 'max:255', Rule::in(LocationCatalog::allCities())],
            'website' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'email.unique' => __('admin.lead_email_taken'),
            'city.in' => __('admin.lead_city_invalid'),
        ]);

        $website = filled($data['website'] ?? null) ? trim($data['website']) : null;
        if ($website && ! str_contains($website, '://')) {
            $website = 'https://'.$website;
        }

        $city = filled($data['city'] ?? null) ? $data['city'] : null;
        $regionId = null;

        if ($city && ($regionSlug = LocationCatalog::regionSlugForCity($city))) {
            $regionId = Region::query()->where('slug', $regionSlug)->value('id');
        }

        Lead::query()->create([
            'name' => $data['name'],
            'slug' => $this->uniqueLeadSlug($data['name']),
            'email' => $data['email'],
            'phone' => filled($data['phone'] ?? null) ? $data['phone'] : null,
            'city' => $city,
            'region_id' => $regionId,
            'website' => $website,
            'address' => filled($data['address'] ?? null) ? $data['address'] : null,
            'description' => filled($data['description'] ?? null) ? $data['description'] : null,
            'listings_count' => 0,
            'contacted_status' => LeadContactedStatus::PendingInvite,
        ]);

        return redirect()
            ->route('admin.leads.index')
            ->with('success', __('admin.lead_created'));
    }

    public function refreshListingCounts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'city' => ['nullable', 'string', 'max:255'],
        ]);

        ManagedQueue::dispatch(new SyncLeadListingCounts($data['city'] ?? null));

        $message = config('queue.default') === 'sync'
            ? __('admin.lead_counts_refreshed_sync')
            : __('admin.lead_counts_refresh_started');

        return back()->with('success', $message);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $lead->update([
            'email' => $data['email'] ?: null,
        ]);

        return back()->with('success', __('admin.lead_updated'));
    }

    public function sendInvite(Lead $lead): RedirectResponse
    {
        if ($lead->isOnboarded()) {
            return back()->with('error', __('admin.lead_already_onboarded'));
        }

        if (! $lead->email) {
            return back()->with('error', __('admin.lead_no_email'));
        }

        if (EmailStop::has($lead->email)) {
            return back()->with('error', __('admin.lead_stopped'));
        }

        // The dealers come from a Bulgarian directory, whatever language the admin uses.
        Mail::to($lead->email)->locale('bg')->send(new LeadInviteMail($lead));

        $lead->update([
            'contacted_status' => LeadContactedStatus::EmailSent,
            'contacted_at' => now(),
        ]);

        return back()->with('success', __('admin.lead_invite_sent', ['email' => $lead->email]));
    }
}
