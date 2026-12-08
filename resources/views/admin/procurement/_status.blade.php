@php
    [$label, $colour] = config('zaari.procurement.pair_statuses')[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'slate'];
    $cls = ['slate' => 'bg-beige text-charcoal', 'amber' => 'bg-amber-100 text-amber-900', 'green' => 'bg-green-100 text-green-900', 'red' => 'bg-red-100 text-red-900', 'blue' => 'bg-blue-100 text-blue-900', 'ink' => 'bg-ink text-ivory'][$colour] ?? 'bg-beige text-charcoal';
@endphp
<span class="inline-block whitespace-nowrap px-2 py-0.5 text-[11px] font-medium {{ $cls }}">{{ $label }}</span>
