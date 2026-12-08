<div class="mt-4 flex flex-wrap items-center justify-between gap-3 border border-line bg-white p-4">
    <div>
        <p class="text-sm"><span class="text-2xl font-medium tabular-nums">{{ number_format($matchCounts['total']) }}</span> customer(s) match this product.</p>
        <p class="text-xs text-mute">@if($matchCounts['no_sizes'])Add a size with stock to see matches. @else {{ number_format($matchCounts['marketing']) }} agreed to WhatsApp updates. Based on stated interest from the signup form. @endif</p>
    </div>
    @if($matchCounts['total'])<a href="{{ route('admin.leads.matches', $p->id) }}" class="btn-line !px-4 !py-2.5">View matching customers</a>@endif
</div>
