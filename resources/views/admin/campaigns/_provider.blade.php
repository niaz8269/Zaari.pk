@if($sender->automated())
<p class="mt-4 border border-ok/30 bg-green-50 p-3 text-sm text-ok">WhatsApp API connected. Messages use the approved template “{{ config('whatsapp.template.name') }}”. Delivery is shown only when WhatsApp reports it.</p>
@else
<p class="mt-4 border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"><strong>Manual mode.</strong> {{ $sender->problem() }} ZAARI will not send anything by itself; you open each customer's chat and mark it sent. These are recorded as “sent by hand”, never as delivered.</p>
@endif
