{{-- Measurement unit shown next to a quantity. Prints nothing when the unit is unknown. --}}
@props(['of' => null])
@if (filled($of))<span {{ $attributes->merge(['class' => 'text-xs font-normal text-gray-500']) }}>{{ $of }}</span>@endif
