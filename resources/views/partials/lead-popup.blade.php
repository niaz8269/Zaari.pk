@php
    $cfg = config('leads');
    $lp = [
        'delay' => $cfg['popup']['delay_ms'], 'dismissDays' => $cfg['popup']['dismiss_days'],
        'ft' => \Illuminate\Support\Facades\Crypt::encryptString((string) time()),
    ];
@endphp
<div x-data="leadPopup(@js($lp))" x-cloak @keydown.escape.window="close()" @lead-open.window="openNow()" x-show="open" class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="lead-title">
    <div class="absolute inset-0 bg-ink/60 backdrop-blur-[2px]" x-show="open" x-transition.opacity.duration.400ms @click="close()"></div>

    <div x-ref="panel" x-show="open"
         x-transition:enter="transition ease-out duration-500" x-transition:enter-start="translate-y-4 scale-[.96] opacity-0" x-transition:enter-end="translate-y-0 scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-250" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-6 opacity-0"
         class="lp-card relative max-h-[calc(100dvh-1.5rem)] w-full max-w-[400px] overflow-y-auto overscroll-contain rounded-sm bg-ivory shadow-2xl [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:max-h-[calc(100dvh-3rem)] sm:max-w-[560px]" style="border-top:3px solid var(--color-gold)">
        <button type="button" @click="close()" aria-label="Close" class="absolute right-2 top-2 z-10 flex h-8 w-8 items-center justify-center text-mute hover:text-ink">
            <svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>

        <div class="px-4 pb-3 pt-4 sm:px-7 sm:pb-5 sm:pt-6">
            {{-- Thank-you --}}
            <div x-show="done" class="py-8 text-center">
                <svg viewBox="0 0 52 52" class="lp-tick mx-auto h-14 w-14" fill="none" aria-hidden="true"><circle cx="26" cy="26" r="24" stroke="#A98235" stroke-width="2"/><path d="M15 27l8 8 14-16" stroke="#A98235" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <p class="eyebrow mt-3">Welcome</p>
                <h2 class="mt-2 text-3xl">You're on the list.</h2>
                <p class="mx-auto mt-2 max-w-sm text-sm leading-6 text-mute">Thank you. We'll message you on WhatsApp when pairs in your size arrive.</p>
                <button type="button" @click="close()" class="btn-dark mt-5">Keep browsing</button>
            </div>

            <form x-show="!done" @submit.prevent="submit()" novalidate autocomplete="on">
                <p class="eyebrow flex items-center gap-2 !text-[10px]"><img src="{{ asset('brand/zaari-symbol-gold.svg') }}" alt="" class="h-4 w-auto" width="16" height="16">ZAARI Community</p>
                <h2 id="lead-title" class="mt-1 pr-6 text-[21px] leading-[1.15] sm:text-[27px]">Your Next Favourite Pair Starts Here.</h2>

                {{-- Honeypot: invisible to people --}}
                <div class="absolute -left-[9999px]" aria-hidden="true"><label>Website <input type="text" name="website" x-model="f.website" tabindex="-1" autocomplete="off"></label></div>

                <div class="mt-2.5 grid grid-cols-2 gap-x-2.5 gap-y-2 sm:mt-3 sm:grid-cols-6 sm:gap-y-2.5">
                    <div class="col-span-2 sm:col-span-3">
                        <label class="lp-label" for="lp-name">Full name</label>
                        <input id="lp-name" x-ref="first" x-model="f.name" type="text" :class="errors.name && '!border-sale'" class="field !py-2" autocomplete="name" maxlength="120" required>
                        <template x-if="errors.name"><p class="err" x-text="errors.name[0]"></p></template>
                    </div>
                    <div class="col-span-2 sm:col-span-3">
                        <label class="lp-label" for="lp-phone">WhatsApp number</label>
                        <div class="flex gap-1.5">
                            <select x-model="f.country" class="field !w-[92px] shrink-0 !px-1.5 !py-2" aria-label="Country code">
                                @foreach($cfg['countries'] as $iso => $c)<option value="{{ $iso }}">{{ $iso }} +{{ $c['dial'] }}</option>@endforeach
                            </select>
                            <input id="lp-phone" x-model="f.phone" type="tel" inputmode="tel" :class="errors.phone && '!border-sale'" class="field !py-2" autocomplete="tel-national" placeholder="300 1234567" maxlength="30" required>
                        </div>
                        <template x-if="errors.phone"><p class="err" x-text="errors.phone[0]"></p></template>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="lp-label" for="lp-gender">Shopping for</label>
                        <select id="lp-gender" x-model="f.gender" class="field !py-2">
                            <option value="">Choose</option>
                            @foreach($cfg['genders'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="lp-label" for="lp-size">Shoe size (UK)</label>
                        <select id="lp-size" x-model="f.size_uk" :class="errors.size_uk && '!border-sale'" class="field !py-2" required>
                            <option value="">Choose size</option>
                            @foreach($cfg['uk_sizes'] as $s)<option value="{{ $s }}">UK {{ $s }} (EU {{ $cfg['uk_to_eu'][$s] }})</option>@endforeach
                            <option value="other">Other / Not sure</option>
                        </select>
                        <template x-if="errors.size_uk"><p class="err" x-text="errors.size_uk[0]"></p></template>
                    </div>

                    <div class="col-span-2 sm:col-span-2">
                        <label class="lp-label" for="lp-budget">Shopping budget</label>
                        <select id="lp-budget" x-model="f.budget_band" class="field !py-2">
                            <option value="">Choose a range</option>
                            @foreach($cfg['budgets'] as $k => $b)<option value="{{ $k }}">{{ $b['label'] }}</option>@endforeach
                        </select>
                    </div>
                    @foreach([['categories', 'Looking for', 'Categories', $cfg['categories'], 'left-0'], ['brands', 'Favourite brands', 'Brands', $cfg['brands'], 'right-0']] as [$list, $title, $placeholder, $opts, $side])
                    <div class="relative sm:col-span-3" x-data="{ o: false }" @click.outside="o = false" @keydown.escape.stop="o = false">
                        <span class="lp-label">{{ $title }}</span>
                        <button type="button" @click="o = !o" :aria-expanded="o" class="field flex items-center justify-between !py-2 text-left">
                            <span class="truncate" :class="f.{{ $list }}.length ? 'text-ink' : 'text-mute'" x-text="f.{{ $list }}.length ? f.{{ $list }}.length + ' selected' : '{{ $placeholder }}'"></span>
                            <svg viewBox="0 0 20 20" class="ml-1 h-4 w-4 shrink-0 fill-none stroke-current transition-transform" :class="o && 'rotate-180'" stroke-width="1.6"><path d="M5 8l5 5 5-5"/></svg>
                        </button>
                        <div x-show="o" x-cloak x-transition.opacity.duration.150ms class="absolute {{ $side }} z-20 mt-1 grid w-[17.5rem] max-w-[82vw] grid-cols-2 gap-x-1 border border-line bg-white p-1.5 shadow-lg">
                            @foreach($opts as $k => $l)
                                <label class="flex cursor-pointer items-center gap-1.5 px-1 py-1 text-[12.5px] hover:bg-ivory"><input type="checkbox" :checked="has('{{ $list }}','{{ $k }}')" @change="toggle('{{ $list }}','{{ $k }}')" class="h-4 w-4 shrink-0 accent-[#7A5A18]"><span class="leading-tight">{{ $l }}</span></label>
                            @endforeach
                        </div>
                    </div>
                    @endforeach
                </div>

                <div class="mt-2.5 space-y-1 border-t border-line pt-2 sm:mt-3 sm:space-y-1.5 sm:pt-2.5 text-[12px] leading-[1.35] text-charcoal">
                    <label class="flex items-start gap-2"><input type="checkbox" x-model="f.contact_consent" class="mt-0.5 h-3.5 w-3.5 shrink-0 accent-[#7A5A18]"><span>{{ $cfg['consent_contact_text'] }} <a class="underline" href="{{ route('page.show', 'privacy-policy') }}" target="_blank" rel="noopener">Privacy policy</a></span></label>
                    <template x-if="errors.contact_consent"><p class="err" x-text="errors.contact_consent[0]"></p></template>
                    <label class="flex items-start gap-2"><input type="checkbox" x-model="f.marketing_consent" class="mt-0.5 h-3.5 w-3.5 shrink-0 accent-[#7A5A18]"><span>{{ $cfg['consent_marketing_text'] }}</span></label>
                </div>

                <p x-show="message" x-text="message" class="err" role="alert"></p>
                <button type="submit" :disabled="busy" class="group mt-3 flex w-full items-center justify-center gap-2.5 bg-ink px-4 py-3.5 text-[12px] font-medium uppercase tracking-[.14em] text-ivory shadow-sm transition-all duration-300 hover:bg-gold-deep hover:shadow-md focus-visible:outline-gold-deep disabled:cursor-wait disabled:opacity-70 sm:text-[12.5px]" style="border-bottom:2px solid var(--color-gold)">
                    <span x-show="!busy" class="whitespace-nowrap">Join ZAARI &amp; Get First Access</span>
                    <svg x-show="!busy" viewBox="0 0 20 20" class="h-4 w-4 shrink-0 fill-none stroke-current transition-transform duration-300 group-hover:translate-x-0.5" stroke-width="1.6"><path d="M4 10h12m-4-4 4 4-4 4"/></svg>
                    <span x-show="busy" class="flex items-center gap-2"><svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2.5"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg>Joining…</span>
                </button>
            </form>
        </div>
    </div>
</div>
