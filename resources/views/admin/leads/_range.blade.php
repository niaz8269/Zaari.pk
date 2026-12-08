<form method="get" class="mt-4 flex flex-wrap items-end gap-2 border border-line bg-white p-3">
    <div><label class="label">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="field !py-2"></div>
    <div><label class="label">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="field !py-2"></div>
    <button class="btn-dark !px-5 !py-2.5">Apply</button>
    @foreach([['Last 30 days', 29], ['Last 90 days', 89], ['This year', null]] as [$l, $d])<a class="btn-line !px-3 !py-2.5 text-[11px]" href="?from={{ $d === null ? now()->startOfYear()->toDateString() : now()->subDays($d)->toDateString() }}&to={{ now()->toDateString() }}">{{ $l }}</a>@endforeach
</form>
