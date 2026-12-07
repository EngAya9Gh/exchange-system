self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(clients.claim());
});

self.addEventListener('fetch', (event) => {
    // This is a minimal Service Worker.
    // It passes the PWA installation requirement by having a fetch handler,
    // but doesn't aggressively cache files to avoid breaking Livewire functionality.
});

// «اشترك في الإشعارات»: a notification from our server (WebPushService) shown on the phone/computer
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(self.registration.showNotification(data.title || '🔔', {
        body: data.body || '',
        icon: data.icon || undefined,
        badge: data.icon || undefined,
        tag: data.tag || undefined,
        lang: data.lang || undefined,
        dir: data.dir || 'auto',
        data: { url: data.url || '/' },
    }));
});

// Tapped: the page it is about, in an open tab of the site if there is one
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin);
    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(clients.matchAll({ type: 'window', includeUncontrolled: true }).then((tabs) => {
        for (const tab of tabs) {
            if (new URL(tab.url).origin === target.origin && 'navigate' in tab) {
                return tab.focus().then(() => tab.navigate(target.href)).catch(() => clients.openWindow(target.href));
            }
        }
        return clients.openWindow(target.href);
    }));
});
