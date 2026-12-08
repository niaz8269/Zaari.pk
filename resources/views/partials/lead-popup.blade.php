@php
    $cfg = config('leads');
    $lp = [
        'delay' => $cfg['popup']['delay_ms'], 'dismissDays' => $cfg['popup']['dismiss_days'],
        'ft' => \Illuminate\Support\Facades\Crypt::encryptString((string) time()),
    ];
@endphp
<div x-data="leadPopup(@js($lp))" x-cloak @keydown.escape.window="close()" x-show="open" class="fixed inset-0 z-[70] flex items-center justify-center p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="lead-title">
    <div class="absolute inset-0 bg-ink/60 backdrop-blur-[2px]" x-show="open" x-transition.opacity.duration.400ms @click="close()"></div>

    <div x-ref="panel" x-show="open"
         x-transition:enter="transition ease-out duration-500" x-transition:enter-start="translate-y-4 scale-[.96] opacity-0" x-transition:enter-end="translate-y-0 scale-100 opacity-100"
         x-transition:leave="transition ease-in duration-250" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-6 opacity-0"
         class="relative max-h-[min(86dvh,640px)] w-full max-w-[400px] overflow-y-auto overscroll-contain rounded-sm bg-ivory shadow-2xl sm:max-h-[90dvh] sm:max-w-[520px]" style="border-top:3px solid var(--color-gold)">
        <button type="button" @click="close()" aria-label="Close" class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center text-mute hover:text-ink">
            <svg viewBox="0 0 24 24" class="h-5 w-5 fill-none stroke-current" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>

        <div class="px-5 pb-5 pt-8 sm:px-9 sm:pb-7 sm:pt-9">
            {{-- Thank-you --}}
            <div x-show="done" class="py-10 text-center">
                <p class="eyebrow">Welcome</p>
                <h2 class="mt-3 text-3xl">You're on the list.</h2>
                <p class="mx-auto mt-3 max-w-sm text-sm leading-6 text-mute">Thank you. We'll message you on WhatsApp when pairs in your size arrive.</p>
                <button type="button" @click="close()" class="btn-dark mt-7">Keep browsing</button>
            </div>

            <form x-show="!done" @submit.prevent="step === 1 ? next() : submit()" novalidate autocomplete="on">
                <p class="eyebrow">ZAARI Community</p>
                <h2 id="lead-title" class="mt-2 text-[22px] leading-[1.12] sm:text-[34px]">Your Next Favourite Pair Starts Here.</h2>
                <p class="mt-2 text-[13px] leading-5 text-mute sm:mt-3 sm:text-sm sm:leading-6" :class="step === 2 && 'hidden sm:block'">Join the ZAARI community and get first access to exclusive thrifted footwear, fresh arrivals and special deals.</p>

                <div class="mt-3 flex sm:mt-5 items-center gap-2 text-[11px] uppercase tracking-[.18em] text-mute" aria-hidden="true">
                    <span class="whitespace-nowrap text-ink" x-text="step === 1 ? 'Step 1 of 2 · About you' : 'Step 2 of 2 · Your taste'"></span><span class="h-px flex-1 bg-line"></span>
                </div>

                {{-- Honeypot: invisible to people --}}
                <div class="absolute -left-[9999px]" aria-hidden="true"><label>Website <input type="text" name="website" x-model="f.website" tabindex="-1" autocomplete="off"></label></div>

                {{-- STEP 1 --}}
                <div x-show="step === 1" class="mt-3 space-y-3 sm:mt-5 sm:space-y-4">
                    <div>
                        <label class="label" for="lp-name">Full name</label>
                        <input id="lp-name" x-ref="first" x-model="f.name" type="text" class="field" autocomplete="name" maxlength="120" required>
                        <template x-if="errors.name"><p class="err" x-text="errors.name[0]"></p></template>
                    </div>
                    <div>
                        <label class="label" for="lp-phone">WhatsApp number</label>
                        <div class="flex gap-2">
                            <select x-model="f.country" class="field !w-[104px] shrink-0 !px-2" aria-label="Country code">
                                @foreach($cfg['countries'] as $iso => $c)<option value="{{ $iso }}">{{ $iso }} +{{ $c['dial'] }}</option>@endforeach
                            </select>
                            <input id="lp-phone" x-model="f.phone" type="tel" inputmode="tel" class="field" autocomplete="tel-national" placeholder="300 1234567" maxlength="30" required>
                        </div>
                        <template x-if="errors.phone"><p class="err" x-text="errors.phone[0]"></p></template>
                    </div>
                    <div>
                        <span class="label">Shopping for</span>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach($cfg['genders'] as $k => $l)
                                <button type="button" @click="f.gender = '{{ $k }}'" :aria-pressed="f.gender === '{{ $k }}'" :class="f.gender === '{{ $k }}' ? 'border-ink bg-ink text-ivory' : 'border-line bg-white hover:border-ink'" class="border px-3 py-2.5 text-sm transition-colors">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <label class="label" for="lp-size">Preferred shoe size (UK)</label>
                        <select id="lp-size" x-model="f.size_uk" class="field" required>
                            <option value="">Choose your size</option>
                            @foreach($cfg['uk_sizes'] as $s)<option value="{{ $s }}">UK {{ $s }} (EU {{ $cfg['uk_to_eu'][$s] }})</option>@endforeach
                            <option value="other">Other / Not sure</option>
                        </select>
                        <template x-if="errors.size_uk"><p class="err" x-text="errors.size_uk[0]"></p></template>
                    </div>
                    <button type="submit" class="btn-dark w-full">Continue</button>
                </div>

                {{-- STEP 2 --}}
                <div x-show="step === 2" class="mt-3 space-y-4 sm:mt-5 sm:space-y-5">
                    <div>
                        <span class="label">What are you looking for? <span class="normal-case tracking-normal">(pick any)</span></span>
                        <div class="flex flex-wrap gap-2">
                            @foreach($cfg['categories'] as $k => $l)
                                <button type="button" @click="toggle('categories','{{ $k }}')" :aria-pressed="has('categories','{{ $k }}')" :class="has('categories','{{ $k }}') ? 'border-ink bg-ink text-ivory' : 'border-line bg-white hover:border-ink'" class="border px-3 py-1.5 text-[13px] transition-colors">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <span class="label">Favourite brands</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach($cfg['brands'] as $k => $l)
                                <button type="button" @click="toggle('brands','{{ $k }}')" :aria-pressed="has('brands','{{ $k }}')" :class="has('brands','{{ $k }}') ? 'border-ink bg-ink text-ivory' : 'border-line bg-white hover:border-ink'" class="border px-3 py-1.5 text-[13px] transition-colors">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <label class="label" for="lp-budget">Shopping budget</label>
                        <select id="lp-budget" x-model="f.budget_band" class="field">
                            <option value="">Choose a range</option>
                            @foreach($cfg['budgets'] as $k => $b)<option value="{{ $k }}">{{ $b['label'] }}</option>@endforeach
                        </select>
                    </div>

                    <div class="space-y-2.5 border-t border-line pt-4 text-[13px] leading-5 text-charcoal">
                        <label class="flex items-start gap-2.5"><input type="checkbox" x-model="f.contact_consent" class="mt-0.5 h-4 w-4 accent-[#7A5A18]"><span>{{ $cfg['consent_contact_text'] }}</span></label>
                        <template x-if="errors.contact_consent"><p class="err" x-text="errors.contact_consent[0]"></p></template>
                        <label class="flex items-start gap-2.5"><input type="checkbox" x-model="f.marketing_consent" class="mt-0.5 h-4 w-4 accent-[#7A5A18]"><span>{{ $cfg['consent_marketing_text'] }}</span></label>
                    </div>

                    <p x-show="message" x-text="message" class="err" role="alert"></p>
                    <div class="flex gap-3">
                        <button type="button" @click="step = 1" class="btn-line !px-5" aria-label="Back">Back</button>
                        <button type="submit" :disabled="busy" class="btn-gold flex-1"><span x-show="!busy">Join ZAARI &amp; Get First Access</span><span x-show="busy">Joining…</span></button>
                    </div>
                    <p class="text-[11px] leading-4 text-mute">We use your details only to reply to you and, if you agree, to send WhatsApp updates about matching pairs. We never sell your data. See our <a class="underline" href="{{ route('page.show', 'privacy-policy') }}" target="_blank" rel="noopener">privacy policy</a>.</p>
                </div>
            </form>
        </div>
    </div>
</div>
