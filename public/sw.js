/* Notis push. Tiada halaman disimpan di sini, jadi Orderia sentiasa yang terbaru. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));
self.addEventListener('push', e => {
  let d = {}; try { d = e.data.json(); } catch {}
  e.waitUntil(self.registration.showNotification(d.title || 'Orderia', { body: d.body || '', tag: d.tag || 'orderia', renotify: true, icon: '/img/ikon-192.png', badge: '/img/lencana.png', data: { url: d.url || '/' } }));
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  let u = new URL(e.notification.data.url, self.location.origin); if (u.origin !== self.location.origin) u = new URL('/', self.location.origin);
  e.waitUntil((async () => {
    const all = await self.clients.matchAll({ type: 'window', includeUncontrolled: true }), c = all.find(x => x.focused) || all[0];
    if (c) { try { await c.focus(); await c.navigate(u.href); return; } catch {} }
    await self.clients.openWindow(u.href);
  })());
});
