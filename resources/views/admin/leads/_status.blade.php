@php
    $colour = config("leads.statuses.$status.colour", 'grey');
    $cls = ['blue' => 'bg-blue-100 text-blue-900', 'amber' => 'bg-amber-100 text-amber-900', 'green' => 'bg-green-100 text-green-900', 'grey' => 'bg-beige text-charcoal'][$colour] ?? 'bg-beige text-charcoal';
@endphp
<span class="inline-block whitespace-nowrap px-2 py-0.5 text-[11px] font-medium {{ $cls }}">{{ config("leads.statuses.$status.label", ucfirst($status)) }}</span>
