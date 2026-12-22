const adminMenu = document.querySelector('.admin-menu');
const offline = document.querySelector('meta[name="public-offline"]');
if (offline && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register(offline.content).catch(() => {});
}
if (adminMenu) {
    adminMenu.hidden = false;
    adminMenu.addEventListener('click', () => {
        adminMenu.setAttribute('aria-expanded', String(adminMenu.getAttribute('aria-expanded') !== 'true'));
    });
    adminMenu.closest('aside').addEventListener('keydown', event => {
        if (event.key === 'Escape' && adminMenu.getAttribute('aria-expanded') === 'true') {
            adminMenu.setAttribute('aria-expanded', 'false');
            adminMenu.focus();
        }
    });
}

const betaNote = document.querySelector('[data-beta-note]');
const betaTerms = document.getElementById('beta-terms');
if (betaTerms) {
    const words = Array.from(betaTerms.options, o => o.value.toLowerCase());
    for (const field of betaTerms.closest('form').querySelectorAll('[name=q],[name=provider],[name=cycle]')) {
        const check = () => {
            let value = field.value.trim().toLowerCase();
            if (field.name === 'q') value = value.replace(/\s+scholarships?$/u, '');
            field.setCustomValidity(!value || words.some(word => word.includes(value)) ? '' : 'Use a scholarship name, provider or cycle from the test catalog. Do not enter personal information.');
        };
        field.addEventListener('input', check);
        field.addEventListener('change', check);
    }
}
if (betaNote) {
    const dismiss = betaNote.querySelector('[data-beta-dismiss]');
    dismiss.hidden = false;
    try { betaNote.hidden = sessionStorage.getItem('isko.beta.notice.v1') === 'closed'; } catch {}
    dismiss.addEventListener('click', () => {
        betaNote.hidden = true;
        betaNote.parentElement.querySelector('summary').focus();
        try { sessionStorage.setItem('isko.beta.notice.v1', 'closed'); } catch {}
    });
}

document.addEventListener('click', event => {
    const dismiss = event.target.closest('[data-dismiss]');
    if (dismiss) return dismiss.closest('dialog')?.close();
    const trigger = event.target.closest('[data-dialog]');
    if (trigger) {
        const dialog = document.getElementById(trigger.dataset.dialog);
        if (!dialog) return;
        event.preventDefault();
        dialog.showModal();
        if (dialog.id === 'filters') dialog.querySelector('.dialog-close').focus();
        const firstField = dialog.querySelector('.tracker-fields input');
        if (firstField) {
            firstField.focus({preventScroll:true});
            dialog.scrollTop = 0;
        }
    }
});
document.querySelectorAll('.chip').forEach(chip => {
    chip.addEventListener('click', () => {
        chip.parentElement.querySelectorAll('.chip').forEach(option => {
            option.classList.remove('soft');
            option.setAttribute('aria-pressed', String(option === chip));
        });
    });
});
document.fonts.ready.then(() => {
    document.querySelector('.sidebar [aria-current]')?.scrollIntoView({inline:'center',block:'nearest'});
});

document.getElementById('inbox')?.showModal();
const filters=document.querySelector('#filters');
if(filters){
    const panel=document.querySelector('#filter-panel');
    const body=document.querySelector('#filter-body');
    const mobile=matchMedia('(max-width:900px)');
    function arrangeFilters(){
        if(filters.open) filters.close();
        (mobile.matches?filters:panel).append(body);
    }
    mobile.addEventListener('change',arrangeFilters);
    arrangeFilters();
    const controls = [...body.querySelectorAll('input[name]')];
    function refreshCounts() {
        for (const group of body.querySelectorAll('details')) {
            const count = [...group.querySelectorAll('input[name]')].filter(input =>
                input.type === 'checkbox' ? input.checked : input.value.trim()).length;
            group.querySelector('.selection-count').textContent = count || '';
        }
    }
    refreshCounts();
    body.addEventListener('input',refreshCounts);
    window.addEventListener('pageshow',refreshCounts);
    const query = document.getElementById('region-query');
    function findRegion(){
        const choices = [...query.closest('details').querySelectorAll('label')];
        for(const choice of choices) {
            choice.hidden = !choice.textContent.trim().toLowerCase().includes(query.value.trim().toLowerCase());
        }
        query.nextElementSibling.hidden = choices.some(choice => !choice.hidden);
    }
    query.addEventListener('input', findRegion);
    query.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            query.closest('details').querySelector('label:not([hidden]) input')?.focus();
        }
    });
    filters.addEventListener('close',()=>{
        for(const input of controls) {
            if (input.type === 'checkbox') input.checked=input.defaultChecked;
            else input.value=input.defaultValue;
        }
        query.value='';
        findRegion();
        refreshCounts();
    });
    document.querySelector('[name=sort]').addEventListener('change',event=>event.target.form.requestSubmit());
    if (document.getElementById('public-card')) {
        import('./catalog.js').then(({enhance}) => enhance(filters)).catch(() => {});
    }
}

