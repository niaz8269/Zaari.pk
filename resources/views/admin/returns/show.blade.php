@extends('admin.layout')
@section('title', $return->number)
@section('content')
<a href="{{ route('admin.returns.index') }}" class="text-xs underline">← Requests</a>
<h1 class="mt-2 text-4xl">{{ $return->number }} <span class="text-xl capitalize text-mute">{{ $return->type }} · {{ $return->status }}</span></h1>
<p class="text-sm text-mute">Order <a class="underline" href="{{ route('admin.orders.show', $return->order) }}">{{ $return->order->number }}</a> · {{ $return->user?->name }} · {{ $return->created_at->format('d M Y') }}</p>
<div class="mt-6 grid gap-6 xl:grid-cols-[2fr_1fr]">
    <section class="border border-line bg-white p-6 text-sm">
        <p><strong>Reason:</strong> {{ $return->reason }}</p>@if($return->details)<p class="mt-1">{{ $return->details }}</p>@endif
        @if(!empty($return->photos))<div class="mt-3 flex flex-wrap gap-3">@foreach($return->photos as $n => $ph)<a target="_blank" href="{{ route('admin.returns.photo', [$return, $n]) }}"><img src="{{ route('admin.returns.photo', [$return, $n]) }}" alt="Customer photo {{ $n + 1 }}" class="h-24 w-24 border border-line object-cover"></a>@endforeach</div>@endif
        <form method="post" action="{{ route('admin.returns.update', $return) }}" id="rf">@csrf @method('PUT')
        <h2 class="mt-6 text-2xl">Items</h2>
        <table class="mt-2 w-full text-left"><tbody>@foreach($return->items as $it)
            <tr class="border-t border-line"><td class="py-3">{{ $it->orderItem->name }} · {{ $it->orderItem->color }} / {{ $it->orderItem->size }} × {{ $it->quantity }}</td>
            <td>@if($return->type === 'exchange')<select name="exchange[{{ $it->id }}]" class="field !py-1.5 !text-xs"><option value="">Replacement variant…</option>@foreach(\App\Models\ProductVariant::with('optionValues.type')->where('product_id', $it->orderItem->product_id)->where('stock', '>', 0)->get() as $v)<option value="{{ $v->id }}" @selected($it->exchange_variant_id === $v->id)>{{ $v->label }} ({{ $v->stock }} in stock)</option>@endforeach</select>@endif</td></tr>@endforeach</tbody></table>
        </form>
    </section>
    <section class="border border-line bg-white p-6">
        <h2 class="text-2xl">Process</h2>
        <div class="mt-3 space-y-3">
            <div><label class="label" for="status">Status</label><select id="status" name="status" form="rf" class="field">@foreach(['requested', 'approved', 'rejected', 'received', 'completed'] as $s)<option value="{{ $s }}" @selected($return->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-mute">"Completed" restocks returned items (if ticked) and, for exchanges, deducts the replacement size.</p></div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="restock" form="rf" value="0"><input type="checkbox" name="restock" form="rf" value="1" checked> Item is resellable: restock on completion</label>
            @if($return->type === 'return')<div><label class="label" for="refund_amount">Refund amount (Rs.)</label><input id="refund_amount" type="number" name="refund_amount" form="rf" value="{{ $return->refund_amount }}" class="field"><p class="mt-1 text-xs text-mute">Refunds are issued manually (bank/COD cash back); record the amount here.</p></div>@endif
            <div><label class="label" for="admin_note">Message to customer / note</label><textarea id="admin_note" name="admin_note" form="rf" rows="3" class="field">{{ $return->admin_note }}</textarea></div>
            <button form="rf" class="btn-dark w-full">Save</button>
        </div>
    </section>
</div>
@endsection
