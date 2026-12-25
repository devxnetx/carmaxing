<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Services\Accounting\AccountingPackage;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AccountingExportController extends Controller
{
    public function __construct(private AccountingPackage $package) {}

    public function index(Request $request): View
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);
        $testMode = CompanySetting::testMode();
        $first = $this->firstMonth($testMode);
        $year = (int) ($data['year'] ?? $first->year);
        $month = (int) ($data['month'] ?? $first->month);

        return view('admin.accounting.exports', [
            'year' => $year,
            'month' => $month,
            'testMode' => $testMode,
            'settings' => CompanySetting::current(),
            'real' => $this->package->month($year, $month, false),
            'test' => $this->package->month($year, $month, true),
            'alerts' => StripeAlert::query()->latest('id')->limit(20)->get(),
            'failedInvoices' => Invoice::query()->whereNotNull('mail_failed_at')->latest('mail_failed_at')->limit(20)->get(),
            'failedNotes' => CreditNote::query()->whereNotNull('mail_failed_at')->latest('mail_failed_at')->limit(20)->get(),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        [$year, $month] = $this->period($request);
        $this->package->send($year, $month, $request->boolean('test'));

        return redirect()
            ->route('admin.accounting.exports', ['year' => $year, 'month' => $month])
            ->with('success', __('admin.accounting_sent', ['email' => CompanySetting::current()->accountant_email]));
    }

    public function downloadNow(Request $request): BinaryFileResponse
    {
        [$year, $month] = $this->period($request);
        $path = $this->package->archive($year, $month, $request->boolean('test'));

        return response()->download($path, basename($path));
    }

    public function samples(Request $request): RedirectResponse
    {
        [$year, $month] = $this->period($request);
        $invoice = $this->package->generateSample($year, $month, $request->user());

        return redirect()
            ->route('admin.accounting.exports', ['year' => $year, 'month' => $month])
            ->with($invoice ? 'success' : 'error', $invoice
                ? __('admin.accounting_sample_created', ['number' => $invoice->number])
                : __('admin.accounting_sample_exists'));
    }

    public function download(Request $request, int $year, int $month): BinaryFileResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $path = $this->package->packagePath($year, $month, $request->boolean('test'));
        abort_unless(is_file($path), 404);

        return response()->download($path, basename($path));
    }

    /** The accountant needs the month that has just ended. When it is empty, the current one opens. */
    private function firstMonth(bool $test): CarbonInterface
    {
        $now = now('Europe/Sofia');
        $last = $now->copy()->subMonthNoOverflow();
        $data = $this->package->month($last->year, $last->month, $test);

        return $data['invoices']->isEmpty() && $data['notes']->isEmpty() ? $now : $last;
    }

    /** @return array{0: int, 1: int} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        return [(int) $data['year'], (int) $data['month']];
    }
}