const progress = document.querySelector('[data-progress]');
if (progress) {
    document.querySelector('[data-recommendations]').addEventListener('click', event => {
        if (!event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            progress.textContent = 'Loading recommendations…';
        }
    });
    window.addEventListener('pageshow', () => { progress.textContent = ''; });
}

const details = document.querySelector('[data-details]');
if (details) {
    const form = details.form;
    lockSubmission(form);
    const security = form.querySelector('[data-security]');
    const next = details.querySelector('[data-next]');
    const back = security.querySelector('[data-back]');
    const steps = document.querySelectorAll('.signup-progress li');
    const email = details.querySelector('[name=email]');
    function showStep(second, focus = true) {
        details.hidden = second;
        security.hidden = security.disabled = !second;
        steps.forEach((step, i) => {
            if (i === Number(second)) step.setAttribute('aria-current','step');
            else step.removeAttribute('aria-current');
        });
        security.querySelector('[data-address]').textContent = email.value;
        const current = second ? security : details;
        if (focus) current.querySelector('input').focus();
    }
    function advance() {
        for (const field of details.querySelectorAll('input')) {
            if (!field.reportValidity()) return;
        }
        showStep(true);
    }
    next.hidden = back.hidden = false;
    next.addEventListener('click', advance);
    back.addEventListener('click', () => showStep(false));
    details.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('input') && !event.isComposing) {
            event.preventDefault();
            advance();
        }
    });
    form.addEventListener('invalid', event => {
        if (details.contains(event.target) && details.hidden) showStep(false, false);
    }, true);
    showStep(!details.querySelector('[role=alert]') && !!security.querySelector('[role=alert]'), false);
}

const program = document.querySelector('.study-form [name=academic_program]');
if (program) {
    const custom = program.form.querySelector('[name=other_program]');
    function toggleProgram() {
        const other = program.value === '__other__';
        custom.closest('.custom-program').hidden = custom.disabled = !other;
        custom.required = other;
    }
    program.addEventListener('change', toggleProgram);
    window.addEventListener('pageshow', toggleProgram);
    toggleProgram();
}

// A native select can clip long program and region names on small screens.
for (const select of document.querySelectorAll('.region-guide select')) {
    const caption = select.closest('.region-guide').querySelector('[id$="-selection"]');
    const measure = document.createElement('canvas').getContext('2d');
    if (!measure) continue;
    function showSelection() {
        const label = select.selectedOptions[0]?.textContent ?? '';
        const style = getComputedStyle(select);
        measure.font = style.fontWeight + ' ' + style.fontSize + ' ' + style.fontFamily;
        caption.hidden = !select.value || measure.measureText(label).width <= select.clientWidth - 48;
        caption.textContent = caption.hidden ? '' : label;
    }
    new ResizeObserver(showSelection).observe(select);
    select.addEventListener('change', showSelection);
    document.fonts.ready.then(showSelection);
    window.addEventListener('pageshow', showSelection);
}

function lockSubmission(form) {
    const submit = form.querySelector('[type=submit]');
    if (!submit || submit.disabled) return;
    form.addEventListener('submit', event => {
        if (submit.disabled) event.preventDefault();
        else if (!event.defaultPrevented) submit.disabled = true;
    });
    window.addEventListener('pageshow', () => { submit.disabled = false; });
}
document.querySelectorAll('[data-resend]').forEach(lockSubmission);

document.addEventListener('submit', event => {
    const select = event.target.querySelector('[data-type-select]');
    if (select && !select.value) select.removeAttribute('name');
});

