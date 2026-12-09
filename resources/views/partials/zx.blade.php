{{-- Tells the analytics script what happened on this page. $zx = list of [event, params]. Never put personal data here. --}}
@push('scripts')<script type="application/json" id="zx-page">{!! json_encode($zx, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>@endpush
