// uddeIM - GNU/GPLv3, see LICENSES folder.
// Runs in the browser without a page of the site. The signal of the site has no content; the texts are in the address of this file.
const values = new URL(self.location.href).searchParams;
let testUntil = 0;

self.addEventListener('install', () => self.skipWaiting());

// The user asked for a test on a page of the site, so show it there too.
self.addEventListener('message', (event) => {
  if (event.data === 'uddeim-push-test') {
    testUntil = Date.now() + 30000;
  }
});

self.addEventListener('push', (event) => {
  event.waitUntil((async () => {
    // Somebody who uses the site now sees the message there. Safari does not allow a signal without a notification.
    const isSafari = /^((?!chrome|chromium|android).)*safari/i.test(self.navigator.userAgent);
    const pages = isSafari ? [] : await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

    const isTest = Date.now() < testUntil;
    testUntil = 0;

    if (!isTest && pages.some((page) => page.focused && page.visibilityState === 'visible')) {
      return;
    }

    // Each message is a new notification, with its own tag. With the same tag, browsers and Windows can put it in the place of
    // the one before without showing it or playing a sound. The older ones go away, so that there is never a pile.
    const older = await self.registration.getNotifications();

    await self.registration.showNotification(values.get('title') || '', {
      body: values.get('body') || '',
      icon: values.get('icon') || undefined,
      tag: `uddeim-${Date.now()}`,
    });

    older.forEach((notification) => notification.close());
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const address = new URL(values.get('open') || '/', self.location.origin);

  if (address.origin === self.location.origin) {
    event.waitUntil(self.clients.openWindow(address.href));
  }
});
