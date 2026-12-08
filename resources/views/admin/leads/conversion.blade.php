@extends('admin.layout')
@section('title', 'Lead conversion')
@section('content')
@php $o = $c['overall']; @endphp
<h1 class="text-4xl">Lead conversion</h1>
<p class="mt-2 text-sm text-mute">Of the people who signed up in the period, how many have since bought. A sale is credited to a lead only when the order is on their linked account or uses the same WhatsApp number as the customer phone, was placed after they signed up, and was not cancelled or returned. Nothing else is attributed.</p>
@include('admin.leads._range', ['from' => $from, 'to' => $to])
<div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
@foreach([['Leads', $o['leads']], ['Created an account', $o['with_account']], ['Contacted', $o['contacted']], ['Bought', $o['converted']], ['Conversion rate', $o['rate'].'%'], ['Revenue (Rs.)', number_format($o['revenue'])], ['Via account / phone', $o['by_account'].' / '.$o['by_phone']], ['Avg days to buy', $o['avg_days'] ?? '—']] as [$l, $n])
<div class="border border-line bg-white p-3"><p class="text-[11px] uppercase tracking-wider text-mute">{{ $l }}</p><p class="mt-1 text-xl font-medium tabular-nums">{{ $n }}</p></div>
@endforeach
</div>
<div class="mt-5 grid gap-5 lg:grid-cols-2">
@foreach([['Conversion by source', 'source'], ['Conversion by campaign', 'campaign'], ['Conversion by preferred brand', 'brand'], ['Conversion by budget', 'budget']] as [$t, $k])
<div class="border border-line bg-white p-5"><h2 class="text-2xl">{{ $t }}</h2>
    <table class="mt-3 w-full text-sm"><thead class="text-left text-[11px] uppercase tracking-wider text-mute"><tr><th class="py-1">Group</th><th class="py-1 text-right">Leads</th><th class="py-1 text-right">Bought</th><th class="py-1 text-right">Rate</th><th class="py-1 text-right">Revenue</th></tr></thead><tbody>
    @forelse($c[$k] as $r)<tr class="border-t border-line"><td class="py-1.5">{{ $r['label'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['leads'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['converted'] }}</td><td class="py-1.5 text-right tabular-nums">{{ $r['rate'] }}%</td><td class="py-1.5 text-right tabular-nums">{{ number_format($r['revenue']) }}</td></tr>
    @empty<tr><td colspan="5" class="py-3 text-mute">No leads in this period.</td></tr>@endforelse
    </tbody></table>
    @if($k === 'brand')<p class="mt-2 text-xs text-mute">A lead who likes several brands is counted under each, so these rows add up to more than the total.</p>@endif
</div>
@endforeach
</div>
@endsection
