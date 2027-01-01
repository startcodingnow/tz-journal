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

// Projections: dynamic contract steps, planned accounts and auto recalculation.
(function () {
    var form = document.getElementById('projectionForm');
    if (!form) { return; }
    var results = document.getElementById('projectionResults');
    var statusEl = document.getElementById('projectionStatus');
    var counterInput = form.querySelector('input[name="planned_counter"]');
    var stepTpl = document.getElementById('projStepTemplate');
    var plannedTpl = document.getElementById('projPlannedTemplate');
    var plannedList = document.getElementById('plannedAccountsList');
    var stepSeq = 0;
    var timer = null;
    var controller = null;

    function nextStepKey() {
        stepSeq++;
        return 's' + stepSeq + '_' + Date.now();
    }

    function defaultInstrument() {
        return form.getAttribute('data-default-instrument') || '';
    }

    function createStep(prefix, from, contracts, instrumentId) {
        if (!stepTpl) { return document.createElement('div'); }
        var wrap = document.createElement('div');
        wrap.appendChild(stepTpl.content.cloneNode(true));
        var stepKey = nextStepKey();
        wrap.innerHTML = wrap.innerHTML
            .replace(/__PREFIX__/g, prefix)
            .replace(/__STEP__/g, stepKey);
        var row = wrap.firstElementChild;
        var dateInput = row.querySelector('input[type="date"]');
        var qtyInput = row.querySelector('input[type="number"]');
        var instSelect = row.querySelector('select');
        if (dateInput) { dateInput.value = from || ''; }
        if (qtyInput) { qtyInput.value = contracts == null ? 1 : contracts; }
        if (instSelect && instrumentId) { instSelect.value = String(instrumentId); }
        return row;
    }

    function addStepFor(btn) {
        var prefix = btn.getAttribute('data-add-step') || '';
        var card = btn.closest('[data-proj-account]');
        var steps = card ? card.querySelector('[data-steps]') : null;
        if (!prefix || !steps) { return; }
        var from = btn.getAttribute('data-default-date') || '';
        var startInput = card ? card.querySelector('[data-planned-start]') : null;
        if (startInput && startInput.value) { from = startInput.value; }
        steps.appendChild(createStep(prefix, from, 1, defaultInstrument()));
        scheduleRun();
    }

    function addPlannedAccount() {
        if (!plannedTpl || !plannedList || !counterInput) { return; }
        var counter = parseInt(counterInput.value || '0', 10) || 0;
        counter++;
        counterInput.value = String(counter);
        var pkey = 'planned_' + counter;
        var wrap = document.createElement('div');
        wrap.appendChild(plannedTpl.content.cloneNode(true));
        wrap.innerHTML = wrap.innerHTML.replace(/__PKEY__/g, pkey);
        var card = wrap.firstElementChild;
        var startInput = card.querySelector('[data-planned-start]');
        var startVal = startInput && startInput.value ? startInput.value : '';
        var steps = card.querySelector('[data-steps]');
        if (steps) {
            steps.appendChild(createStep('planned[' + pkey + ']', startVal, 1, defaultInstrument()));
        }
        initPlannedDates(card);
        plannedList.appendChild(card);
        scheduleRun();
    }

    function runPreview() {
        if (!results || !form.getAttribute('data-preview-url')) { return; }
        if (controller) { controller.abort(); }
        controller = new AbortController();
        if (statusEl) { statusEl.textContent = 'Updating…'; }
        var fd = new FormData(form);
        fetch(form.getAttribute('data-preview-url'), {
            method: 'POST',
            body: fd,
            signal: controller.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (resp) {
            if (!resp.ok) { throw new Error('HTTP ' + resp.status); }
            return resp.text();
        }).then(function (html) {
            results.innerHTML = html;
            if (statusEl) { statusEl.textContent = 'Updated'; }
        }).catch(function (err) {
            if (err && err.name === 'AbortError') { return; }
            if (statusEl) { statusEl.textContent = 'Update failed — press Run projection'; }
        });
    }

    function scheduleRun() {
        if (timer) { clearTimeout(timer); }
        timer = setTimeout(runPreview, 450);
    }

    function initPlannedDates(card) {
        if (!card) { return; }
        var sel = card.querySelector('select[name$="[plan]"]');
        if (sel) {
            var opt = sel.options[sel.selectedIndex];
            if (opt && !sel.getAttribute('data-prev-default')) {
                sel.setAttribute('data-prev-default', opt.getAttribute('data-default-balance') || '');
            }
        }
        var start = card.querySelector('[data-planned-start]');
        if (start && !start.getAttribute('data-prev-start')) {
            start.setAttribute('data-prev-start', start.value || '');
        }
    }
    document.querySelectorAll('[data-planned-card]').forEach(initPlannedDates);
    form.addEventListener('input', scheduleRun);
    form.addEventListener('change', function (e) {
        var target = e.target;
        if (target && target.matches) {
            if (target.matches('select') && /\[plan\]$/.test(target.name)) {
                var card = target.closest('[data-planned-card]');
                if (card) {
                    var opt = target.options[target.selectedIndex];
                    var newDef = opt ? (opt.getAttribute('data-default-balance') || '') : '';
                    var oldDef = target.getAttribute('data-prev-default') || '';
                    var bal = card.querySelector('input[name$="[start_balance]"]');
                    if (bal && (bal.value === '' || parseFloat(bal.value) === parseFloat(oldDef))) {
                        bal.value = newDef;
                    }
                    target.setAttribute('data-prev-default', newDef);
                }
            }
            if (target.matches('[data-planned-start]')) {
                var card2 = target.closest('[data-proj-account]');
                var oldStart = target.getAttribute('data-prev-start') || '';
                var steps = card2 ? card2.querySelectorAll('[data-step-row]') : [];
                if (card2 && steps.length === 1) {
                    var fromInput = steps[0].querySelector('input[name$="[from]"]');
                    if (fromInput && (!fromInput.value || fromInput.value === oldStart)) {
                        fromInput.value = target.value;
                    }
                    var addBtn = card2.querySelector('[data-add-step]');
                    if (addBtn) { addBtn.setAttribute('data-default-date', target.value); }
                }
                target.setAttribute('data-prev-start', target.value);
            }
        }
        scheduleRun();
    });
    form.addEventListener('click', function (e) {
        var addBtn = e.target.closest('[data-add-step]');
        if (addBtn) { e.preventDefault(); addStepFor(addBtn); return; }
        var removeStep = e.target.closest('[data-remove-step]');
        if (removeStep) {
            e.preventDefault();
            var row = removeStep.closest('[data-step-row]');
            var list = row ? row.parentElement : null;
            if (row && list && list.querySelectorAll('[data-step-row]').length > 1) {
                row.remove();
                scheduleRun();
            }
            return;
        }
        var removePlanned = e.target.closest('[data-remove-planned]');
        if (removePlanned) {
            e.preventDefault();
            var card = removePlanned.closest('[data-proj-account]');
            if (card) {
                card.remove();
                scheduleRun();
            }
        }
    });
    var addPlannedBtn = document.getElementById('addPlannedAccount');
    if (addPlannedBtn) {
        addPlannedBtn.addEventListener('click', function (e) {
            e.preventDefault();
            addPlannedAccount();
        });
    }
})();
