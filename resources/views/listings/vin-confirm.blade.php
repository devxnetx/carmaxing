@if($match = session('vin_match'))
    <p class="mb-2 text-sm text-amber-700">
        {{ __('messages.vin_duplicate') }}
        <a href="{{ $match['url'] }}" class="font-semibold underline">{{ $match['title'] }}</a>
    </p>
    <label class="mb-2 flex items-start gap-2 text-sm">
        <input type="checkbox" name="confirm_duplicate_vin" value="1" required class="mt-1">
        <span>{{ __('messages.vin_duplicate_confirm') }}</span>
    </label>
@endif
