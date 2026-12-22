// Cache only a public JSON snapshot and versioned assets. Never store page HTML or search URLs.
const bucket = 'isko-public-v1';
const index = '/catalog-index.json';
const fallback = '/offline-catalog.html';
self.addEventListener('install', event => event.waitUntil(
    caches.open(bucket).then(cache => cache.add(fallback))
));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname === index && !url.search) {
        event.respondWith((async () => {
            const response = await fetch(request);
            if (response.ok && response.headers.get('Cache-Control')?.includes('public') &&
                response.headers.get('Content-Type')?.includes('application/json')) {
                const copy = response.clone();
                await caches.open(bucket).then(cache => cache.put(index,copy)).catch(()=>{});
            }
            return response;
        })());
    } else if (request.mode === 'navigate' && ['/', '/search'].includes(url.pathname) && !url.searchParams.has('matches')) {
        event.respondWith(fetch(request).catch(()=>caches.match(fallback,{cacheName:bucket})));
    } else if (/^\/build\/assets\/[\w.-]+-[\w-]{8,}\.(js|css|woff2)$/.test(url.pathname) && !url.search) {
        event.respondWith((async () => {
            const cache = await caches.open(bucket);
            const hit = await cache.match(request);
            if (hit) return hit;
            const response = await fetch(request);
            if (response.ok && response.headers.get('Cache-Control')?.includes('immutable')) {
                await cache.put(request,response.clone()).catch(()=>{});
                const keys = (await cache.keys()).filter(key => new URL(key.url).pathname.startsWith('/build/'));
                await Promise.all(keys.slice(0,-24).map(key=>cache.delete(key)));
            }
            return response;
        })().catch(()=>fetch(request)));
    }
});
