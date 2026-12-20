// ---------------------------------------------------------------------------------------------------------------
// Caching. Bump VERSION to retire every old cache on the next visit.
//   static files ........ cache first (hashed build files) / stale-while-revalidate (other css, js, fonts)
//   images .............. cache first, expiring (age and count)
//   public API GET ...... stale-while-revalidate, kept in IndexedDB (no user data, no Authorization requests)
//   HTML pages .......... network first, offline page when there is no connection (pages are never stored:
//                         they can contain a signed-in person's details)
//   login / payment / orders / cart / account / admin, and every non-GET .... network only
// ---------------------------------------------------------------------------------------------------------------
const VERSION = 'v3';
const STATIC_CACHE = `hyperlocal-static-${VERSION}`;
const IMAGE_CACHE = `hyperlocal-img-${VERSION}`;
const STATIC_ASSETS = ['/manifest.webmanifest', '/favicon.ico', '/pwa-icon-512.png', '/offline.html'];
const IMAGE_MAX_ENTRIES = 80;
const IMAGE_MAX_AGE_MS = 30 * 24 * 3600 * 1000;
const API_FRESH_MS = 2 * 60 * 1000; // inside this window the saved answer is used without asking the server
const API_MAX_STALE_MS = 7 * 24 * 3600 * 1000;
const NEVER_CACHE = /\/(login|logout|register|otp|password|payment|pay|checkout|cashfree|razorpay|orders?|cart|user|wallet|addresses|profile|account|admin|ride-panel|service-panel|track|sanctum|broadcasting)(\/|$|\?)/i;
const PUBLIC_API = /^\/api\/(v2\/home-layout|v2\/product-card-designs|services|app\/branding|banners|cuisines\/popular|brands\/popular|home\/sections|faqs|offers\/active|promotions)(\/|$)/;
const FIREBASE_CONFIG_URL = '/pwa/firebase-config';

let firebaseMessaging = null;
let firebaseConfigPromise = null;

function resolveNotificationUrl(data = {}) {
  const deepLink = data.deep_link || data.click_action || data.url || data.link || '/';
  try {
    return new URL(deepLink, self.location.origin).href;
  } catch (error) {
    return self.location.origin + '/';
  }
}

function notificationOptions(payload = {}) {
  const data = payload.data || {};
  const notification = payload.notification || {};
  const title = notification.title || data.notification_title || data.title || 'New notification';
  const body = notification.body || data.notification_body || data.body || '';
  const image = notification.image || data.image_url || data.image || undefined;

  return {
    title,
    options: {
      body,
      icon: data.icon || '/pwa-icon-512.png',
      badge: data.badge || '/pwa-icon-512.png',
      image,
      data: {
        ...data,
        url: resolveNotificationUrl(data),
      },
    },
  };
}

function loadFirebaseConfig() {
  if (!firebaseConfigPromise) {
    firebaseConfigPromise = fetch(FIREBASE_CONFIG_URL, { credentials: 'same-origin', cache: 'no-store' })
      .then((response) => response.ok ? response.json() : null)
      .catch(() => null);
  }

  return firebaseConfigPromise;
}

function setupFirebaseMessaging() {
  if (firebaseMessaging || !self.firebase) {
    return Promise.resolve(firebaseMessaging);
  }

  return loadFirebaseConfig().then((payload) => {
    if (!payload || !payload.enabled || !payload.firebaseConfig) {
      return null;
    }

    if (!firebase.apps.length) {
      firebase.initializeApp(payload.firebaseConfig);
    }

    firebaseMessaging = firebase.messaging();
    firebaseMessaging.onBackgroundMessage((payload) => {
      const display = notificationOptions(payload);
      self.registration.showNotification(display.title, display.options);
    });

    return firebaseMessaging;
  }).catch(() => null);
}

