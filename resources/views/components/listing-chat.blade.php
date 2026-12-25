@props(['listing'])

@php
    $viewer = auth()->user();
    $owns = $viewer && \App\Support\ActingProfile::belongsToSeller($viewer, $listing);
@endphp

<div class="card p-5">
    <h2 class="section-title">Съобщение</h2>
    @if(! $viewer)
        <p class="mt-3 text-sm text-[var(--color-text-muted)]">Влезте, за да пишете на продавача в чата.</p>
        <a href="{{ route('login') }}" class="btn-primary mt-3 inline-flex">Вход</a>
    @elseif($owns)
        <a href="{{ route('messages.index', ['listing' => $listing->id]) }}" class="btn-secondary mt-3 inline-flex">Съобщения по обявата</a>
    @elseif($listing->status?->value === 'sold')
        <p class="mt-3 text-sm text-[var(--color-text-muted)]">Обявата вече е продадена.</p>
    @else
        <form method="POST" action="{{ route('listings.messages.start', $listing) }}" class="mt-3 space-y-3">
            @csrf
            <div class="flex flex-wrap gap-2">
                @foreach(['interest' => 'Интересувам се от тази обява.', 'available' => 'Още ли е налична?', 'price' => 'Каква е последната цена?'] as $prompt => $label)
                    <button type="submit" name="prompt" value="{{ $prompt }}" class="btn-secondary">{{ $label }}</button>
                @endforeach
            </div>
            <textarea name="body" rows="3" class="input" maxlength="4000" placeholder="Или напишете свое съобщение"></textarea>
            <button class="btn-primary" type="submit">Изпрати съобщение</button>
        </form>
    @endif
</div>
