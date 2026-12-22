const STATIC_CACHE = 'knihobox-static-v1';
const TIMELINE_CACHE = 'knihobox-timeline';

const CORE_ASSETS = ['/css/app.css', '/js/app.js', '/manifest.json', '/offline.html'];

const OPTIONAL_ASSETS = [
	'/icons/icon.svg',
	'/icons/icon-192.png',
	'/icons/apple-touch-icon.png',
	'/fonts/inter-latin-wght-normal.woff2',
	'/fonts/inter-latin-ext-wght-normal.woff2',
	'/fonts/literata-latin-wght-normal.woff2',
	'/fonts/literata-latin-ext-wght-normal.woff2',
];

function freshRequest(url) {
	return new Request(url, { cache: 'reload' });
}

self.addEventListener('install', (event) => {
	event.waitUntil((async () => {
		const cache = await caches.open(STATIC_CACHE);
		await cache.addAll(CORE_ASSETS.map(freshRequest));
		await Promise.allSettled(OPTIONAL_ASSETS.map((url) => cache.add(freshRequest(url))));
		await self.skipWaiting();
	})());
});

self.addEventListener('activate', (event) => {
	event.waitUntil((async () => {
		const keys = await caches.keys();
		await Promise.all(keys.filter((key) => key !== STATIC_CACHE && key !== TIMELINE_CACHE).map((key) => caches.delete(key)));
		await self.clients.claim();
	})());
});

async function networkFirst(request, cacheName) {
	try {
		const response = await fetch(request);
		if (response.ok && !response.redirected) {
			const cache = await caches.open(cacheName);
			await cache.put(request, response.clone());
		}
		return response;
	} catch (error) {
		const cached = await caches.match(request, { cacheName, ignoreVary: true });
		if (cached) {
			return cached;
		}
		throw error;
	}
}

async function cacheFirst(request) {
	const cached = await caches.match(request, { cacheName: STATIC_CACHE });
	if (cached) {
		return cached;
	}
	const response = await fetch(request);
	if (response.ok) {
		const cache = await caches.open(STATIC_CACHE);
		await cache.put(request, response.clone());
	}
	return response;
}

async function offlinePage() {
	return (await caches.match('/offline.html', { cacheName: STATIC_CACHE })) ?? Response.error();
}

self.addEventListener('fetch', (event) => {
	const request = event.request;
	const url = new URL(request.url);

	if (request.method !== 'GET' || url.origin !== self.location.origin || url.search) {
		return;
	}

	if (request.mode === 'navigate') {
		if (url.pathname === '/') {
			event.respondWith(networkFirst(request, TIMELINE_CACHE).catch(offlinePage));
			return;
		}
		event.respondWith(fetch(request).catch(offlinePage));
		return;
	}

	if (url.pathname.startsWith('/css/') || url.pathname.startsWith('/js/') || url.pathname === '/manifest.json') {
		event.respondWith(networkFirst(request, STATIC_CACHE));
		return;
	}

	if (url.pathname.startsWith('/icons/') || url.pathname.startsWith('/fonts/')) {
		event.respondWith(cacheFirst(request));
	}
});
