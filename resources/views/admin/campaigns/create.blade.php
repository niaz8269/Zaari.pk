@extends('admin.layout')
@section('title', 'New campaign')
@section('content')
<a href="{{ route('admin.campaigns.index') }}" class="text-xs underline">← Campaigns</a>
<h1 class="mt-2 text-4xl">New campaign</h1>
@include('admin.campaigns._provider', ['sender' => $sender])

<form method="get" class="mt-5 max-w-xl space-y-2">
    <label class="label" for="pp">Product to announce</label>
    <div class="flex gap-2"><select id="pp" name="product" class="field"><option value="">Choose a product…</option>@foreach($products as $p)<option value="{{ $p->id }}" @selected($product?->id === $p->id)>{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select><button class="btn-line !px-4">Check audience</button></div>
</form>

@if($product)
<form method="post" action="{{ route('admin.campaigns.store') }}" class="mt-5 max-w-xl space-y-4 border border-line bg-white p-5">@csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    <p class="text-sm"><span class="text-2xl font-medium tabular-nums">{{ number_format($counts['marketing']) }}</span> customer(s) will receive this. {{ number_format($counts['total'] - $counts['marketing']) }} more match the product but have not agreed to marketing, so they will not be messaged.</p>
    <div><label class="label" for="nm">Campaign name</label><input id="nm" name="name" class="field" value="{{ old('name', 'New arrival: '.$product->name) }}" maxlength="140" required></div>
    <div><p class="label">Message</p><p class="border border-line bg-ivory p-3 text-sm">{{ $preview }}</p>
        <p class="mt-1 text-xs text-mute">Each customer's own name replaces “Ayesha”. @unless($sender->automated())In manual mode you send this text yourself from WhatsApp.@endunless</p></div>
    <button class="btn-dark !px-5 !py-2.5" @disabled($counts['marketing'] === 0)>Save draft</button>
    <p class="text-xs text-mute">Saving a draft sends nothing. You confirm on the next screen.</p>
</form>
@endif
@endsection
