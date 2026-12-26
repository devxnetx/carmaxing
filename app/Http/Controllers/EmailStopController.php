<?php

namespace App\Http\Controllers;

use App\Models\EmailStop;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\Emails\EmailPreferences;
use App\Services\Emails\StopLink;
use App\Services\SavedSearches;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The page behind the unsubscribe link in an email. Nobody has to sign in. */
class EmailStopController extends Controller
{
    public function __construct(
        private EmailPreferences $preferences,
        private SavedSearches $searches,
    ) {}

    /** Opening the page changes nothing, because mail programs open links by themselves to check them. */
    public function show(string $kind, string $target, string $signature): View|Response
    {
        abort_unless(StopLink::isValid($kind, $target, $signature), 404);

        $subject = $this->subject($kind, $target);
        $sample = StopLink::isSample($target);

        if ($subject === null && ! $sample) {
            return response()->view('emails-stop.gone', [], 410);
        }

        $locale = match (true) {
            $subject instanceof User => $subject->preferredLocale(),
            $subject instanceof SavedSearch => $subject->user?->preferredLocale(),
            default => null,
        };

        if ($locale !== null) {
            app()->setLocale($locale);
        }

        return view('emails-stop.show', [
            'action' => route('emails.stop.store', compact('kind', 'target', 'signature')),
            'stopped' => $subject !== null && ! $this->enabled($kind, $subject),
            'sample' => $sample,
            'name' => $subject instanceof SavedSearch
                ? __('emails.kinds.search.named', ['name' => $subject->name])
                : __('emails.kinds.'.$kind.'.title'),
            'address' => match (true) {
                $subject instanceof User => $subject->email,
                $subject instanceof SavedSearch => $subject->user?->email,
                default => $subject,
            },
            'hasAccount' => $kind !== StopLink::ADDRESS || ($subject && $this->preferences->accountOf($subject) !== null),
            'otherSearches' => $subject instanceof SavedSearch
                ? SavedSearch::query()->where('user_id', $subject->user_id)->whereKeyNot($subject->id)->where('alert_enabled', true)->count()
                : 0,
        ]);
    }

    /** Also called by Gmail and other mail programs when the person presses their own unsubscribe button. */
    public function store(Request $request, string $kind, string $target, string $signature): RedirectResponse|Response
    {
        abort_unless(StopLink::isValid($kind, $target, $signature), 404);

        $subject = $this->subject($kind, $target);

        if ($subject !== null) {
            $this->change($kind, $subject, $request->boolean('enabled'), $request->boolean('all'));
        }

        if ($request->has('List-Unsubscribe')) {
            return response('', 200);
        }

        return redirect()->route('emails.stop', compact('kind', 'target', 'signature'));
    }

    private function subject(string $kind, string $target): User|SavedSearch|string|null
    {
        return match ($kind) {
            StopLink::ADDRESS => StopLink::address($target),
            StopLink::SEARCH => SavedSearch::query()->with('user')->find($target),
            default => User::query()->whereNotNull('email')->find($target),
        };
    }

    private function enabled(string $kind, User|SavedSearch|string $subject): bool
    {
        return match (true) {
            $subject instanceof User => $this->preferences->allows($subject, $kind),
            $subject instanceof SavedSearch => $subject->alert_enabled,
            default => ! EmailStop::has($subject),
        };
    }

    private function change(string $kind, User|SavedSearch|string $subject, bool $enabled, bool $all): void
    {
        if ($subject instanceof User) {
            $this->preferences->set($subject, $kind, $enabled, 'email');

            return;
        }

        if (is_string($subject)) {
            $this->preferences->setForAddress($subject, $enabled);

            return;
        }

        $this->searches->setAlert($subject, $enabled);

        if ($all && ! $enabled) {
            SavedSearch::query()->where('user_id', $subject->user_id)->update(['alert_enabled' => false]);
        }
    }
}
