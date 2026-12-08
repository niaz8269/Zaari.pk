<div class="mt-5 overflow-x-auto">
    <table class="w-full border border-line bg-white text-center text-sm">
        <thead class="bg-beige text-xs uppercase tracking-wider"><tr>@foreach($guide->columns as $c)<th class="px-3 py-2.5 font-medium">{{ $c }}</th>@endforeach</tr></thead>
        <tbody>@foreach($guide->rows as $row)<tr class="border-t border-line">@foreach($row as $cell)<td class="px-3 py-2.5">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
    </table>
</div>
@if($guide->measure_help)<div class="mt-5"><h3 class="!font-sans text-xs font-semibold uppercase tracking-widest">How to measure</h3><p class="mt-1.5 text-sm leading-6 text-charcoal">{{ $guide->measure_help }}</p></div>@endif
@if($guide->fit_tips)<div class="mt-4"><h3 class="!font-sans text-xs font-semibold uppercase tracking-widest">Fit tips</h3><p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-charcoal">{{ $guide->fit_tips }}</p></div>@endif
