# uddeIM Push (trial version)

A notification of the browser when there is a new message in uddeIM, on a phone or computer, also while the site is closed. It says "Name of the site: new private message", without the name of the sender and without the text.

## Installation

1. Install or update uddeIM. The plugin needs uddeIM 6.0 or later, and a site with https.
2. Install the plugin and enable "uddeIM Push". Leave the field "Access" on Public, otherwise there is no notification about messages of users or visitors who do not have that access.
3. Users turn on the notifications themselves, with the button at the module uddeIM Notifier or below their settings in uddeIM. The browser asks for permission. This is needed once for each browser.

## Good to know

- A click opens the message if exactly one is unread, otherwise the inbox. Users who are not logged in log in first.
- There is no notification while the user has the chat window open and in view, except in Safari. Each message gives a new notification, which takes the place of the one before.
- Below the settings of the user is when the last message was reported to this browser (not a test, and only after the first message), and if the push service accepted it. If it did and there was no notification, look at the device: the connection, battery saving, or the settings for notifications.
- If the push service does not know a browser any more, the site forgets it. The browser does not notice that, so a page of the site checks it about once an hour, and at the settings each time, and then subscribes again.
- If a test fails, the page shows a code: `unknown` (the site does not know this browser), `browser` (the browser has no subscription), `site` (the site did not answer properly), `0` (the push service did not answer the site), or the HTTP status of the push service, such as `403` or `410`. With `unknown`, 403, 404 and 410 the page first subscribes again and repeats the test.
- Chrome on Android checks the text of every notification on the phone, and can hide it with a warning about possible spam. The plugin has no influence on that decision. The notification has the name of the site, because vague texts are said to be hidden sooner. A user who sees the warning can choose to view the notification and always allow the site. With a language override of Joomla you can change `PLG_SYSTEM_UDDEIM_PUSH_TITLE` and `PLG_SYSTEM_UDDEIM_PUSH_BODY`.
- If a notification only appears in the notification center of Windows, without a banner or sound, look at the settings of Windows: **System > Notifications**, for the browser and for Do not disturb. On one Windows 11 computer this was seen with both Firefox and Chrome, also with the right settings. So Windows is the most likely cause.
- With **Also for notices** on No, there are no notifications for notices of extensions and for general messages.
- A message that waits for approval gives a notification after the approval.
- On an iPhone or iPad (iOS 16.4 or later), notifications only work after the user adds the site to the Home Screen and opens it there. With **iPhone and iPad: site as an app**, the plugin adds what is needed for this, if your template has no web app manifest.
- The signal goes through the service of the maker of the browser: Google, Mozilla, Microsoft or Apple. It is empty, so they do not get the name of a user or the text of a message. They can see that your site sends a signal to a browser, and when. The site needs no account there. The server must be able to reach them over https.
- The plugin sends the signals after the page is finished. On servers without PHP-FPM or LiteSpeed, the sender can wait a moment. For a message to very many users there is a limit of about 20 seconds, so the last ones can be without a notification.
- The addresses of the browsers are in the table `#__uddeim_push`, at most 10 for each user. An address is removed when the user turns off the notifications, when the push service says that it is no longer in use, and when the user is deleted or the data is removed with a privacy request. The key of the site is in `#__uddeim_push_key`. Uninstalling removes both tables. After that, users have to turn on the notifications again.
- If something goes wrong while sending, the reason is in `uddeim.errors.php` in the log folder of Joomla.
