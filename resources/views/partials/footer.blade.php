<footer class="mt-24 bg-ink text-ivory">
    <div class="container-z grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1fr_1.4fr]">
        <div>
            <img src="{{ asset('brand/zaari-wordmark-white.svg') }}" alt="ZAARI" width="124" height="30" class="h-7 w-auto">
            <p class="mt-4 max-w-xs text-sm leading-6 text-ivory/70">{{ setting('store_tagline') }} Premium footwear, designed in Pakistan and delivered nationwide.</p>
            <div class="mt-5 flex gap-4 text-ivory/70">
                @foreach(['instagram_url' => 'Instagram', 'facebook_url' => 'Facebook', 'tiktok_url' => 'TikTok'] as $k => $label)
                    @if(setting($k))<a href="{{ setting($k) }}" target="_blank" rel="noopener" class="text-xs uppercase tracking-widest hover:text-gold">{{ $label }}</a>@endif
                @endforeach
            </div>
        </div>
        @foreach(['footer_shop' => 'Shop', 'footer_help' => 'Help', 'footer_company' => 'Company'] as $loc => $title)
        <div>
            <p role="heading" aria-level="2" class="eyebrow mb-4 !text-gold">{{ $title }}</p>
            <ul class="space-y-2.5 text-sm text-ivory/80">
                @foreach($footerMenus[$loc] ?? [] as $m)<li><a href="{{ url($m->url) }}" class="hover:text-ivory">{{ $m->label }}</a></li>@endforeach
            </ul>
        </div>
        @endforeach
        <div>
            <p role="heading" aria-level="2" class="eyebrow mb-4 !text-gold">Newsletter</p>
            <p class="text-sm leading-6 text-ivory/70">New arrivals and private offers, no spam.</p>
            <form x-data="newsletterForm('footer')" @submit.prevent="submit($el)" class="mt-4">
                <div class="flex"><input type="email" x-model="email" required placeholder="Your email" aria-label="Email address" class="w-full border border-ivory/30 bg-transparent px-3 py-2.5 text-sm text-ivory placeholder:text-ivory/40 focus:border-gold focus:outline-none">
                    <button class="bg-gold-deep px-4 text-xs font-medium uppercase tracking-widest text-white hover:bg-gold" :disabled="busy">Join</button></div>
                <p class="mt-2 text-[11px] text-ivory/50">By joining you agree to receive marketing emails. Unsubscribe any time.</p>
                <p x-show="msg" x-cloak x-text="msg" class="mt-2 text-xs" :class="ok ? 'text-gold' : 'text-red-300'" role="status"></p>
            </form>
        </div>
    </div>
    <div class="border-t border-ivory/10">
        <div class="container-z flex flex-col items-center justify-between gap-2 py-5 text-xs text-ivory/50 sm:flex-row">
            <p>© {{ date('Y') }} ZAARI. All rights reserved. Prices in PKR.</p>
            <p>Cash on Delivery available nationwide.</p>
        </div>
    </div>
</footer>