try {
  importScripts('https://www.gstatic.com/firebasejs/10.12.5/firebase-app-compat.js');
  importScripts('https://www.gstatic.com/firebasejs/10.12.5/firebase-messaging-compat.js');
  setupFirebaseMessaging();
} catch (error) {
  // The storefront still works without Firebase scripts; standard Push API payloads remain supported below.
}

// ---- IndexedDB: structured store for public API answers -------------------------------------------------------
function openDb() {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open('hyperlocal-sw', 1);
    req.onupgradeneeded = () => req.result.createObjectStore('api', { keyPath: 'key' });
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}
async function idb(mode, fn) {
  const db = await openDb();
  return new Promise((resolve, reject) => {
    const tx = db.transaction('api', mode);
    const out = fn(tx.objectStore('api'));
    tx.oncomplete = () => resolve(out && out.result !== undefined ? out.result : undefined);
    tx.onerror = () => reject(tx.error);
  });
}
const idbGet = (key) => idb('readonly', (st) => st.get(key));
const idbPut = (row) => idb('readwrite', (st) => st.put(row));
async function idbPrune() {
  const db = await openDb();
  return new Promise((resolve) => {
    const tx = db.transaction('api', 'readwrite');
    const st = tx.objectStore('api');
    st.openCursor().onsuccess = (e) => {
      const cur = e.target.result;
      if (!cur) return;
      if (Date.now() - cur.value.savedAt > API_MAX_STALE_MS) cur.delete();
      cur.continue();
    };
    tx.oncomplete = () => resolve();
    tx.onerror = () => resolve();
  });
}

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(STATIC_ASSETS)));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const keep = [STATIC_CACHE, IMAGE_CACHE];
    const keys = await caches.keys();
    await Promise.all(keys.filter((k) => !keep.includes(k)).map((k) => caches.delete(k))); // old versions
    await idbPrune();
    await self.clients.claim();
  })());
});

self.addEventListener('message', (event) => {
  const type = event.data && event.data.type;
  if (type === 'SKIP_WAITING') self.skipWaiting();
  if (type === 'CLEAR_CACHES') { // e.g. on logout / account switch
    event.waitUntil((async () => {
      const keys = await caches.keys();
      await Promise.all(keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k)));
      try { await idb('readwrite', (st) => st.clear()); } catch (e) { /* nothing stored */ }
    })());
  }
});

async function cacheFirst(request, cacheName) {
  const cache = await caches.open(cacheName);
  const hit = await cache.match(request);
  if (hit) return hit;
  const res = await fetch(request);
  if (res && res.ok) cache.put(request, res.clone());
  return res;
}

async function trimImages() {
  const cache = await caches.open(IMAGE_CACHE);
  const reqs = await cache.keys();
  const over = reqs.length - IMAGE_MAX_ENTRIES;
  for (let i = 0; i < over; i += 1) await cache.delete(reqs[i]); // oldest first
}

async function imageStrategy(request) {
  const cache = await caches.open(IMAGE_CACHE);
  const hit = await cache.match(request);
  if (hit) {
    const at = Number(hit.headers.get('x-sw-cached-at') || 0);
    if (!at || Date.now() - at < IMAGE_MAX_AGE_MS) return hit;
  }
  try {
    const res = await fetch(request);
    if (res && res.ok) {
      const headers = new Headers(res.headers);
      headers.set('x-sw-cached-at', String(Date.now()));
      const stamped = new Response(await res.clone().blob(), { status: res.status, statusText: res.statusText, headers });
      await cache.put(request, stamped);
      trimImages();
    }
    return res;
  } catch (e) {
    if (hit) return hit;
    throw e;
  }
}

async function staleWhileRevalidate(event, request, cacheName) {
  const cache = await caches.open(cacheName);
  const hit = await cache.match(request);
  const refresh = fetch(request).then((res) => { if (res && res.ok) cache.put(request, res.clone()); return res; }).catch(() => hit);
  event.waitUntil(refresh);
  return hit || refresh;
}

