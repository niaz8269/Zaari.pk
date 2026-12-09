{{-- Applies the per-item SEO fields (noindex, canonical) of a product, category, collection, page or post. --}}
@if(!empty($m?->seo_noindex))@section('noindex', '1')@endif
@if(!empty($m?->canonical_url))@section('canonical', $m->canonical_url)@endif
