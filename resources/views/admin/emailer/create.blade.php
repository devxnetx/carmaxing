@extends('layouts.admin')

@section('title', __('admin.emailer_heading'))

@section('content')
@php
    $selectedTo = array_values(array_filter((array) old('to', []), fn ($value) => is_string($value) && $value !== ''));
    $selectedCc = array_values(array_filter((array) old('cc', []), fn ($value) => is_string($value) && $value !== ''));
    $selectedBcc = array_values(array_filter((array) old('bcc', []), fn ($value) => is_string($value) && $value !== ''));
    $body = old('body', '');
@endphp
<div class="mx-auto w-full max-w-3xl">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('admin.emailer_heading') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.emailer_intro') }}</p>
    </div>

    <form method="POST" action="{{ route('admin.emailer.store') }}" class="card emailer-fields space-y-4 p-6">
        @csrf
        <div>
            <label class="label" for="emailer-title">{{ __('admin.emailer_title') }}</label>
            <input type="text" name="title" id="emailer-title" class="input" value="{{ old('title') }}" required maxlength="200">
            @error('title')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label class="label" for="emailer-to">{{ __('admin.emailer_receiver') }}</label>
            <select id="emailer-to" name="to[]" class="emailer-address" multiple data-max="1" data-placeholder="{{ __('admin.emailer_receiver') }}">
                @foreach($selectedTo as $email)
                    <option value="{{ $email }}" selected>{{ $email }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('admin.emailer_receiver_hint') }}</p>
            @error('to')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @foreach($errors->get('to.*') as $message)
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @endforeach
        </div>

        <div>
            <label class="label" for="emailer-cc">{{ __('admin.emailer_cc') }}</label>
            <select id="emailer-cc" name="cc[]" class="emailer-address" multiple data-placeholder="{{ __('admin.emailer_cc') }}">
                @foreach($selectedCc as $email)
                    <option value="{{ $email }}" selected>{{ $email }}</option>
                @endforeach
            </select>
            @error('cc')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @foreach($errors->get('cc.*') as $message)
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @endforeach
        </div>

        <div>
            <label class="label" for="emailer-bcc">{{ __('admin.emailer_bcc') }}</label>
            <select id="emailer-bcc" name="bcc[]" class="emailer-address" multiple data-placeholder="{{ __('admin.emailer_bcc') }}">
                @foreach($selectedBcc as $email)
                    <option value="{{ $email }}" selected>{{ $email }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-[var(--color-text-muted)]">{{ __('admin.emailer_pills_hint') }}</p>
            @error('bcc')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @foreach($errors->get('bcc.*') as $message)
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @endforeach
        </div>

        <div
            class="description-editor"
            x-data="richTextEditor(@js($body), @js([
                'bold' => __('messages.form_bold'),
                'italic' => __('messages.form_italic'),
                'underline' => __('messages.form_underline'),
                'ordered' => __('messages.form_list_ordered'),
                'bullet' => __('messages.form_list'),
                'link' => __('messages.form_link'),
                'clear' => __('messages.form_clear_format'),
            ]))"
        >
            <label class="label">{{ __('admin.emailer_body') }}</label>
            <div x-ref="editor"></div>
            <textarea x-ref="input" name="body" class="hidden">{{ $body }}</textarea>
            @error('body')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="btn-primary">{{ __('admin.emailer_send') }}</button>
    </form>
</div>

<link rel="stylesheet" href="{{ asset('vendor/select2/select2.min.css') }}">
<style>
    .emailer-fields .select2-container { width: 100% !important; }
    .emailer-fields .select2-container--default .select2-selection--multiple {
        background: var(--color-surface);
        border: 1px solid var(--color-border);
        border-radius: 0.5rem;
        min-height: 2.75rem;
        padding: 2px 8px;
    }
    .emailer-fields .select2-container--default.select2-container--focus .select2-selection--multiple {
        border-color: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.2);
        outline: none;
    }
    .emailer-fields .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background: var(--color-surface-3);
        border: 1px solid var(--color-border);
        border-radius: 999px;
        color: var(--color-text);
        margin-top: 4px;
        padding: 2px 8px;
    }
    .emailer-fields .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        border: 0;
        background: transparent;
        color: var(--color-text-muted);
    }
    .emailer-fields .select2-container--default .select2-search--inline .select2-search__field {
        color: var(--color-text);
        margin-top: 6px;
    }
    .select2-container--open { z-index: 60; }
    .select2-container--default .select2-dropdown {
        background: var(--color-surface);
        border-color: var(--color-border);
        color: var(--color-text);
        border-radius: 0.5rem;
        overflow: hidden;
    }
    .select2-container--default .select2-results__option { color: var(--color-text); padding: 8px 12px; }
    .select2-container--default .select2-results__option--selected { background: var(--color-surface-3); }
    .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable { background: #1d4ed8; color: #fff; }
    .select2-container--default .select2-search--dropdown .select2-search__field {
        background: var(--color-surface);
        color: var(--color-text);
        border-color: var(--color-border);
        border-radius: 0.375rem;
    }
</style>
<script src="{{ asset('vendor/select2/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/select2/select2.min.js') }}"></script>
<script>
    (function () {
        if (!window.jQuery || !jQuery.fn.select2) return;
        var labels = @js([
            'none' => __('admin.emailer_no_results'),
            'searching' => __('admin.emailer_searching'),
            'maxOne' => __('admin.emailer_max_one'),
        ]);
        var endpoint = @js(route('admin.emailer.leads'));
        function validEmail(value) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
        }
        jQuery('select.emailer-address').each(function () {
            var field = jQuery(this);
            var max = Number(field.attr('data-max') || 0);
            field.select2({
                width: '100%',
                placeholder: field.attr('data-placeholder') || '',
                tags: true,
                tokenSeparators: [' ', ','],
                closeOnSelect: max === 1,
                maximumSelectionLength: max > 0 ? max : 0,
                minimumInputLength: 1,
                ajax: {
                    url: endpoint,
                    delay: 200,
                    data: function (params) { return { q: params.term || '' }; },
                    processResults: function (data) { return { results: (data && data.results) || [] }; }
                },
                createTag: function (params) {
                    var term = jQuery.trim(params.term || '');
                    if (!validEmail(term)) return null;
                    return { id: term, text: term };
                },
                language: {
                    noResults: function () { return labels.none; },
                    searching: function () { return labels.searching; },
                    maximumSelected: function () { return labels.maxOne; }
                }
            });
        });
    })();
</script>
@endsection