function jsonFromRow(row) {
  return new Response(row.body, { status: 200, headers: { 'Content-Type': row.contentType || 'application/json', 'x-sw-from-cache': '1' } });
}

async function publicApi(event, request) {
  const url = new URL(request.url);
  const key = url.pathname + url.search;
  const row = await idbGet(key).catch(() => undefined);
  const age = row ? Date.now() - row.savedAt : Infinity;

  const revalidate = async () => {
    const headers = new Headers(request.headers);
    if (row && row.etag) headers.set('If-None-Match', row.etag);
    const res = await fetch(new Request(request.url, { headers, credentials: 'same-origin' }));
    if (res.status === 304 && row) { await idbPut({ ...row, savedAt: Date.now() }); return jsonFromRow(row); }
    if (res.ok) {
      const body = await res.clone().text();
      await idbPut({ key, body, contentType: res.headers.get('Content-Type'), etag: res.headers.get('ETag'), savedAt: Date.now() });
    }
    return res;
  };

  if (row && age < API_MAX_STALE_MS) {
    if (age >= API_FRESH_MS) event.waitUntil(revalidate().catch(() => {}));
    return jsonFromRow(row);
  }
  try {
    return await revalidate();
  } catch (e) {
    return new Response(JSON.stringify({ success: false, offline: true, message: 'You are offline.' }), { status: 503, headers: { 'Content-Type': 'application/json' } });
  }
}

async function pageStrategy(request) {
  try {
    const ctrl = new AbortController();
    const t = setTimeout(() => ctrl.abort(), 6000);
    const res = await fetch(request, { signal: ctrl.signal });
    clearTimeout(t);
    return res;
  } catch (e) {
    const offline = await caches.match('/offline.html');
    return offline || new Response('You are offline.', { status: 503 });
  }
}

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return; // payments, logins and every write go straight to the network

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;
  if (NEVER_CACHE.test(url.pathname) || request.headers.has('Authorization')) return;

  if (request.mode === 'navigate') {
    event.respondWith(pageStrategy(request));
    return;
  }
  if (PUBLIC_API.test(url.pathname)) {
    event.respondWith(publicApi(event, request));
    return;
  }
  if (url.pathname.startsWith('/api/')) return;
  if (request.destination === 'image' || url.pathname.startsWith('/storage/')) {
    event.respondWith(imageStrategy(request));
    return;
  }
  if (url.pathname.startsWith('/build/assets/') || STATIC_ASSETS.includes(url.pathname)) {
    event.respondWith(cacheFirst(request, STATIC_CACHE)); // hashed file names: safe to keep for good
    return;
  }
  if (/^\/(css|js|assets|vendor|icon|images)\//.test(url.pathname) || /\.(css|js|woff2?|ttf|svg)$/.test(url.pathname)) {
    event.respondWith(staleWhileRevalidate(event, request, STATIC_CACHE));
  }
});

self.addEventListener('push', (event) => {
  if (!event.data) return;

  event.waitUntil((async () => {
    let payload = {};
    try {
      payload = event.data.json();
    } catch (error) {
      payload = { notification: { title: 'New notification', body: event.data.text() } };
    }

    const isFirebasePayload = Boolean(
      payload.fcmMessageId
      || payload.from
      || payload.data?.['google.c.a.e']
      || payload.data?.['google.c.sender.id']
    );

    if (isFirebasePayload && firebaseMessaging) {
      return;
    }

    const display = notificationOptions(payload);
    await self.registration.showNotification(display.title, display.options);
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = event.notification.data?.url || self.location.origin + '/';

  event.waitUntil((async () => {
    const windows = await clients.matchAll({ type: 'window', includeUncontrolled: true });
    const sameOriginUrl = new URL(targetUrl, self.location.origin).href;

    for (const client of windows) {
      if ('focus' in client && client.url === sameOriginUrl) {
        return client.focus();
      }
    }

    if (clients.openWindow) {
      return clients.openWindow(sameOriginUrl);
    }
  })());
});
