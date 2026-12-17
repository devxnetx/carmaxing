<option value="">{{ $placeholder }}</option>
@foreach(\App\Support\LocationCatalog::cityGroups() as $group)
    <optgroup label="{{ $group['name'] }}">
        @foreach($group['cities'] as $cityName)
            <option value="{{ $cityName }}" @selected((string) ($selected ?? '') === $cityName)>{{ $cityName }}</option>
        @endforeach
    </optgroup>
@endforeach
