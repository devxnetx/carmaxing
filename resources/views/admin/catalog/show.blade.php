@extends('layouts.admin')

@section('title', $brand->name)

@section('content')
<div class="w-full">
    <a href="{{ route('admin.catalog.index') }}" class="text-sm text-brand-600 hover:underline">{{ __('admin.catalog_back') }}</a>
    <div class="mb-6 mt-2 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">{{ $brand->name }}</h1>
        @if($counts->isEmpty())
            <form method="POST" action="{{ route('admin.catalog.brands.destroy', $brand) }}" onsubmit="return confirm(@js(__('admin.catalog_delete_confirm')))">
                @csrf
                @method('DELETE')
                <x-admin-action icon="x" tone="danger">{{ __('admin.catalog_delete') }}</x-admin-action>
            </form>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.catalog.models.store', $brand) }}" class="card mb-6 flex flex-wrap items-end gap-3 p-4">
        @csrf
        <div>
            <label class="label" for="model-name">{{ __('admin.catalog_model') }}</label>
            <input id="model-name" name="name" value="{{ old('name') }}" class="input" maxlength="60" required>
            @error('name')<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
        </div>
        @if($series->isNotEmpty())
            <div>
                <label class="label" for="model-series">{{ __('admin.catalog_series') }}</label>
                <select id="model-series" name="parent_id" class="input">
                    <option value="">{{ __('admin.catalog_no_series') }}</option>
                    @foreach($series as $item)
                        <option value="{{ $item->id }}" @selected((string) old('parent_id') === (string) $item->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button type="submit" class="btn-primary text-sm">{{ __('admin.catalog_add_model') }}</button>
    </form>

    <x-admin-table :headers="[__('admin.catalog_model'), __('admin.catalog_ads'), '']">
        @foreach($models as $model)
            <tr class="hover:bg-[var(--color-surface-3)]">
                <td class="px-4 py-3">{{ $model->parent ? $model->parent->name.' › ' : '' }}{{ $model->name }}</td>
                <td class="px-4 py-3">{{ $counts[$model->id] ?? 0 }}</td>
                <td class="px-4 py-3 text-right">
                    @if(! $model->is_other && ! isset($counts[$model->id]))
                        <form method="POST" action="{{ route('admin.catalog.models.destroy', [$brand, $model]) }}" onsubmit="return confirm(@js(__('admin.catalog_delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <x-admin-action icon="x" tone="danger">{{ __('admin.catalog_delete') }}</x-admin-action>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin-table>
</div>
@endsection
