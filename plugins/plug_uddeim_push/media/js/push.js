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
  const patience = 20000;
  const storageKey = `uddeim.push.${options.worker}`;
  const isSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  // Only Safari on iPhone and iPad has this property. There, notifications work after the site is on the Home Screen.
  const isIos = 'standalone' in navigator;
  const setting = document.querySelector('[data-uddeim-push-setting]');
  const offers = [...document.querySelectorAll('[data-uddeim-push-offer]')];
  let isBusy = false;
  let tests = 0;

  // { user: whose notifications this browser gets, at: when the site last heard of it, hidden: users who do not want the button }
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

  const turnOn = async () => {
    // Ask first: Safari only allows the question directly after a click.
    if (await Notification.requestPermission() !== 'granted') {
      return '';
    }

    const registration = await waitUntilActive(await navigator.serviceWorker.register(getWorkerAddress(), { scope: getScope() }));
    const old = await registration.pushManager.getSubscription();

    if (old && !hasOurKey(old)) {
      await old.unsubscribe();
    }

    // Behind some firewalls, the browser keeps waiting for its push service.
    const subscription = await Promise.race([
      registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: decode(options.key) }),
      new Promise((resolve, reject) => setTimeout(() => reject(new Error('The push service does not answer')), patience)),
    ]);

    if (!await tell('on', subscription)) {
      await subscription.unsubscribe();

      return text.FAILED;
    }

    write({ user: options.user, at: Date.now() });

    return '';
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

  const test = async () => {
    const subscription = await getSubscription();

    if (!subscription) {
      return text.TEST_FAILED;
    }

    // The worker looks here, see worker.js.
    await (await caches.open('uddeim-push')).put(new URL('test', new URL(options.worker, window.location.origin)).href, new Response(String(Date.now())));
    setting.querySelector('[data-uddeim-push-state]').textContent = text.TEST_SENT;
    const stop = waitForTest();

    if (!await tell('test', subscription)) {
      stop();

      return text.TEST_FAILED;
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

  /** Someone on the site does not need the notification any more, and the site hears once a day that this browser is still there. */
  const refresh = async () => {
    if (!window.isSecureContext || !isSupported || Notification.permission !== 'granted') {
      return;
    }

    const subscription = await getSubscription();
    const { user, at = 0 } = read();

    if (!subscription || user !== options.user) {
      return;
    }

    (await (await getRegistration()).getNotifications()).forEach((notification) => notification.close());
    // The language of the user or the address of the site can be another one now.
    await navigator.serviceWorker.register(getWorkerAddress(), { scope: getScope() });

    if (Date.now() - at > day && await tell('on', subscription)) {
      write({ at: Date.now() });
    }
  };

  /** So that it is clear if the site or the device is the cause, when a notification does not come. */
  const showLast = async () => {
    const line = setting?.querySelector('[data-uddeim-push-last]');

    if (!line || await getState() !== 'ON') {
      return;
    }

    const last = await ask('last', await getSubscription());

    if (last?.known) {
      const time = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(last.at * 1000);
      line.textContent = last.at ? (last.accepted ? text.LAST_ACCEPTED : text.LAST_REFUSED).replace('%s', time) : text.LAST_NONE;
      line.hidden = false;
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

      if (data === 'who is chatting' && chat && !chat.hidden && document.hasFocus()) {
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
  listen('[data-uddeim-push-test]', () => run(test, text.TEST_FAILED));
  listen('[data-uddeim-push-hide]', () => {
    write({ hidden: [...new Set([...(read().hidden || []), options.user])] });
    show();
  });
  show().catch(() => {});
  refresh().then(showLast).catch(() => {});
})(document, Joomla);
