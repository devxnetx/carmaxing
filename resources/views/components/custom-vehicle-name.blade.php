@props(['brand' => null, 'model' => null])

{{-- Shown under the brand and model choices when one of them is "Other". Needs listingBrandModel around it. --}}
@foreach(['brand' => $brand, 'model' => $model] as $part => $value)
    <div x-show="{{ $part }}IsOther" x-cloak @class(['sm:col-start-2' => $part === 'model'])>
        <label class="label" for="custom-{{ $part }}">{{ __('messages.custom_'.$part) }} *</label>
        <input
            type="text"
            id="custom-{{ $part }}"
            name="custom_{{ $part }}"
            value="{{ $value }}"
            maxlength="60"
            class="input @error('custom_'.$part) border-[var(--color-danger)] @enderror"
            :required="{{ $part }}IsOther"
            :disabled="!{{ $part }}IsOther"
        >
        @error('custom_'.$part)<p class="mt-1 text-[0.8125rem] text-red-600">{{ $message }}</p>@enderror
    </div>
@endforeach
