// Aana Network — service worker.
// Minimal for v1: handles push + notification clicks. Offline shell is a TODO.

const SW_VERSION = 'an-sw-v1';

self.addEventListener('install', (event) => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
  if (!event.data) return;
  let payload = {};
  try { payload = event.data.json(); }
  catch (e) { payload = { title: 'Aana Network', body: event.data.text() }; }

  const title = payload.title || 'Aana Network';
  const options = {
    body: payload.body || '',
    icon: payload.icon || '/logo.png',
    badge: payload.badge || '/justaah-200x200.png',
    data: {
      url: payload.url || '/app/',
      tag: payload.tag || 'an-default',
    },
    tag: payload.tag || 'an-default',
    renotify: !!payload.renotify,
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  // Only allow same-origin paths in the click target. Defense in depth:
  // payloads come from our VAPID-signed pushes, but this guarantees we
  // never navigate users off-site if a push payload is ever malformed.
  const raw = (event.notification.data && event.notification.data.url) || '/app/';
  let url = '/app/';
  try {
    const parsed = new URL(raw, self.location.origin);
    if (parsed.origin === self.location.origin) url = parsed.pathname + parsed.search + parsed.hash;
  } catch (e) { /* keep default */ }

  event.waitUntil((async () => {
    const allClients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const client of allClients) {
      try {
        const clientUrl = new URL(client.url);
        if (clientUrl.origin === self.location.origin) {
          await client.focus();
          if ('navigate' in client) await client.navigate(url);
          return;
        }
      } catch (e) { /* ignore */ }
    }
    if (self.clients.openWindow) await self.clients.openWindow(url);
  })());
});
