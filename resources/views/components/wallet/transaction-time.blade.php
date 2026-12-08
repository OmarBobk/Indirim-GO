@props(['value' => null, 'fallback' => '—'])

@if (filled($value))
    @php
        $date = \Illuminate\Support\Carbon::parse($value)
            ->timezone(config('app.timezone'))
            ->locale(app()->getLocale());
    @endphp
    <time datetime="{{ $value }}" {{ $attributes }}>{{ $date->isoFormat('ll') }} · <bdi>{{ $date->format('H:i') }}</bdi></time>
@else
    <span {{ $attributes }}>{{ $fallback }}</span>
@endif
