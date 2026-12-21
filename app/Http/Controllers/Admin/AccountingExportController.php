<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Services\Accounting\AccountingPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AccountingExportController extends Controller
{
    public function __construct(private AccountingPackage $package) {}

    public function index(Request $request): View
    {
        return view('admin.accounting.exports', [
            'year' => (int) $request->input('year', now('Europe/Sofia')->year),
            'month' => (int) $request->input('month', now('Europe/Sofia')->month),
            'settings' => CompanySetting::current(),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        [$year, $month] = $this->period($request);
        $this->package->send($year, $month, true);

        return redirect()
            ->route('admin.accounting.exports', ['year' => $year, 'month' => $month])
            ->with('success', __('admin.accounting_sent'));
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
        $path = $this->package->packagePath($year, $month);
        abort_unless(is_file($path), 404);

        return response()->download($path, basename($path));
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
