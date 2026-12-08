{{-- Purchase box. Every option comes from real DB variants; unavailable sizes are disabled. --}}
<div x-data="buybox(@js($buy))">
    <div class="flex items-baseline gap-3">
        <span class="text-2xl" data-flash :class="original > price ? 'text-sale' : ''" x-text="window.zaari.money(price)">{{ pkr($product->current_price) }}</span>
        <span x-show="original > price" x-cloak class="text-base text-mute line-through" x-text="window.zaari.money(original)"></span>
        <span x-show="original > price" x-cloak class="bg-sale px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wider text-white" x-text="'Save ' + Math.round((1 - price / original) * 100) + '%'"></span>
    </div>

    @if($buy['colors']->isNotEmpty())
    <div class="mt-6">
        <p class="label">Colour: <span class="normal-case tracking-normal text-ink" x-text="colors.find(c => c.id === color)?.name"></span></p>
        <div class="flex flex-wrap gap-3" role="radiogroup" aria-label="Colour">
            <template x-for="c in colors" :key="c.id">
                <button type="button" role="radio" :aria-checked="color === c.id" :aria-label="c.name" @click="pickColor(c.id)"
                        class="h-11 w-11 rounded-full border border-line ring-offset-2 ring-offset-ivory md:h-9 md:w-9" :class="color === c.id ? 'ring-2 ring-ink' : 'hover:ring-1 hover:ring-mute'" :style="'background:' + c.hex"></button>
            </template>
        </div>
    </div>
    @endif

    <div class="mt-6">
        <div class="mb-1.5 flex items-center justify-between">
            <p class="label !mb-0">Size: <span class="normal-case tracking-normal text-ink" x-text="size || 'Select a size'"></span></p>
            @if($sizeGuide ?? null)<button type="button" @click="$dispatch('size-guide')" class="link-u -my-2 py-2 text-xs hover:text-gold-deep">Size guide</button>@endif
        </div>
        <div class="grid grid-cols-4 gap-2 sm:grid-cols-5" role="radiogroup" aria-label="Size" x-ref="sizes" :class="needSize && !size && 'nudge'">
            <template x-for="s in sizes" :key="s.size">
                <button type="button" role="radio" :aria-checked="size === s.size" :disabled="s.stock < 1" @click="size = s.size; qty = 1; needSize = false"
                        class="relative min-h-11 border py-3 text-sm disabled:cursor-not-allowed disabled:text-mute/60"
                        :class="size === s.size ? 'border-ink bg-ink text-ivory' : (s.stock < 1 ? 'border-line bg-transparent' : 'border-line bg-white hover:border-ink')">
                    <span x-text="s.size"></span>
                    <span x-show="s.stock < 1" class="absolute inset-0 overflow-hidden" aria-hidden="true"><span class="absolute left-0 top-1/2 h-px w-full -rotate-[25deg] bg-mute/50"></span></span>
                </button>
            </template>
        </div>
        <p class="err" x-show="needSize && !size" x-cloak role="alert">Please select a size to continue.</p>
        <p class="mt-2 min-h-5 text-xs" x-show="variant" x-cloak>
            <template x-if="variant && variant.stock > 0 && variant.low"><span class="text-sale">Only <span x-text="variant.stock"></span> left in this size</span></template>
            <template x-if="variant && variant.stock > 0 && !variant.low"><span class="text-ok">In stock</span></template>
            <template x-if="variant && variant.stock < 1"><span class="text-mute">Out of stock</span></template>
        </p>
    </div>

    <div x-show="variant && variant.stock < 1" x-cloak class="mt-3 border border-line bg-white p-4">
        <template x-if="!notified">
            <form @submit.prevent="notifyMe()" class="flex flex-col gap-2 sm:flex-row">
                <input type="email" x-model="notifyEmail" required placeholder="Email me when this size is back" class="field" aria-label="Email for back in stock alert">
                <button class="btn-dark whitespace-nowrap !py-3">Notify me</button>
            </form>
        </template>
        <p x-show="notified" class="text-sm text-ok">We will email you as soon as this size is available.</p>
    </div>

    <div class="mt-6 flex items-stretch gap-3" data-buy-anchor x-show="!variant || variant.stock > 0">
        <div class="flex items-center border border-line bg-white" role="group" aria-label="Quantity">
            <button type="button" class="px-4 py-3" @click="qty = Math.max(1, qty - 1)" aria-label="Decrease">−</button>
            <span class="w-8 text-center text-sm" x-text="qty" data-flash aria-live="polite"></span>
            <button type="button" class="px-4 py-3" @click="qty = Math.min(variant ? Math.min(variant.stock, 10) : 10, qty + 1)" aria-label="Increase">+</button>
        </div>
        <button type="button" class="btn-dark flex-1" :class="done && 'is-done !bg-ok !border-ok'" :disabled="busy" :aria-busy="busy" @click="add(false)">
            <span x-show="busy" x-cloak class="spinner" aria-hidden="true"></span>
            <svg x-show="done && !busy" x-cloak class="check-draw h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            <span x-text="busy ? 'Adding…' : (done ? 'Added to bag' : (variant ? 'Add to bag' : 'Select a size'))" aria-live="polite"></span>
        </button>
    </div>
    <button type="button" class="btn-line mt-3 w-full" x-show="!variant || variant.stock > 0" :disabled="busy" @click="add(true)">Buy now</button>
</div>
