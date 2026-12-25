@props(['locationType' => 'bg'])

<div class="location-switch segmented" role="radiogroup" aria-label="{{ __('messages.location') }}">
    <label>
        <input type="radio" name="location_type" value="bg" x-model="locationType" @checked($locationType === 'bg')>
        <span>{{ __('messages.location_bulgaria') }}</span>
    </label>
    <label>
        <input type="radio" name="location_type" value="abroad" x-model="locationType" @checked($locationType === 'abroad')>
        <span>{{ __('messages.location_abroad') }}</span>
    </label>
</div>
