<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MarketingEmail;
use App\Models\Lead;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Throwable;

class EmailerController extends Controller
{
    public function create(): View
    {
        return view('admin.emailer.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $to = $this->addresses($request->input('to'));
        $cc = array_values(array_diff($this->addresses($request->input('cc')), $to));
        $bcc = array_values(array_diff($this->addresses($request->input('bcc')), $to, $cc));
        $body = RichText::sanitize($request->input('body'));

        $validator = Validator::make([
            'title' => $request->input('title'),
            'to' => $to,
            'cc' => $cc,
            'bcc' => $bcc,
            'body' => $body,
        ], [
            'title' => ['required', 'string', 'max:200'],
            'to' => ['required', 'array', 'size:1'],
            'to.*' => ['required', 'email', 'max:255'],
            'cc' => ['array', 'max:50'],
            'cc.*' => ['email', 'max:255'],
            'bcc' => ['array', 'max:50'],
            'bcc.*' => ['email', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
        ], [
            'to.required' => __('admin.emailer_receiver_required'),
            'to.size' => __('admin.emailer_receiver_one'),
            'body.required' => __('admin.emailer_body_required'),
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput([
                    'title' => $request->input('title'),
                    'to' => $to,
                    'cc' => $cc,
                    'bcc' => $bcc,
                    'body' => $request->input('body'),
                ]);
        }

        $validated = $validator->validated();

        try {
            $pending = Mail::to($validated['to'][0]);
            if ($validated['cc'] !== []) {
                $pending->cc($validated['cc']);
            }
            if ($validated['bcc'] !== []) {
                $pending->bcc($validated['bcc']);
            }
            $pending->send(new MarketingEmail(
                $validated['title'],
                $validated['body'],
                (string) $request->user()->email,
            ));
        } catch (Throwable $exception) {
            report($exception);

            return back()
                ->withInput()
                ->with('error', __('admin.emailer_failed'));
        }

        return redirect()
            ->route('admin.emailer.create')
            ->with('success', __('admin.emailer_sent'));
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
