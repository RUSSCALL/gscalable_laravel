{{-- Pass $selected (a zone name or null). Common zones first, then every zone PHP knows. --}}
@php $common = config('timesheets.common_timezones'); @endphp
<select class="form-select @error('timezone') is-invalid @enderror" id="timezone" name="timezone" required>
    @unless($selected)
        <option value="">Choose your time zone</option>
    @endunless
    <optgroup label="Common">
        @foreach($common as $zone => $name)
            <option value="{{ $zone }}" @selected($selected === $zone)>{{ $name }}</option>
        @endforeach
    </optgroup>
    <optgroup label="All time zones">
        @foreach(DateTimeZone::listIdentifiers() as $zone)
            @continue(isset($common[$zone]))
            <option value="{{ $zone }}" @selected($selected === $zone)>{{ str_replace('_', ' ', $zone) }}</option>
        @endforeach
    </optgroup>
</select>
@error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
