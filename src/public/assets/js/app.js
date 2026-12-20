// Auto-dismiss flash messages.
document.querySelectorAll('.flash').forEach(function (el) {
    setTimeout(function (el) {
        el.remove();
    }, 5000, el);
});

// Multi-account filter dropdown (Dashboard, Calendar, Trades).
// The "All accounts" checkbox is the sentinel value 0 understood by
// account_selection(): it means "no restriction" and clears the remembered
// list. Individual checkboxes remember the subset across the three pages.
(function () {
    function initAcctDd(dd) {
        var btn = dd.querySelector('.acct-dd-btn');
        var panel = dd.querySelector('.acct-dd-panel');
        var search = dd.querySelector('.acct-dd-search');
        var list = dd.querySelector('.acct-dd-list');
        var foot = dd.querySelector('.acct-dd-foot');
        var labelEl = dd.querySelector('.acct-dd-label');
        var badgeEl = dd.querySelector('.acct-dd-badge');
        var all = dd.querySelector('.acct-all');
        var ones = Array.prototype.slice.call(dd.querySelectorAll('.acct-one'));
        if (!btn || !panel || !all) { return; }

        function checkedOnes() {
            return ones.filter(function (c) { return c.checked; });
        }

        function refresh() {
            var sel = checkedOnes();
            var isAll = all.checked || sel.length === 0 || sel.length === ones.length;
            if (isAll) {
                labelEl.textContent = 'All accounts';
                badgeEl.textContent = String(ones.length);
                badgeEl.classList.remove('sel');
                foot.textContent = 'All ' + ones.length + ' accounts included in totals';
            } else {
                labelEl.textContent = sel.length + ' of ' + ones.length + ' accounts';
                badgeEl.textContent = String(sel.length);
                badgeEl.classList.add('sel');
                foot.textContent = 'Totals include only the selected accounts';
            }
        }

        // Mutual exclusivity: the "All accounts" option and individual ids
        // never mix, and a submission never leaves with zero boxes checked.
        all.addEventListener('change', function () {
            if (all.checked) {
                ones.forEach(function (c) { c.checked = false; });
            }
            refresh();
        });
        ones.forEach(function (c) {
            c.addEventListener('change', function () {
                var sel = checkedOnes();
                if (sel.length === ones.length) {
                    // Every individual checked = all — normalize to the sentinel
                    // so a later-created account is never silently excluded.
                    all.checked = true;
                    ones.forEach(function (x) { x.checked = false; });
                } else {
                    all.checked = sel.length === 0; // unchecking the last one = all
                }
                refresh();
            });
        });

        function open() {
            panel.hidden = false;
            dd.classList.add('open');
            btn.setAttribute('aria-expanded', 'true');
            if (search) { search.value = ''; filter(''); search.focus(); }
        }
        function close() {
            panel.hidden = true;
            dd.classList.remove('open');
            btn.setAttribute('aria-expanded', 'false');
        }
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            panel.hidden ? open() : close();
        });
        document.addEventListener('click', function (e) {
            if (!panel.hidden && !dd.contains(e.target)) { close(); }
        });
        dd.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !panel.hidden) { close(); btn.focus(); }
        });

        // Search narrows the visible rows (and hides empty provider groups).
        function filter(q) {
            q = q.trim().toLowerCase();
            ones.forEach(function (c) {
                var row = c.closest('.acct-check');
                if (row) { row.hidden = q !== '' && !((row.getAttribute('data-search') || '').includes(q)); }
            });
            list.querySelectorAll('.acct-group').forEach(function (g) {
                var rows = [];
                var n = g.nextElementSibling;
                while (n && n.classList.contains('acct-check')) {
                    if (!n.hidden && !n.classList.contains('acct-check-all')) { rows.push(n); }
                    n = n.nextElementSibling;
                }
                g.hidden = q !== '' && rows.length === 0;
            });
        }
        if (search) {
            search.addEventListener('input', function () { filter(search.value); });
            search.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); } // don't submit the filter form
            });
        }

        // Belt & braces: a form submit must never carry an empty selection.
        var form = dd.closest('form');
        if (form) {
            form.addEventListener('submit', function () {
                if (!all.checked && checkedOnes().length === 0) { all.checked = true; }
            });
        }

        refresh();
    }

    document.querySelectorAll('.acct-dd').forEach(initAcctDd);
})();
