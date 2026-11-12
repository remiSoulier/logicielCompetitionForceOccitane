@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-force-black ']) }}>
        {{ $status }}
    </div>
@endif
