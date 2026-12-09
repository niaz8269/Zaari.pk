{{-- Live Google-style preview. $titleSel / $descSel / $fallbackSel / $slugSel are element ids; $path is the URL path after the domain. --}}
<div class="border border-line bg-[#fafafa] p-4" data-serp data-title="{{ $titleSel }}" data-desc="{{ $descSel }}" data-fallback="{{ $fallbackSel }}" data-path="{{ $path }}" data-slug="{{ $slugSel ?? '' }}">
    <p class="text-[11px] uppercase tracking-wider text-mute">Search result preview (approximate)</p>
    <p class="mt-2 truncate text-xs text-[#202124]" data-serp-url>{{ parse_url(config('app.url'), PHP_URL_HOST) }}</p>
    <p class="mt-0.5 truncate text-lg leading-snug text-[#1a0dab]" data-serp-title></p>
    <p class="mt-0.5 line-clamp-2 text-sm text-[#4d5156]" data-serp-desc></p>
    <p class="mt-2 text-[11px] text-mute" data-serp-count></p>
</div>
<script>
(function () {
    document.querySelectorAll('[data-serp]').forEach(function (box) {
        var el = function (id) { return id ? document.getElementById(id) : null; };
        var t = el(box.dataset.title), d = el(box.dataset.desc), f = el(box.dataset.fallback), s = el(box.dataset.slug);
        var tt = box.querySelector('[data-serp-title]'), dd = box.querySelector('[data-serp-desc]'), uu = box.querySelector('[data-serp-url]'), cc = box.querySelector('[data-serp-count]');
        var host = uu.textContent;
        function paint() {
            var title = (t && t.value.trim()) || (f && f.value.trim()) || 'Untitled';
            var desc = (d && d.value.trim()) || '';
            var slug = (s && s.value.trim()) || '…';
            tt.textContent = title.indexOf('ZAARI') > -1 ? title : title + ' | ZAARI';
            dd.textContent = desc || 'No description set: Google will pick text from the page itself.';
            uu.textContent = host + ' › ' + box.dataset.path.replace(/^\/|\/$/g, '').split('/').concat(slug).filter(Boolean).join(' › ');
            cc.textContent = 'Title ' + title.length + ' characters (about 60 fit) · Description ' + desc.length + ' characters (about 155 fit)';
            cc.style.color = (title.length > 60 || desc.length > 160) ? '#9B2C2C' : '';
        }
        [t, d, f, s].forEach(function (x) { if (x) x.addEventListener('input', paint); });
        paint();
    });
})();
</script>
