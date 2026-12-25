@extends('layouts.admin')

@section('title', __('admin.nav_catalog'))

@section('content')
<div class="w-full">
    <div class="mb-6">
        <h1 class="text-2xl font-bold">{{ __('admin.nav_catalog') }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.catalog_subtitle') }}</p>
    </div>

    @if($errors->any())
        <p class="card mb-6 p-4 text-sm text-red-600" role="alert">{{ $errors->first() }}</p>
    @endif

    <h2 class="text-lg font-semibold">{{ __('admin.catalog_typed') }}</h2>
    <p class="mb-3 mt-1 text-sm text-[var(--color-text-muted)]">{{ __('admin.catalog_typed_hint') }}</p>
    <x-admin-table class="mb-8" :headers="[__('admin.catalog_brand'), __('admin.catalog_model'), __('admin.catalog_ads'), '']">
        @forelse($typed as $row)
            @php $form = 'adopt-'.$loop->index; @endphp
            <tr>
                <td class="px-4 py-3">
                    @if($row->custom_brand !== null)
                        <input form="{{ $form }}" name="brand" value="{{ $row->custom_brand }}" class="input" maxlength="60" required aria-label="{{ __('admin.catalog_brand') }}">
                    @else
                        {{ $row->brand?->name }}
                    @endif
                </td>
                <td class="px-4 py-3">
                    @if($row->custom_model !== null)
                        <input form="{{ $form }}" name="model" value="{{ $row->custom_model }}" class="input" maxlength="60" required aria-label="{{ __('admin.catalog_model') }}">
                    @else
                        —
                    @endif
                </td>
                <td class="px-4 py-3">{{ $row->total }}</td>
                <td class="px-4 py-3">
                    <form id="{{ $form }}" method="POST" action="{{ route('admin.catalog.adopt') }}">
                        @csrf
                        <input type="hidden" name="brand_id" value="{{ $row->brand_id }}">
                        <input type="hidden" name="typed_brand" value="{{ $row->custom_brand }}">
                        <input type="hidden" name="typed_model" value="{{ $row->custom_model }}">
                        <x-admin-action icon="plus" tone="primary">{{ __('admin.catalog_add') }}</x-admin-action>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="px-4 py-8 text-center text-[var(--color-text-muted)]">{{ __('admin.catalog_typed_empty') }}</td></tr>
        @endforelse
    </x-admin-table>

    <form method="POST" action="{{ route('admin.catalog.brands.store') }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
        @csrf
        <div>
            <label class="label" for="brand-name">{{ __('admin.catalog_brand') }}</label>
            <input id="brand-name" name="name" value="{{ old('name') }}" class="input" maxlength="60" required>
        </div>
        <button type="submit" class="btn-primary text-sm">{{ __('admin.catalog_add_brand') }}</button>
    </form>

    <x-admin-table :headers="[__('admin.catalog_brand'), __('admin.catalog_models'), __('admin.catalog_ads'), '']">
        @foreach($brands as $brand)
            <tr class="hover:bg-[var(--color-surface-3)]">
                <td class="px-4 py-3">
                    @if($brand->is_other)
                        {{ $brand->name }}
                    @else
                        <a href="{{ route('admin.catalog.show', $brand) }}" class="font-medium hover:text-brand-600">{{ $brand->name }}</a>
                    @endif
                </td>
                <td class="px-4 py-3">{{ $brand->models_count }}</td>
                <td class="px-4 py-3">{{ $brand->listings_count }}</td>
                <td class="px-4 py-3 text-[var(--color-text-muted)]">{{ $brand->is_popular ? __('admin.catalog_popular') : '' }}</td>
            </tr>
        @endforeach
    </x-admin-table>
</div>
@endsection