const trackerOptions = document.querySelector('.tracker-options');
if (trackerOptions && matchMedia('(max-width:580px)').matches) trackerOptions.open = false;
const messages = new WeakMap();
let sending = false;
function notify(message, dialog, error = false) {
    let region = document.getElementById('feedback');
    if (dialog) {
        region = dialog.querySelector('.action-feedback') ?? document.createElement('p');
        region.className = 'action-feedback';
        region.setAttribute('role', error ? 'alert' : 'status');
        dialog.prepend(region);
    }
    clearTimeout(messages.get(region));
    region.classList.remove('near-top');
    region.textContent = message;
    region.classList.toggle('failed',error);
    if (!dialog && matchMedia('(max-width:900px)').matches) {
        const box = region.getBoundingClientRect();
        const overlaps = element => {
            const rect = element.getBoundingClientRect();
            return rect.top < box.bottom && rect.bottom > box.top && rect.left < box.right && rect.right > box.left;
        };
        if ([...document.querySelectorAll('main :is(button, a, input, select, summary)')].some(overlaps)) {
            region.classList.add('near-top');
        }
    }
    if (error && dialog) region.scrollIntoView({block:'nearest'});
    messages.set(region,setTimeout(() => { region.textContent = ''; }, error ? 12000 : 4000));
}

// Render the server's current, owner-scoped list after a mutation. Never retry a POST.
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-inline]')) return;
    const main = form.closest('main,[role=main]');
    if (!main) return;
    event.preventDefault();
    const dialog = form.closest('dialog');
    if (sending) return notify('Please wait for the previous update.', dialog);
    const data = new FormData(form,event.submitter);
    const position = [...main.querySelectorAll('form[data-inline]')].indexOf(form);
    const trigger = dialog && main.querySelector('[data-dialog="'+dialog.id+'"]');
    const scroll = dialog?.scrollTop;
    sending = true;
    form.setAttribute('aria-busy','true');
    let saved = false;
    try {
        const options = {credentials:'same-origin', redirect:'error', cache:'no-store'};
        const response = await fetch(form.getAttribute('action'), {...options, method:'POST', body:data,
            headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
        if (!response.ok) {
            const reason = {409:'This record changed. Refresh before editing again.',419:'Session expired. Refresh and sign in again.',429:'Too many updates. Please wait a minute.'};
            const validation = response.status === 422 && (await response.json()).message;
            return notify(validation || reason[response.status] || 'Could not update this item. Refresh and try again.',dialog,true);
        }
        saved = true;
        const result = await response.json();
        const page = await fetch(location.href,options);
        if (!page.ok) throw Error();
        const next = new DOMParser().parseFromString(await page.text(),'text/html').querySelector('main,[role=main]');
        if (!next) throw Error();
        const y = window.scrollY;
        const query = main.querySelector('input[type=search]');
        if (query && next.querySelector('input[type=search]')) next.querySelector('input[type=search]').value = query.value;
        for (const selector of ['.tracker-options','.mobile-types']) {
            if (next.querySelector(selector)) next.querySelector(selector).open = main.querySelector(selector).open;
        }
        dialog?.close();
        main.replaceWith(next);
        const keep = form.hasAttribute('data-keep') && document.getElementById(dialog.id);
        let focus = trigger ? next.querySelector('[data-dialog="'+dialog.id+'"]') :
            [...next.querySelectorAll('form[data-inline]')].filter(item => item.getAttribute('action') === form.getAttribute('action'))
            .find(item => item.querySelector('[name=action]')?.value.includes('follow') === data.get('action')?.includes('follow'))?.querySelector('button');
        focus ??= next.querySelectorAll('form[data-inline]')[position]?.querySelector('button') ?? next.querySelector('button');
        focus?.focus({preventScroll:true});
        if (keep) {
            keep.showModal();
            const task = [...keep.querySelectorAll('.task-check')].find(button =>
                button.form.elements.label.value === (data.get('replacement') || data.get('label')));
            (data.get('action') !== 'add' && task || keep.querySelector('input[name=label]:not([type=hidden])')).focus({preventScroll:true});
            keep.scrollTop = scroll;
            keep.querySelector(':focus')?.scrollIntoView({block:'nearest'});
        }
        window.scrollTo(0,y);
        notify(result.message,keep);
    } catch {
        notify(saved ? 'Update received. Refresh this page to view it.' : 'Update could not be confirmed. Check your connection and refresh.', dialog?.open && dialog,true);
    } finally {
        sending = false;
        form.removeAttribute('aria-busy');
    }
});

const researchFilter = document.querySelector('[data-research-filter]');
researchFilter?.addEventListener('input', () => {
    const panel = researchFilter.closest('.research');
    const query = researchFilter.value.trim().toLowerCase();
    let count = 0;
    for (const group of panel.querySelectorAll(':scope > details')) {
        let shown = 0;
        for (const row of group.querySelectorAll('[data-research-record]')) {
            row.hidden = !row.querySelector('summary').textContent.toLowerCase().includes(query);
            if (!row.hidden) shown++;
        }
        group.hidden = shown === 0;
        group.open = !!query && shown > 0;
        count += shown;
    }
    panel.querySelector('[data-research-count]').textContent = query ? count+' matching records' : '';
});

