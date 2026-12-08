@extends('admin.layout')
@section('title', $campaign->name)
@section('content')
@php $label = ['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent (accepted by WhatsApp)', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed', 'skipped' => 'Skipped', 'manual_pending' => 'Waiting to be sent by hand', 'manual_sent' => 'Sent by hand']; @endphp
<a href="{{ route('admin.campaigns.index') }}" class="text-xs underline">← Campaigns</a>
<h1 class="mt-2 text-4xl">{{ $campaign->name }}</h1>
<p class="mt-1 text-sm text-mute">{{ ucfirst($campaign->status) }} · {{ $campaign->mode === 'api' ? 'automatic' : 'sent by hand' }} · product: {{ $campaign->product?->name ?? '—' }}</p>
@include('admin.campaigns._provider', ['sender' => $sender])

@if($campaign->status === 'draft')
<form method="post" action="{{ route('admin.campaigns.launch', $campaign) }}" class="mt-5 max-w-xl space-y-3 border border-line bg-white p-5">@csrf
    <p class="text-sm">{{ number_format($campaign->audience_reached) }} customer(s) agreed to marketing and match. The list is checked again when you start, and each person's consent is checked again just before their message.</p>
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1"><span>I confirm these customers agreed to receive new-arrival messages from ZAARI.</span></label>
    <button class="btn-gold !px-5 !py-2.5">{{ $sender->automated() ? 'Start sending' : 'Prepare messages' }}</button>
</form>
@else
<div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
    @foreach([['Messages', $stats['total']], ['Waiting', $stats['queued'] + $stats['manual_pending']], ['Sent', $stats['sent']], ['Delivered', $stats['delivered']], ['Read', $stats['read']], ['Failed', $stats['failed']], ['Skipped', $stats['skipped']]] as [$l, $n])
    <div class="border border-line bg-white p-3"><p class="text-[11px] uppercase tracking-wider text-mute">{{ $l }}</p><p class="mt-1 text-2xl font-medium tabular-nums">{{ $n }}</p></div>
    @endforeach
</div>
@if($campaign->mode === 'manual')<p class="mt-2 text-xs text-mute">By-hand sends are counted as sent. Delivery and reads are only known for automatic messages.</p>@endif
@unless(in_array($campaign->status, ['completed', 'cancelled']))
<form method="post" action="{{ route('admin.campaigns.cancel', $campaign) }}" class="mt-3" onsubmit="return confirm('Cancel this campaign? Messages not yet sent will not be sent.')">@csrf<button class="btn-line !px-4 !py-2">Cancel campaign</button></form>
@endunless

<div class="mt-5 overflow-x-auto border border-line bg-white">
<table class="w-full min-w-[820px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Customer</th><th class="p-3">Status</th><th class="p-3">Sent</th><th class="p-3">Detail</th><th class="p-3"></th></tr></thead><tbody>
@foreach($messages as $m)
<tr class="border-t border-line align-top">
    <td class="p-3"><a class="underline" href="{{ route('admin.leads.show', $m->lead_id) }}">{{ $m->lead?->lead_code }} · {{ $m->lead?->name }}</a></td>
    <td class="p-3">{{ $label[$m->status] ?? $m->status }}</td>
    <td class="p-3 whitespace-nowrap">{{ $m->sent_at?->format('d M H:i') ?? '—' }}</td>
    <td class="p-3 text-xs text-mute">{{ $m->skip_reason ?? $m->error }}</td>
    <td class="p-3 whitespace-nowrap text-right">
        @if($m->status === 'manual_pending')
            <a class="underline" target="_blank" rel="noopener" href="{{ $m->lead->whatsapp_url }}?text={{ rawurlencode($m->body) }}">Open WhatsApp</a>
            <form method="post" action="{{ route('admin.campaigns.sent', [$campaign, $m]) }}" class="inline">@csrf<button class="ml-2 underline">Mark sent</button></form>
            <form method="post" action="{{ route('admin.campaigns.skip', [$campaign, $m]) }}" class="inline">@csrf<button class="ml-2 text-mute underline">Skip</button></form>
        @endif
    </td></tr>
@endforeach
</tbody></table></div>
<div class="mt-4">{{ $messages->links() }}</div>
@endif
@endsection
