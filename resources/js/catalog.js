const lower = value => (value ?? '').toLowerCase();
const contains = (value, term) => lower(value).includes(lower(term));

export function selectRows(rows, params) {
    const q = (params.get('q') || '').trim();
    const alias = q.match(/^(.+?)\s+scholarships?$/i)?.[1];
    const by = params.get('by');
    const facets = {status: 'availability', type: 'type_id', levels: 'levels', categories: 'categories', regions: 'regions'};
    const groups = Object.entries(facets).map(([name, key]) => [key, params.getAll(name+'[]')]);
    const result = rows.filter(row =>
        (!q || contains([row.title,row.provider,row.summary,row.eligibility].join(' '), q) || (alias && contains(row.provider,alias))) &&
        ['cycle','provider'].every(key => contains(row[key],params.get(key))) &&
        (!by || (row.deadline && row.deadline <= by)) &&
        groups.every(([key, values]) => !values.length || values.some(v => String(row[key]).split(',').includes(v)))
    );
    const sort = params.get('sort');
    if (!sort) return result;
    const time = s => s ? Date.parse(s) : Infinity;
    return result.sort((a,b) => {
        if (sort === 'deadline') return time(a.deadline)-time(b.deadline) || time(a.deadline_at)-time(b.deadline_at) || b.id-a.id;
        if (sort === 'updated') return time(b.created_at)-time(a.created_at) || b.id-a.id;
        if (sort === 'relevance') {
            const difference = Number(contains(b.title,q))-Number(contains(a.title,q));
            if (difference) return difference;
        }
        return time(b.published_at)-time(a.published_at) || b.id-a.id;
    });
}

export function enhance(dialog) {
    const form = document.querySelector('#catalog');
    const template = document.querySelector('#public-card');
    const results = template.parentElement;
    const original = results.querySelector('article');
    const heading = results.querySelector('h2');
    const initialOpen = heading.closest('form').querySelector('h1').textContent.trim()==='Open scholarships';
    let generation = 0;
    let current = new URLSearchParams(location.search);
    for (const [key,value] of [...current]) {
        if (/\[\d+\]$/.test(key)) {
            current.delete(key);
            current.append(key.replace(/\[\d+\]$/, '[]'),value);
        }
    }
    const url = params => '/search?' + params.toString();
    function card(row, params) {
        const element = original.cloneNode(true);
        const type = element.querySelector('.listing-type');
        const icon = template.content.querySelector('[data-type="'+Number(row.type_id)+'"] svg');
        type.replaceChildren();
        if (icon) type.append(icon.cloneNode(true));
        type.append(row.provider_type.toUpperCase()+' · '+row.availability[0].toUpperCase()+row.availability.slice(1));
        element.querySelector('h3').textContent = row.title;
        element.querySelector('p.muted').textContent = row.provider;
        element.querySelector('p:not(.muted)').textContent = row.summary;
        element.querySelector('footer small').lastChild.textContent = 'Deadline: '+(row.deadline || 'Not confirmed');
        element.querySelector('footer a').href = '/scholarships/'+encodeURIComponent(row.slug)+'?'+params;
        return element;
    }
    async function show(params) {
        const token = ++generation;
        const page = Number(params.get('page') || 1);
        try {
            const response = await fetch('/catalog-index.json', {credentials:'omit', referrerPolicy:'no-referrer',signal:AbortSignal.timeout(5000)});
            if (!response.ok) throw Error();
            const {rows} = await response.json();
            if (token !== generation) return;
            const filtered = selectRows(rows,params);
            if (!filtered.length || page > Math.ceil(filtered.length/10)) throw Error();
            const fragment = document.createDocumentFragment();
            for (const row of filtered.slice((page-1)*10,page*10)) fragment.append(card(row,params));
            const pages = Math.ceil(filtered.length/10);
            if (pages > 1) {
                const nav = document.createElement('nav');
                nav.className = 'catalog-pages';
                nav.setAttribute('aria-label','Scholarship result pages');
                function link(n,label,rel) {
                    const a = document.createElement('a');
                    const next = new URLSearchParams(params);
                    next.set('page',n);
                    a.href = url(next);
                    a.textContent = label;
                    a.rel = rel;
                    nav.append(a);
                }
                if (page > 1) link(page-1,'Previous','prev');
                const status = document.createElement('span');
                status.setAttribute('aria-current','page');
                status.textContent = 'Page '+page+' of '+pages;
                const note = document.createElement('small');
                note.textContent = page===pages?'Last page':(pages-page)+(pages-page===1?' page left':' pages left');
                status.append(note);
                nav.append(status);
                if (page < pages) link(page+1,'Next','next');
                fragment.append(nav);
            }
            current = params;
            for (const control of form.querySelectorAll('#filter-body input[name]')) {
                if (control.type==='checkbox') control.defaultChecked=control.checked;
                else control.defaultValue=control.value;
            }
            if (dialog.open) dialog.close();
            while (template.nextElementSibling) template.nextElementSibling.remove();
            results.append(fragment);
            heading.textContent='Search results ('+filtered.length+')';
            const clear = new URLSearchParams(params);
            for (const key of [...clear.keys()]) if (!['q','sort'].includes(key)) clear.delete(key);
            form.querySelector('.filter-head a').href=url(clear);
            history.pushState({catalog:true},'',url(params));
            heading.tabIndex=-1;
            heading.focus({preventScroll:true});
            heading.scrollIntoView({block:'center'});
        } catch {
            if (token===generation) location.assign(url(params));
        }
    }
    form.addEventListener('submit',event=>{
        const params = new URLSearchParams(new FormData(form));
        for (const [key,value] of [...params]) if (!value.trim()) params.delete(key);
        const statuses=params.getAll('status[]');
        if (initialOpen !== (statuses.length===1 && statuses[0]==='open')) return;
        event.preventDefault();
        show(params);
    });
    results.addEventListener('click',event=>{
        const a=event.target.closest('.catalog-pages a');
        if (!a || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const next = new URLSearchParams(current);
        next.set('page',new URL(a.href).searchParams.get('page') || 1);
        show(next);
    });
    window.addEventListener('popstate',()=>location.reload());
}
