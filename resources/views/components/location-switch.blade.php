@props(['locationType' => 'bg'])

@once
<style>
    .location-switch {
        display: inline-flex;
        height: 1.75rem;
        overflow: hidden;
        border-radius: 9999px;
        border: 1px solid var(--color-border);
        font-size: 0.75rem;
        line-height: 1;
        font-weight: 600;
    }
    .location-switch label {
        position: relative;
        display: flex;
        align-items: center;
        padding: 0 0.75rem;
        cursor: pointer;
    }
    .location-switch input {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .location-switch label:has(input:checked) {
        background: var(--color-brand-600);
        color: #fff;
    }
</style>
@endonce

<div class="location-switch" role="radiogroup" aria-label="{{ __('messages.location') }}">
    <label>
        <input type="radio" name="location_type" value="bg" x-model="locationType" @checked($locationType === 'bg')>
        <span>{{ __('messages.location_bulgaria') }}</span>
    </label>
    <label>
        <input type="radio" name="location_type" value="abroad" x-model="locationType" @checked($locationType === 'abroad')>
        <span>{{ __('messages.location_abroad') }}</span>
    </label>
</div>
