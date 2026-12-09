{{-- Drag-and-drop (and ▲▼ button) ordering. Rows: <tr data-id data-group>, inside <tbody data-sortable>. $url = POST endpoint. --}}
<script>
(function () {
    var body = document.querySelector('[data-sortable]');
    if (!body) return;
    var url = @json($url), token = document.querySelector('meta[name=csrf-token]').content;
    var rows = function () { return Array.prototype.slice.call(body.querySelectorAll('tr[data-id]')); };
    var status = document.getElementById('sort-status');
    function say(t, bad) { if (status) { status.textContent = t; status.style.color = bad ? '#9B2C2C' : ''; } }
    function save(row) {
        var g = row.dataset.group || '';
        var ids = rows().filter(function (r) { return (r.dataset.group || '') === g; }).map(function (r) { return r.dataset.id; });
        if (ids.length < 2) return;
        say('Saving order…');
        fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ ids: ids }) })
            .then(function (r) { if (!r.ok) throw new Error(); say('Order saved.'); setTimeout(function () { location.reload(); }, 400); })
            .catch(function () { say('Could not save the order. Reload the page and try again.', true); });
    }
    var dragging = null;
    body.addEventListener('dragstart', function (e) { var r = e.target.closest('tr[data-id]'); if (!r) return; dragging = r; r.style.opacity = '.4'; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', r.dataset.id); });
    body.addEventListener('dragend', function () { if (dragging) dragging.style.opacity = ''; dragging = null; });
    body.addEventListener('dragover', function (e) {
        var over = e.target.closest('tr[data-id]');
        if (!dragging || !over || over === dragging || (over.dataset.group || '') !== (dragging.dataset.group || '')) return;
        e.preventDefault();
        var after = e.clientY > over.getBoundingClientRect().top + over.offsetHeight / 2;
        body.insertBefore(dragging, after ? over.nextSibling : over);
    });
    body.addEventListener('drop', function (e) { e.preventDefault(); if (dragging) save(dragging); });
    body.addEventListener('mousedown', function (e) { var h = e.target.closest('[data-handle]'); var r = e.target.closest('tr[data-id]'); if (r) r.draggable = !!h; });
    body.addEventListener('click', function (e) {
        var b = e.target.closest('[data-move]'); if (!b) return;
        var r = b.closest('tr'), g = r.dataset.group || '';
        var sib = b.dataset.move === 'up' ? r.previousElementSibling : r.nextElementSibling;
        while (sib && (sib.dataset.group || '') !== g) sib = b.dataset.move === 'up' ? sib.previousElementSibling : sib.nextElementSibling;
        if (!sib) return;
        body.insertBefore(r, b.dataset.move === 'up' ? sib : sib.nextSibling);
        save(r);
    });
})();
</script>
