document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-dialog]');
    if (trigger) document.getElementById(trigger.dataset.dialog).showModal();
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
    filters.querySelector('.close').addEventListener('click',()=>filters.close());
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

document.querySelector('[data-close-review]')?.addEventListener('click',event=>event.currentTarget.closest('dialog').close());
