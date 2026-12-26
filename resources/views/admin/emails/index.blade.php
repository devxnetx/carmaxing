@extends('layouts.admin')

@section('title', __('emails.samples.title'))

@section('content')
<div class="w-full" x-data="emailSamples(@js([
    'keys' => \App\Services\Emails\EmailSamples::keys(),
    'subjects' => collect($groups)->flatten(1)->pluck('subject', 'key'),
    'locale' => $locale,
    'mine' => auth()->user()->email,
    'sendUrl' => route('admin.emails.send', 'KEY'),
    'showUrl' => route('admin.emails.show', ['key' => 'KEY', 'locale' => $locale]),
    'texts' => [
        'bad' => __('emails.samples.bad_address'),
        'sending' => __('emails.samples.sending'),
        'finished' => __('emails.samples.finished'),
        'errors' => __('emails.samples.finished_errors'),
        'limit' => __('emails.samples.limit', ['count' => $count, 'total' => 2 * $count]),
    ],
]))">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('emails.samples.title') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('emails.samples.intro') }}</p>
    </div>

    @if($devTo)
        <p class="notice-warn mb-6">{{ __('emails.samples.dev_to', ['address' => $devTo]) }}</p>
    @endif

    <div class="card mb-8 p-6">
        <h2 class="font-semibold">{{ __('emails.samples.send_title') }}</h2>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('emails.samples.send_text') }}</p>
        <div class="mt-4 flex flex-wrap items-end gap-4">
            <div class="min-w-0 flex-1 basis-72">
                <label class="label" for="sample-addresses">{{ __('emails.samples.addresses') }}</label>
                <input type="text" id="sample-addresses" class="input" x-model="addresses" :disabled="busy" autocomplete="off">
            </div>
            <div>
                <span class="label">{{ __('emails.samples.language') }}</span>
                <div class="flex gap-2">
                    @foreach(['bg' => 'Български', 'en' => 'English'] as $code => $language)
                        <a href="{{ route('admin.emails.index', ['locale' => $code]) }}" class="{{ $locale === $code ? 'btn-primary' : 'btn-secondary' }}" @if($locale === $code) aria-current="true" @endif>{{ $language }}</a>
                    @endforeach
                </div>
            </div>
            <button type="button" class="btn-primary" @click="sendAll()" x-show="! busy">
                <span x-show="failed.length === 0">{{ __('emails.samples.send_all', ['count' => $count]) }}</span>
                <span x-show="failed.length > 0" x-cloak>{{ __('emails.samples.retry') }}</span>
            </button>
            <button type="button" class="btn-secondary" @click="stopped = true" x-show="busy" x-cloak>{{ __('emails.samples.stop') }}</button>
        </div>
        <p class="mt-3 text-xs text-[var(--color-text-muted)]" x-text="texts.limit"></p>
        <p class="mt-3 text-sm font-medium" x-show="status" x-text="status" x-cloak role="status"></p>
        <p class="mt-1 text-sm text-red-600" x-show="error" x-text="error" x-cloak role="alert"></p>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="space-y-5">
            @foreach($groups as $group => $emails)
                <section>
                    <h2 class="mb-2 text-sm font-semibold text-[var(--color-text-muted)]">{{ __('emails.samples.groups.'.$group) }}</h2>
                    <div class="card overflow-hidden">
                        @foreach($emails as $email)
                            <button type="button" @click="open(@js($email['key']))" :aria-pressed="shown === @js($email['key'])"
                                class="flex w-full items-start gap-3 border-t border-[var(--color-border)] px-4 py-3 text-left first:border-t-0 hover:bg-[var(--color-surface-3)]"
                                :class="shown === @js($email['key']) ? 'bg-[var(--color-accent-soft)]' : ''">
                                <span class="w-6 shrink-0 text-sm font-semibold tabular-nums text-[var(--color-text-muted)]">{{ $email['number'] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold">{{ $email['name'] }}</span>
                                    <span class="mt-0.5 block text-xs text-[var(--color-text-muted)]">{{ $email['when'] }}</span>
                                    <span class="mt-0.5 block text-xs {{ $email['stop'] ? 'text-brand-600' : 'text-[var(--color-text-muted)]' }}">{{ $email['stop'] ? __('emails.samples.has_stop') : __('emails.samples.no_stop') }}</span>
                                </span>
                                <x-icon name="check" class="h-4 w-4 shrink-0 text-green-600" x-show="sentKeys.includes('{{ $email['key'] }}')" x-cloak />
                            </button>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="card overflow-hidden lg:sticky lg:top-4" x-ref="preview">
            <div class="flex items-center justify-between gap-4 border-b border-[var(--color-border)] py-3 pl-5 pr-3">
                <p class="min-w-0 text-sm font-semibold" x-text="subjects[shown]"></p>
                <button type="button" class="btn-secondary shrink-0" @click="sendOne()" :disabled="busy">{{ __('emails.samples.send_one') }}</button>
            </div>
            <iframe :src="showUrl.replace('KEY', shown)" title="{{ __('emails.samples.title') }}" class="block h-[80vh] w-full bg-white" sandbox="allow-popups allow-popups-to-escape-sandbox"></iframe>
        </div>
    </div>
</div>
@endsection
