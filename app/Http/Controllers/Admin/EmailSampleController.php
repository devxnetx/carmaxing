<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Emails\EmailSamples;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Mime\Email;
use Throwable;

/** Every email of the site on one page, with a preview and a button that sends one of each. */
class EmailSampleController extends Controller
{
    public function __construct(private EmailSamples $samples) {}

    public function index(Request $request): View
    {
        $locale = $this->locale($request);
        $groups = [];

        foreach (EmailSamples::groups() as $group => $keys) {
            foreach ($keys as $key) {
                $mail = $this->samples->make($key, $request->user()->email, $locale);
                [$name, $when] = __('emails.samples.list.'.$key);

                $groups[$group][] = [
                    'key' => $key,
                    'number' => EmailSamples::number($key),
                    'name' => $name,
                    'when' => $when,
                    'subject' => $mail->envelope()->subject,
                    'stop' => filled($mail->stopUrl ?? null),
                ];
            }
        }

        return view('admin.emails.index', [
            'groups' => $groups,
            'locale' => $locale,
            'count' => count(EmailSamples::keys()),
            'devTo' => app()->environment('local') ? config('mail.dev_to') : null,
        ]);
    }

    /** The email itself, shown in a frame on the page. */
    public function show(Request $request, string $key): Response
    {
        abort_unless(in_array($key, EmailSamples::keys(), true), 404);

        $html = $this->samples->make($key, $request->user()->email, $this->locale($request))->render();

        // A link opens in a new tab, not inside the small frame.
        return response(str_replace('<head>', '<head><base target="_blank">', $html));
    }

    /**
     * One email to one address. The page asks for them one after the other, so the person sees
     * the progress and the mail service doesn't get 80 emails at once.
     */
    public function send(Request $request, string $key): JsonResponse
    {
        abort_unless(in_array($key, EmailSamples::keys(), true), 404);

        // Checked by hand, because outside the API a failed check answers with a redirect, which looks like success to the page.
        $check = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
            'locale' => ['required', Rule::in(['bg', 'en'])],
        ]);

        if ($check->fails()) {
            return response()->json(['message' => $check->errors()->first()], 422);
        }

        $data = $check->validated();

        $mail = $this->samples->make($key, $data['email'], $data['locale'])
            ->withSymfonyMessage(fn (Email $message) => $message->subject(__('emails.samples.subject', [
                'number' => EmailSamples::number($key),
                'subject' => $message->getSubject(),
            ])));

        try {
            Mail::to($data['email'])->send($mail);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => __('emails.samples.failed', ['reason' => $exception->getMessage()])], 502);
        }

        return response()->json(['ok' => true]);
    }

    private function locale(Request $request): string
    {
        return in_array($request->query('locale'), ['bg', 'en'], true) ? $request->query('locale') : app()->getLocale();
    }
}
