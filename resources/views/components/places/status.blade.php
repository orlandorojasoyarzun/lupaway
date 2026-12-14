@props(['status'])

{{-- A soft colour and a thin edge, and the word stays, so the colour is never the only thing that says it.
     The classes are written whole, because Tailwind reads the templates as text and cannot find the ones that are put together. --}}
@php
    $colours = match ($status) {
        \App\Enums\PlaceStatus::Approved => 'border-status-approved-line bg-status-approved-bg text-status-approved',
        \App\Enums\PlaceStatus::Pending => 'border-status-pending-line bg-status-pending-bg text-status-pending',
        \App\Enums\PlaceStatus::Rejected => 'border-status-rejected-line bg-status-rejected-bg text-status-rejected',
    };
@endphp
<span {{ $attributes->class(['inline-flex items-center rounded-full border px-2.5 py-0.5 text-sm font-medium', $colours]) }}>{{ $status->label() }}</span>