const revealTestPassword = document.querySelector('[data-show-test]');
if (revealTestPassword) {
    revealTestPassword.hidden = false;
    revealTestPassword.querySelector('input').addEventListener('change', event => {
        for (const input of event.target.form.querySelectorAll('[name=password], [name=password_confirmation]')) {
            input.type = event.target.checked ? 'text' : 'password';
        }
    });
}

const directory = document.querySelector('[data-directory]');
if (directory) {
    const search = directory.querySelector('[data-search]');
    const programs = [...directory.querySelectorAll('.program')].map(row => ({
        row, name: row.querySelector('summary > span').textContent.toLowerCase(),
    }));
    search.hidden = false;
    search.querySelector('input').addEventListener('input', event => {
        const query = event.target.value.trim().toLowerCase();
        let total = 0;
        for (const {row, name} of programs) {
            row.hidden = !name.includes(query);
            if (!row.hidden) total++;
        }
        directory.querySelector('[data-total]').textContent = total;
        directory.querySelector('[data-no-results]').hidden = total !== 0;
    });
}

const usageStatus = document.querySelector('[data-usage-status]');
if (usageStatus) {
    const interval = 5 * 60 * 1000;
    let checked = Date.now();
    let loading = false;
    const showChecked = () => {
        usageStatus.textContent = 'Checks every 5 minutes · Last checked ' + new Date(checked).toLocaleTimeString();
    };
    const refreshUsage = async () => {
        if (loading || document.hidden || Date.now() - checked < interval) return;
        loading = true;
        try {
            const response = await fetch(location.href, {
                cache: 'no-store', redirect: 'manual', signal: AbortSignal.timeout(15000),
                headers: {'X-Requested-With': 'XMLHttpRequest'},
            });
            if (response.type === 'opaqueredirect' || [401, 403].includes(response.status)) {
                usageStatus.textContent = 'Updates paused. Sign in again to see current usage.';
                clearInterval(timer);
                document.removeEventListener('visibilitychange', refreshUsage);
                return;
            }
            if (!response.ok) throw new Error();
            const next = new DOMParser().parseFromString(await response.text(), 'text/html');
            const parts = '[data-usage-period], [data-usage-note], section > .usage-grid';
            const current = document.querySelectorAll(parts);
            const updated = next.querySelectorAll(parts);
            if (!next.querySelector('[data-usage-status]') || current.length !== updated.length) throw new Error();
            current.forEach((node, i) => node.replaceWith(updated[i]));
            checked = Date.now();
            showChecked();
        } catch {
            checked = Date.now();
            usageStatus.textContent = 'Could not refresh. Showing previous readings until the next check.';
        } finally {
            loading = false;
        }
    };
    showChecked();
    const timer = window.setInterval(refreshUsage, 30000);
    document.addEventListener('visibilitychange', refreshUsage);
}

