// Pusher Beams - Dibungkus try-catch agar jika diblokir AdBlocker, PWA tetap bisa diinstal
try {
    importScripts('https://js.pusher.com/beams/service-worker.js');
} catch (e) {
    console.warn('[SW] Pusher Beams diblokir atau gagal dimuat:', e);
}

const CACHE_NAME = 'inventory-pwa-cache-v1796430405034';
const OFFLINE_URL = '/offline.html';
const PRECACHE_URLS = [
    OFFLINE_URL,
    '/manifest.json',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png',
];

// Install event - cache offline fallback and essential PWA assets
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(async cache => {
            await cache.add(OFFLINE_URL);
            await Promise.allSettled(
                PRECACHE_URLS.filter(url => url !== OFFLINE_URL).map(url => cache.add(url))
            );
        })
    );
    self.skipWaiting(); // Activate worker immediately
});

// Activate event - clean up old caches
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.map(cacheName => {
                    if (cacheName !== CACHE_NAME) {
                        return caches.delete(cacheName);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

// Fetch event - network-first with guaranteed valid Response fallback
self.addEventListener('fetch', event => {
    if (event.request.method !== 'GET') {
        return;
    }

    const requestUrl = new URL(event.request.url);
    if (requestUrl.origin !== self.location.origin) {
        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const cachedPage = await caches.match(event.request);
                if (cachedPage) {
                    return cachedPage;
                }
                const offlinePage = await caches.match(OFFLINE_URL);
                return offlinePage || new Response('Offline', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=UTF-8' },
                });
            })
        );
        return;
    }

    event.respondWith(
        fetch(event.request).catch(async () => {
            const cached = await caches.match(event.request);
            return cached || Response.error();
        })
    );
});

// ============================================================
// Pusher Beams Custom Push & Click Handler
// Tujuannya agar saat notifikasi diklik, ia membuka/fokus ke 
// PWA (Standalone) alih-alih membuka tab browser Chrome biasa.
// ============================================================

// 1. Override default behavior dari Pusher Beams (jika library berhasil dimuat)
if (typeof PusherPushNotifications !== 'undefined') {
    PusherPushNotifications.onNotificationReceived = ({ pushEvent, payload }) => {
        // Kita tampilkan notifikasi secara manual
        const notification = payload.notification || {};
        const data         = payload.data || {};

    const title   = notification.title || 'Inventory System';
    const options = {
        body:    notification.body  || '',
        icon:    notification.icon  || '/apple-touch-icon.png',
        image:   notification.image || null,
        badge:   '/apple-touch-icon.png',
        data:    { url: data.url || '/' },
        vibrate: [200, 100, 200],
        tag:     'inventory-notification',
        renotify: true,
        actions: [
            { action: 'open', title: 'Buka Aplikasi' },
            { action: 'dismiss', title: 'Tutup' }
        ]
    };

    pushEvent.waitUntil(self.registration.showNotification(title, options));
    };
}

// 2. Handle klik notifikasi secara manual
self.addEventListener('notificationclick', event => {
    event.notification.close();

    if (event.action === 'dismiss') return;

    // Ambil URL dari payload Beams
    const targetUrl = (event.notification.data && event.notification.data.url)
        ? event.notification.data.url
        : '/';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windowClients => {
            // Cek apakah PWA sudah terbuka (cari tab/jendela dengan URL yang sama atau basis domain sama)
            for (const client of windowClients) {
                if (client.url.includes(self.location.origin) && 'focus' in client) {
                    client.navigate(targetUrl); // Arahkan ke halaman spesifik
                    return client.focus();      // Fokuskan window PWA-nya
                }
            }
            // Jika PWA belum terbuka sama sekali, buka window baru (biasanya akan launch PWA jika terinstall)
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
