@extends('admin.layout')
@section('title', 'Reports')
@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div><h1 class="text-4xl">Reports</h1><p class="mt-1 text-sm text-mute">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}. Cancelled and returned orders are not counted as revenue.</p></div>
    <form method="get" class="flex flex-wrap items-end gap-2">
        <div><label class="label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="field !py-2"></div>
        <div><label class="label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="field !py-2"></div>
        <button class="btn-dark !px-5 !py-2.5">Update</button>
    </form>
</div>

<dl class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-6">
    @foreach([['Revenue', pkr($totals['revenue'])], ['Orders', $totals['orders']], ['Units sold', $totals['units']], ['Average order', pkr($totals['aov'])], ['Discounts given', pkr($totals['discounts'])], ['Signed-in buyers', $totals['repeat']]] as [$l, $v])
    <div class="border border-line bg-white p-4"><dt class="text-xs uppercase tracking-wider text-mute">{{ $l }}</dt><dd class="mt-1 text-2xl font-display">{{ $v }}</dd></div>
    @endforeach
</dl>

<div class="mt-8 grid gap-6 lg:grid-cols-2">
@foreach($datasets as $key => $set)
    <section class="border border-line bg-white p-5 {{ $key === 'day' ? 'lg:col-span-2' : '' }}">
        <div class="flex items-center justify-between gap-3"><h2 class="text-2xl">{{ $set['title'] }}</h2>
            @if($set['rows'])<a href="{{ route('admin.reports.export', ['key' => $key, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="text-xs underline">Download CSV</a>@endif</div>
        @if(! $set['rows'])<p class="mt-3 text-sm text-mute">No data in this period.</p>
        @else
        <div class="mt-3 max-h-80 overflow-auto"><table class="w-full text-sm"><thead class="sticky top-0 bg-white text-left text-xs uppercase tracking-wider text-mute"><tr>@foreach($set['headers'] as $i => $h)<th class="py-2 pr-3 font-medium {{ $i > 0 && is_numeric($set['rows'][0][$i] ?? null) ? 'text-right' : '' }}">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>@foreach($set['rows'] as $row)<tr class="border-t border-line">@foreach($row as $i => $c)<td class="py-2 pr-3 {{ is_numeric($c) && $i > 0 ? 'text-right tabular-nums' : '' }}">{{ is_numeric($c) && $i > 0 ? number_format($c) : $c }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        @endif
    </section>
@endforeach
</div>
@endsection