const reviewBell = document.querySelector('[data-alert-url]');
if (reviewBell) {
    const panel = document.getElementById('review-alerts');
    const badge = reviewBell.querySelector('[data-alert-total]');
    const status = panel.querySelector('[data-alert-status]');
    const discoveries = panel.querySelector('[data-discoveries]');
    const pending = panel.querySelector('[data-pending]');
    let previous;
    let loading = false;
    let lastCheck = 0;
    let lastInteraction = Date.now();
    const refresh = async () => {
        if (loading || document.hidden || Date.now() - lastInteraction >= 300000) return;
        loading = true;
        lastCheck = Date.now();
        try {
            const response = await fetch(reviewBell.dataset.alertUrl, {
                headers: {Accept:'application/json', 'X-Requested-With':'XMLHttpRequest'},
                cache:'no-store', redirect:'error', signal:AbortSignal.timeout(10000),
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            const found = discoveries ? data.discoveries : 0;
            if (![found, data.pending].every(n => Number.isInteger(n) && n >= 0)) throw new Error();
            const total = found + data.pending;
            badge.hidden = total === 0;
            badge.textContent = total > 99 ? '99+' : total;
            reviewBell.setAttribute('aria-label', 'Scholarship notifications, ' + total + ' awaiting review');
            if (discoveries) discoveries.textContent = found;
            pending.textContent = data.pending;
            status.textContent = total ? 'Choose a queue to review outstanding items.' : 'You’re all caught up.';
            if (previous && !document.querySelector('dialog[open]')) {
                const changes = [];
                if (found > previous.found) changes.push('New scholarship discoveries');
                if (data.pending > previous.pending) changes.push('Scholarships awaiting approval');
                if (changes.length) notify(changes.join(' · ') + '. Check the notification bell.');
            }
            previous = {found, pending:data.pending};
        } catch {
            status.textContent = 'Counts unavailable. Open a queue to check its latest listings.';
            badge.hidden = true;
            reviewBell.setAttribute('aria-label', 'Scholarship notifications, counts unavailable');
            if (discoveries) discoveries.textContent = '—';
            pending.textContent = '—';
        } finally {
            loading = false;
        }
    };
    const resume = () => {
        if (document.hidden) return;
        lastInteraction = Date.now();
        if (lastInteraction - lastCheck >= 60000) refresh();
    };
    for (const event of ['pointerdown','keydown','scroll','visibilitychange']) {
        document.addEventListener(event, resume, {passive:true});
    }
    reviewBell.addEventListener('click', () => {
        lastInteraction = Date.now();
        if (lastInteraction - lastCheck > 3000) refresh();
    });
    window.setInterval(refresh, 60000);
    refresh();
}

const presence = document.querySelector('meta[name="visitor-presence"]');
const livePanel = document.querySelector('[data-active-url]');
if (presence || livePanel) {
    const status = livePanel?.querySelector('[data-live-status]');
    const count = livePanel?.querySelector('[data-active-count]');
    let lastActivity = Date.now();
    // A counted page already refreshed presence and persisted the encrypted session.
    let lastSent = presence?.hasAttribute('data-recorded') ? lastActivity : 0;
    let pending = false;
    const pause = message => {
        if (!status) return;
        status.dataset.paused = '';
        status.textContent = message;
        count.textContent = '—';
    };
    const update = async () => {
        if (pending || document.hidden) return;
        if (livePanel && Date.now() - lastActivity >= 300000) {
            pause('Paused while idle. Interact to refresh.');
            return;
        }
        if (presence && (lastActivity <= lastSent || Date.now() - lastSent < 60000)) return;
        pending = true;
        lastSent = Date.now();
        try {
            const headers = {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'};
            if (presence) headers['X-CSRF-TOKEN'] = presence.content;
            const response = await fetch(presence?.dataset.url ?? livePanel.dataset.activeUrl, {
                method: presence ? 'POST' : 'GET', headers, cache: 'no-store', redirect: 'error',
                signal: AbortSignal.timeout(10000),
            });
            if (!response.ok) throw new Error();
            if (livePanel) {
                const {active, days, asOf} = await response.json();
                if (!Number.isInteger(active) || active < 0 || days?.length !== 7 || !asOf) throw new Error();
                const sum = key => days.reduce((total, day) => total + (day[key] ?? 0), 0);
                const totals = [days[0].visits ?? 0, days[0].views ?? 0, sum('visits'), sum('views')];
                const peak = Math.max(1, ...days.map(day => day.visits ?? 0));
                document.querySelectorAll('[data-totals] dd').forEach((cell, i) => {
                    cell.textContent = totals[i].toLocaleString('en-PH');
                });
                document.querySelectorAll('.traffic tbody tr').forEach((row, i) => {
                    const day = days[i];
                    const meter = row.querySelector('meter');
                    meter.max = peak;
                    meter.value = day.visits ?? 0;
                    row.cells[0].textContent = i === 0 ? 'Today' : day.date;
                    row.cells[1].querySelector('span').textContent = day.visits?.toLocaleString('en-PH') ?? '—';
                    row.cells[2].textContent = day.views?.toLocaleString('en-PH') ?? '—';
                });
                document.querySelector('[data-as-of]').textContent = asOf;
                count.textContent = active.toLocaleString('en-PH');
                delete status.dataset.paused;
                status.textContent = 'All counts update every 30 seconds';
            }
        } catch {
            pause('Updates unavailable. Retrying in 30 seconds.');
        } finally {
            pending = false;
        }
    };
    const activity = () => {
        if (document.hidden) return;
        lastActivity = Date.now();
        if (lastActivity - lastSent >= 60000) update();
    };
    for (const event of ['pointerdown', 'keydown', 'scroll', 'visibilitychange']) {
        document.addEventListener(event, activity, {passive: true});
    }
    window.addEventListener('pageshow', activity);
    if (livePanel) window.setInterval(update, 30000);
    update();
}
