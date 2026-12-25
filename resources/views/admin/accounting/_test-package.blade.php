<section class="card p-5">
    <h2 class="font-semibold">{{ __('admin.accounting_test_heading') }}</h2>
    <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.accounting_sample_help') }}</p>
    <div class="mt-4 flex flex-wrap gap-3">
        @if($hasTests)
            <a href="{{ route('admin.accounting.exports.download', ['year' => $year, 'month' => $month, 'test' => 1]) }}" class="btn-secondary">{{ __('admin.accounting_download_test') }}</a>
            <form method="POST" action="{{ route('admin.accounting.exports.send') }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="test" value="1">
                <button type="submit" class="btn-secondary">{{ __('admin.accounting_send') }}</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.accounting.exports.samples') }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <button type="submit" class="btn-secondary">{{ __('admin.accounting_samples') }}</button>
            </form>
        @endif
    </div>
</section>
