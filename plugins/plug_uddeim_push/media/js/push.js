// uddeIM - GNU/GPLv3, see LICENSES folder.
// Turns the notifications of this browser on and off.
((document, Joomla) => {
  'use strict';

  const options = Joomla.getOptions('plg_system_uddeim_push');

  if (!options) {
    return;
  }

  const { text } = options;
  const day = 86400000;
  const hour = 3600000;
  const patience = 20000;
  const storageKey = `uddeim.push.${options.worker}`;
  const isSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  // Only Safari on iPhone and iPad has this property. There, notifications work after the site is on the Home Screen.
  const isIos = 'standalone' in navigator;
  const setting = document.querySelector('[data-uddeim-push-setting]');
  const offers = [...document.querySelectorAll('[data-uddeim-push-offer]')];
  let isBusy = false;
  let tests = 0;

  // { user: whose notifications this browser gets, at: when the site last heard of it, checked: when the page last asked if the site knows it, hidden: users who do not want the button }
  const read = () => {
    try {
      return JSON.parse(localStorage.getItem(storageKey)) || {};
    } catch (e) {
      return {};
    }
  };

  const write = (values) => {
    try {
      localStorage.setItem(storageKey, JSON.stringify({ ...read(), ...values }));
    } catch (e) {
      // Without storage, the user can still turn the notifications on, but the page does not remember for whom.
    }
  };

  const ask = async (action, subscription) => {
    const response = await fetch(options.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-CSRF-Token': Joomla.getOptions('csrf.token', ''), Accept: 'application/json' },
      body: new URLSearchParams({ action, endpoint: subscription.endpoint }),
    });
    const answer = response.ok ? (await response.json()).data : null;

    // com_ajax gives a list with the answer of each plugin.
    return Array.isArray(answer) ? answer[0] : answer;
  };

  const tell = async (action, subscription) => Boolean((await ask(action, subscription))?.done);

  const decode = (key) => Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), (character) => character.charCodeAt(0));

  /** After a new installation of the plugin, the site has another key and the old subscription is of no use. */
  const hasOurKey = (subscription) => {
    const key = subscription.options?.applicationServerKey;

    return !key || String(new Uint8Array(key)) === String(decode(options.key));
  };

  const getWorkerAddress = () => {
    const address = new URL(options.worker, window.location.origin);
    // With another version, the browser takes the new worker at once. Otherwise that can take a day.
    address.search = new URLSearchParams({ version: options.version, title: text.TITLE, body: text.BODY, icon: options.icon, open: options.open });

    return address.href;
  };

  const getScope = () => new URL('./', new URL(options.worker, window.location.origin)).pathname;

  const getRegistration = async () => {
    const registration = await navigator.serviceWorker.getRegistration(getScope());

    return registration && new URL(registration.scope).pathname === getScope() ? registration : null;
  };

  const getSubscription = async () => {
    const subscription = await (await getRegistration())?.pushManager.getSubscription();

    return subscription && hasOurKey(subscription) ? subscription : null;
  };

  /** A worker that is just registered is not active yet, and subscribing needs an active one. */
  const waitUntilActive = (registration) => new Promise((resolve, reject) => {
    const worker = registration.active || registration.waiting || registration.installing;
    const check = () => {
      if (worker.state === 'activated') {
        resolve(registration);
      } else if (worker.state === 'redundant') {
        reject(new Error('The worker was not installed'));
      }
    };

    worker.addEventListener('statechange', check);
    check();
  });

  const getState = async () => {
    if (!window.isSecureContext) {
      return 'INSECURE';
    }

    if (!isSupported) {
      return isIos && !navigator.standalone ? 'IPHONE' : 'UNSUPPORTED';
    }

    if (Notification.permission === 'denied') {
      return 'DENIED';
    }

    if (Notification.permission === 'granted' && await getSubscription()) {
      const { user } = read();

      return user === options.user || user === undefined ? 'ON' : 'OTHER';
    }

    return 'OFF';
  };

  const show = async (message = '') => {
    const state = await getState();
    const canTurnOn = ['OFF', 'OTHER'].includes(state);

    if (setting) {
      setting.querySelector('[data-uddeim-push-state]').textContent = message || text[state];
      setting.querySelector('[data-uddeim-push-on]').hidden = !canTurnOn;
      setting.querySelector('[data-uddeim-push-off]').hidden = state !== 'ON';
      setting.querySelector('[data-uddeim-push-test]').hidden = state !== 'ON';
    }

    offers.forEach((offer) => {
      offer.hidden = !canTurnOn || (read().hidden || []).includes(options.user);
    });
  };

  /** @return {Promise<boolean>} false if the site does not accept the address of this browser */
  const subscribe = async (isNew = false) => {
    const registration = await waitUntilActive(await navigator.serviceWorker.register(getWorkerAddress(), { scope: getScope() }));
    const old = await registration.pushManager.getSubscription();

    if (old && (isNew || !hasOurKey(old))) {
      await old.unsubscribe();
    }

    // Behind some firewalls, the browser keeps waiting for its push service.
    const subscription = await Promise.race([
      registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: decode(options.key) }),
      new Promise((resolve, reject) => setTimeout(() => reject(new Error('The push service does not answer')), patience)),
    ]);

    let isKnown = false;

    try {
      isKnown = await tell('on', subscription);
    } finally {
      // Otherwise the page says that the notifications are on, and the site does not know this browser.
      if (!isKnown) {
        await subscription.unsubscribe();
      }
    }

    if (!isKnown) {
      return false;
    }

    write({ user: options.user, at: Date.now() });

    return true;
  };

  const turnOn = async () => {
    // Ask first: Safari only allows the question directly after a click.
    if (await Notification.requestPermission() !== 'granted') {
      return '';
    }

    return await subscribe() ? '' : text.FAILED;
  };

  const turnOff = async () => {
    const subscription = await getSubscription();

    if (subscription) {
      await tell('off', subscription).catch(() => {});
      await subscription.unsubscribe();
    }

    write({ user: undefined });

    return '';
  };

  /** The worker tells if the test arrived in this browser. If the user then sees nothing, the device hides it. */
  const waitForTest = () => {
    const channel = new BroadcastChannel('uddeim-push');
    const number = ++tests;
    const finish = (message) => {
      clearTimeout(timer);
      channel.close();

      if (number === tests) {
        setting.querySelector('[data-uddeim-push-state]').textContent = message;
      }
    };
    const timer = setTimeout(() => {
      // It can still arrive, so keep listening.
      if (number === tests) {
        setting.querySelector('[data-uddeim-push-state]').textContent = text.TEST_LATE;
      }
    }, patience);

    channel.addEventListener('message', ({ data }) => {
      if (['shown', 'refused'].includes(data)) {
        finish(data === 'shown' ? text.TEST_SHOWN : text.DENIED);
      }
    });

    return () => {
      clearTimeout(timer);
      channel.close();
    };
  };

  const getFailure = (reason) => text.TEST_FAILED.replace('%s', reason);

  const test = async (isAgain = false) => {
    const subscription = await getSubscription();

    if (!subscription) {
      return getFailure('browser');
    }

    // The worker looks here, see worker.js.
    await (await caches.open('uddeim-push')).put(new URL('test', new URL(options.worker, window.location.origin)).href, new Response(String(Date.now())));
    setting.querySelector('[data-uddeim-push-state]').textContent = text.TEST_SENT;
    const stop = waitForTest();

    const answer = await ask('test', subscription).catch(() => null);

    if (!answer?.done) {
      stop();
      const reason = answer?.reason ?? 'site';

      if (reason === 'login') {
        return text.TEST_LOGIN;
      }

      // The site or the push service does not know this browser any more, or not with this key. Then a new address helps.
      if (!isAgain && ['unknown', '403', '404', '410'].includes(reason) && await subscribe(true).catch(() => false)) {
        return test(true);
      }

      return getFailure(reason);
    }

    // The next text comes from the worker, maybe already.
    return null;
  };

  /** One at a time, so that a double click does nothing twice. */
  const run = async (action, failure) => {
    if (isBusy) {
      return;
    }

    isBusy = true;
    let message;

    try {
      message = await action();
    } catch (e) {
      message = failure;
    }

    isBusy = false;

    if (message === null) {
      return;
    }

    tests++;
    await show(message);

    // At the notifier there is no line for a message.
    if (message && !setting) {
      Joomla.renderMessages?.({ warning: [message] });
    }
  };

  const showLast = (last) => {
    const line = setting?.querySelector('[data-uddeim-push-last]');

    // Without a real message yet there is nothing to tell. A line about that seems to contradict a test that arrived.
    if (line && last?.known && last.at) {
      const time = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(last.at * 1000);
      line.textContent = (last.accepted ? text.LAST_ACCEPTED : text.LAST_REFUSED).replace('%s', time);
      line.hidden = false;
    }
  };

  /**
   * Someone on the site does not need the notification any more, and the site hears once a day that this browser is still there.
   * The site forgets an address that the push service does not know any more, but the browser does not notice that. Then it needs
   * a new one. At the settings, the answer of the site also shows if the site or the device is the cause when nothing comes.
   */
  const refresh = async () => {
    if (!window.isSecureContext || !isSupported || Notification.permission !== 'granted') {
      return;
    }

    const subscription = await getSubscription();
    const { user, checked = 0 } = read();

    if (!subscription || user !== options.user) {
      return;
    }

    (await (await getRegistration()).getNotifications()).forEach((notification) => notification.close());
    // The language of the user or the address of the site can be another one now.
    await navigator.serviceWorker.register(getWorkerAddress(), { scope: getScope() });

    if (setting || Date.now() - checked > hour) {
      let last = await ask('last', subscription);

      if (!last?.checked) {
        return;
      }

      write({ checked: Date.now() });

      if (!last.known && !isBusy) {
        isBusy = true;

        try {
          last = await subscribe(true) ? await ask('last', await getSubscription()) : null;
        } finally {
          isBusy = false;
          await show();
        }
      }

      showLast(last);
    }

    if (Date.now() - (read().at || 0) > day && await tell('on', await getSubscription())) {
      write({ at: Date.now() });
    }
  };

  /** The worker asks this when a message arrives. */
  const answerWorker = () => {
    if (!isSupported || !window.BroadcastChannel) {
      return;
    }

    const channel = new BroadcastChannel('uddeim-push');
    channel.addEventListener('message', ({ data }) => {
      const chat = document.getElementById('uddeim-chat-panel');

      // On a phone, a page can keep the focus after the user went to the home screen, so it must be in view too.
      if (data === 'who is chatting' && chat && !chat.hidden && document.visibilityState === 'visible' && document.hasFocus()) {
        channel.postMessage('chatting');
      }
    });
  };

  const addManifest = () => {
    if (!isIos || !options.manifest || document.querySelector('link[rel~="manifest"]')) {
      return;
    }

    const link = document.createElement('link');
    link.rel = 'manifest';
    link.href = options.manifest;
    document.head.append(link);
  };

  const listen = (selector, action) => document.querySelectorAll(selector).forEach((node) => node.addEventListener('click', action));

  addManifest();
  answerWorker();
  listen('[data-uddeim-push-on]', () => run(turnOn, text.FAILED));
  listen('[data-uddeim-push-off]', () => run(turnOff, text.FAILED));
  listen('[data-uddeim-push-test]', () => run(() => test(), getFailure('browser')));
  listen('[data-uddeim-push-hide]', () => {
    write({ hidden: [...new Set([...(read().hidden || []), options.user])] });
    show();
  });
  show().catch(() => {});
  refresh().catch(() => {});
})(document, Joomla);
