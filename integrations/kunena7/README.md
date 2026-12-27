# uddeIM Modern for Kunena

A system plugin that shows the uddeIM inbox inside the Kunena forum. It is in development; there is no public release.

- **Kunena menu** (default): the item "Inbox" with the number of unread messages in the forum menu. It opens the inbox in place of the forum page.
- **Forum panel**: a collapsible panel above the forum page.

It uses no iframe and no window, needs no JavaScript, and does not change files of Joomla or Kunena.

## Requirements

| | |
| --- | --- |
| Joomla | 5.4.12 or later, or 6.x |
| PHP | 8.3 or later, because Kunena 7.1.3 needs it. Kunena 8 needs PHP 8.4 |
| Kunena | 7.1.3. Also works with 8.0 RC1 |
| uddeIM | A version with `getInboxSummary()` in the API |

## Settings

The plugin shows nothing until all of these are set:

1. Enable the plugin "System - uddeIM Modern for Kunena".
2. uddeIM settings: choose the template `modern`.
3. uddeIM settings: set "Other extensions may read messages" to "Only of the logged in user".
4. Disable the plugin "System - Page Cache". With it enabled, the inbox is not shown, so that a page of one user can never reach another.

Guests, blocked users and users who are locked or banned in uddeIM do not see the inbox. Faults are written to the uddeIM log.

## Two Forum links after a menu repair

"Restore Kunena Menu" in the Kunena tools (7.1.3) makes the forum menu again with new IDs. The older "Forum" link in the main menu is not updated and points to a menu item that no longer exists. On another day a second "Forum" link is added next to it.

Fix it in **Menus > Main Menu**: move the "Forum" link with the old target to the trash and publish the new one. This plugin does not use fixed menu item IDs.
