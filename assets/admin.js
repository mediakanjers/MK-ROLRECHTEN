(function () {
    'use strict';
    var form = document.querySelector('form[data-dirty-check]');
    var dirty = false;

    function markDirty() {
        dirty = true;
        var flag = document.querySelector('.mk-bar__dirty');
        if (flag) flag.hidden = false;
    }

    // Hoofdmenu uit = submenu's grijs; doorgestreept als uit
    function refresh() {
        document.querySelectorAll('.mkrr-item').forEach(function (item) {
            var sw = item.querySelector('.mkrr-switch');
            if (sw) item.classList.toggle('is-off', !sw.checked);
        });
        document.querySelectorAll('.mkrr-group').forEach(function (group) {
            var top = group.querySelector('.mkrr-item .mkrr-switch');
            group.classList.toggle('is-off', top && !top.checked);
        });
    }

    if (form) {
        form.addEventListener('change', function () { markDirty(); refresh(); });
        form.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
        refresh();
    }

    // Zoeken: items en lege groepen verbergen
    document.querySelectorAll('input[data-filter]').forEach(function (input) {
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            document.querySelectorAll(input.dataset.filter).forEach(function (el) {
                el.hidden = q !== '' && el.dataset.search.indexOf(q) === -1;
            });
            document.querySelectorAll('.mkrr-group, .mkrr-capgroup').forEach(function (group) {
                var rows = group.querySelectorAll('.mkrr-item, .mkrr-cap');
                group.hidden = rows.length > 0 && Array.prototype.every.call(rows, function (r) { return r.hidden; });
            });
        });
        // Enter in het zoekveld mag het formulier niet versturen
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });

    // Alles aan/uit (alleen zichtbare, niet-vergrendelde schakelaars)
    document.querySelectorAll('[data-all]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var on = btn.dataset.all === '1';
            document.querySelectorAll('.mkrr-item:not([hidden]) .mkrr-switch:not(:disabled)').forEach(function (sw) { sw.checked = on; });
            markDirty(); refresh();
        });
    });
    document.querySelectorAll('[data-group-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var boxes = btn.closest('.mkrr-capgroup').querySelectorAll('.mkrr-cap:not([hidden]) input[type=checkbox]');
            var allOn = Array.prototype.every.call(boxes, function (b) { return b.checked; });
            boxes.forEach(function (b) { b.checked = !allOn; });
            markDirty();
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.dataset.confirm)) e.preventDefault();
        });
    });
})();
