/* Push handling, loaded into the PWA service worker (workbox importScripts). */
self.addEventListener('push', (event) => {
  let payload = {}
  try {
    payload = event.data ? event.data.json() : {}
  } catch (e) {
    payload = { notification: { body: event.data ? event.data.text() : '' } }
  }
  const n = payload.notification || {}
  const d = payload.data || {}
  const title = n.title || d.title || 'YummyGo'
  const body = n.body || d.body || d.message || ''
  event.waitUntil(
    self.registration.showNotification(title, {
      body,
      icon: '/icons/icon-192.png',
      badge: '/icons/icon-192.png',
      data: d,
      tag: d.order_id ? 'order-' + d.order_id : undefined,
    }),
  )
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const d = event.notification.data || {}
  const url = d.order_id ? '/orders/' + d.order_id : d.url || '/notifications'
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if ('focus' in c) {
          c.navigate(url)
          return c.focus()
        }
      }
      return self.clients.openWindow(url)
    }),
  )
})
