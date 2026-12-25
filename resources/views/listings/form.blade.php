@extends('layouts.app')

@section('title', $listing->exists ? __('messages.edit') : __('messages.new_listing'))

@section('content')
<div class="listing-form-page mx-auto max-w-4xl px-4 py-5 lg:py-8">
    <style>
        .listing-form-page { --listing-wizard-h: 65px; --listing-dock-h: 69px; }
        @media (max-width: 1023px) {
            /* The wizard has its own buttons at the bottom. */
            .phone-nav { display: none !important; }
            :root:has(.listing-wizard) { --phone-nav-space: calc(69px + env(safe-area-inset-bottom, 0px)); }
            .listing-form-head { display: none; }
            .listing-form-page {
                padding-top: var(--listing-wizard-h);
                padding-bottom: 1rem;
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
                bottom: 0;
                padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));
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
            <h1 class="page-title">{{ $listing->exists ? __('messages.edit') : __('messages.new_listing') }}</h1>
            <p class="page-lead">{{ __('messages.listing_form_help') }}</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn-secondary">{{ __('messages.my_listings') }}</a>
    </div>

    @include('listings._form-body')
</div>
@endsection