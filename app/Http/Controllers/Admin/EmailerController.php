<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MarketingEmail;
use App\Models\EmailStop;
use App\Models\Lead;
use App\Services\Emails\BulkMail;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmailerController extends Controller
{
    /** An offer or an invitation. It has an unsubscribe link and skips addresses that refused. */
    public const OFFER = 'offer';

    /** A letter to one person, for example an answer to a question. */
    public const PERSONAL = 'personal';

    public function create(): View
    {
        return view('admin.emailer.create');
    }

    /** Every address gets its own email, so nobody sees the addresses of the others. */
    public function store(Request $request): RedirectResponse
    {
        $to = $this->addresses($request->input('to'));
        $body = RichText::sanitize($request->input('body'));

        $validator = Validator::make([
            'title' => $request->input('title'),
            'kind' => $request->input('kind'),
            'to' => $to,
            'body' => $body,
        ], [
            'title' => ['required', 'string', 'max:200'],
            'kind' => ['required', Rule::in([self::OFFER, self::PERSONAL])],
            'to' => ['required', 'array', 'max:'.($request->input('kind') === self::PERSONAL ? 1 : 50)],
            'to.*' => ['required', 'email', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ], [
            'to.required' => __('admin.emailer_receiver_required'),
            'to.max' => $request->input('kind') === self::PERSONAL
                ? __('admin.emailer_personal_one')
                : __('admin.emailer_receiver_max'),
            'body.required' => __('admin.emailer_body_required'),
        ]);

        $input = [
            'title' => $request->input('title'),
            'kind' => $request->input('kind'),
            'to' => $to,
            'body' => $request->input('body'),
        ];

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($input);
        }

        $data = $validator->validated();
        $offer = $data['kind'] === self::OFFER;
        $stopped = $offer ? array_values(array_filter($data['to'], EmailStop::has(...))) : [];
        $failed = [];

        foreach (array_diff($data['to'], $stopped) as $email) {
            $sent = BulkMail::send($email, fn () => new MarketingEmail(
                $data['title'],
                $data['body'],
                (string) $request->user()->email,
                $offer ? $email : null,
            ));

            if (! $sent) {
                $failed[] = $email;
            }
        }

        $count = count($data['to']) - count($stopped) - count($failed);
        $problems = array_filter([
            $stopped !== [] ? __('admin.emailer_stopped', ['addresses' => implode(', ', $stopped)]) : null,
            $failed !== [] ? __('admin.emailer_failed', ['addresses' => implode(', ', $failed)]) : null,
        ]);

        // The addresses that got the email leave the form, so a second press doesn't send it to them again.
        $response = $failed === []
            ? redirect()->route('admin.emailer.create')
            : back()->withInput([...$input, 'to' => $failed]);

        if ($count > 0) {
            $response->with('success', trans_choice('admin.emailer_sent', $count));
        }

        return $problems === [] ? $response : $response->with('error', implode(' ', $problems));
    }

    public function leads(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return response()->json(['results' => []]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = Lead::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->where(function ($query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['name', 'email'])
            ->map(fn (Lead $lead) => [
                'id' => $lead->email,
                'text' => trim($lead->name) !== '' ? $lead->name.' — '.$lead->email : $lead->email,
            ])
            ->values();

        return response()->json(['results' => $results]);
    }

    /**
     * @return array<int, string>
     */
    private function addresses(mixed $value): array
    {
        $items = is_array($value) ? $value : [$value];
        $addresses = [];

        foreach ($items as $item) {
            foreach (preg_split('/[\s,;]+/', (string) $item) ?: [] as $part) {
                $email = strtolower(trim($part));
                if ($email !== '') {
                    $addresses[$email] = $email;
                }
            }
        }

        return array_values($addresses);
    }
}
