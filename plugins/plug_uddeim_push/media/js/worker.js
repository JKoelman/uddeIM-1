// uddeIM - GNU/GPLv3, see LICENSES folder.
// Runs in the browser without a page of the site. The signal of the site has no content; the texts are in the address of this file.
const values = new URL(self.location.href).searchParams;
const testPeriod = 600000;
const patience = 4000;
const channel = new BroadcastChannel('uddeim-push');

self.addEventListener('install', () => self.skipWaiting());

/**
 * Did the user ask for a test on a page of the site? Then it is shown there too. The page leaves the time in the cache,
 * because the browser can stop this worker before the signal arrives, and on a phone that can take a while.
 */
const takeTest = async () => {
  try {
    const cache = await self.caches.open('uddeim-push');
    const answer = await cache.match('test');
    await cache.delete('test');

    return Boolean(answer) && Date.now() - Number(await answer.text()) < testPeriod;
  } catch (e) {
    return false;
  }
};

/** Ask the page in view if the chat window is open there. Without an answer, it is not. */
const isInChat = () => new Promise((resolve) => {
  const answers = new BroadcastChannel('uddeim-push');
  const finish = (result) => {
    clearTimeout(timer);
    answers.close();
    resolve(result);
  };
  const timer = setTimeout(() => finish(false), 500);

  answers.addEventListener('message', ({ data }) => data === 'chatting' && finish(true));
  channel.postMessage('who is chatting');
});

/** How many messages are unread, or 0 if the site does not say it in time. */
const countUnread = async () => {
  const stop = new AbortController();
  const timer = setTimeout(() => stop.abort(), patience);

  try {
    const { endpoint } = await self.registration.pushManager.getSubscription();
    const response = await fetch(new URL(values.get('site'), self.location.origin), {
      method: 'POST',
      credentials: 'omit',
      signal: stop.signal,
      body: new URLSearchParams({ action: 'count', endpoint }),
    });
    const { data } = await response.json();

    // com_ajax gives a list with the answer of each plugin.
    return Number((Array.isArray(data) ? data[0] : data).unread) || 0;
  } catch (e) {
    return 0;
  } finally {
    clearTimeout(timer);
  }
};

const show = async (unread = 0) => {
  const isMore = unread > 1 && values.has('titleMore');

  // Each message is a new notification, with its own tag. With the same tag, browsers and Windows can put it in the place of
  // the one before without showing it or playing a sound. The older ones go away, so that there is never a pile.
  const older = await self.registration.getNotifications();

  await self.registration.showNotification((values.get(isMore ? 'titleMore' : 'title') || '').replace('%d', unread), {
    body: values.get(isMore ? 'bodyMore' : 'body') || '',
    icon: values.get('icon') || undefined,
    tag: `uddeim-${Date.now()}`,
  });

  older.forEach((notification) => notification.close());
};

self.addEventListener('push', (event) => {
  event.waitUntil((async () => {
    if (await takeTest()) {
      try {
        await show();
        channel.postMessage('shown');
      } catch (e) {
        channel.postMessage('refused');
      }

      return;
    }

    // Somebody who has the chat window open sees the message there. Safari does not allow a signal without a notification.
    const isSafari = /^((?!chrome|chromium|android).)*safari/i.test(self.navigator.userAgent);
    const pages = isSafari ? [] : await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

    if (!pages.some((page) => page.focused && page.visibilityState === 'visible') || !await isInChat()) {
      await show(await countUnread());
    }
  })());
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const address = new URL(values.get('open') || '/', self.location.origin);

  if (address.origin === self.location.origin) {
    event.waitUntil(self.clients.openWindow(address.href));
  }
});
