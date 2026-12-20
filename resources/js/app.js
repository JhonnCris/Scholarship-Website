document.addEventListener('click', event => {
    const dismiss = event.target.closest('[data-dismiss]');
    if (dismiss) return dismiss.closest('dialog')?.close();
    const trigger = event.target.closest('[data-dialog]');
    if (trigger) {
        const dialog = document.getElementById(trigger.dataset.dialog);
        dialog.showModal();
        if (dialog.id === 'filters') dialog.querySelector('.dialog-close').focus();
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
