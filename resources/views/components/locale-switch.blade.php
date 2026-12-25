<div {{ $attributes->class(['locale-switch']) }}>
    @foreach(['bg', 'en'] as $locale)
        <a
            href="{{ route('locale.switch', $locale) }}"
            @class(['is-on' => app()->getLocale() === $locale])
            @if(app()->getLocale() === $locale) aria-current="true" @endif
        >{{ strtoupper($locale) }}</a>
    @endforeach
</div>
