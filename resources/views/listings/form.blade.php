@extends('layouts.app')

@section('title', $listing->exists ? __('messages.edit') : __('messages.new_listing'))

@section('content')
<div class="listing-form-page mx-auto max-w-4xl px-4 py-6 sm:py-8">
    <style>
        .listing-form-page { --listing-wizard-h: 50px; --listing-dock-h: 72px; }
        @media (max-width: 1023px) {
            .listing-form-head { display: none; }
            .listing-form-page {
                padding-top: var(--listing-wizard-h);
                padding-bottom: var(--listing-dock-h);
            }
            .listing-form-page .listing-wizard {
                position: fixed;
                top: env(safe-area-inset-top, 0px);
                left: 0;
                right: 0;
                z-index: 35;
                margin: 0;
            }
            .listing-form-page .listing-dock {
                position: fixed;
                left: 0;
                right: 0;
                bottom: var(--phone-nav-space, 66px);
                z-index: 35;
                margin: 0;
            }
            .listing-form-page .listing-form {
                scroll-margin-top: calc(var(--listing-wizard-h) + env(safe-area-inset-top, 0px));
            }
            .listing-form-page .listing-form > [data-step] { margin-top: 0; }
        }
    </style>
    <div class="listing-form-head mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $listing->exists ? __('messages.edit') : __('messages.new_listing') }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('messages.listing_form_help') }}</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn-secondary text-sm">{{ __('messages.my_listings') }}</a>
    </div>

    @include('listings._form-body')
</div>
@endsection