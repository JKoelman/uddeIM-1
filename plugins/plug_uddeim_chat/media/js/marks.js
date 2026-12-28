/**
 * uddeIM - GNU/GPLv3, see LICENSES folder.
 *
 * On the pages of uddeIM: an icon at each message that was written in the chat window.
 */
((document, Joomla) => {
  'use strict';

  const { ids, open, label } = Joomla.getOptions('plg_system_uddeim_chat.marks');
  const box = document.getElementById('uddeim');

  if (!box) {
    return;
  }

  const createIcon = () => {
    const icon = document.createElement('span');
    icon.className = 'uddeim-chat-mark';
    icon.title = label;
    icon.setAttribute('role', 'img');
    icon.setAttribute('aria-label', label);
    icon.style.cssText = 'display:inline-block;width:1em;height:1em;margin-inline-end:.3em;vertical-align:-.125em';
    icon.innerHTML = '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" style="display:block" aria-hidden="true"><path d="M12 4a8 8 0 0 1 0 16H4l1.8-3A8 8 0 0 1 12 4z"/></svg>';

    return icon;
  };

  const marked = new Set(ids);

  // The lists. Other links to a message, such as those of the actions, have only an icon or are not for reading.
  box.querySelectorAll('a[href*="messageid="]').forEach((link) => {
    const query = new URL(link.href).searchParams;
    const place = link.querySelector('.uim-text') || link;

    if (marked.has(Number(query.get('messageid'))) && /^show(out)?$/.test(query.get('task')) && place.textContent.trim()
      && link.matches('.uim-link, #uddeim-overview td > a') && !/^m\d+$/.test(link.closest('tr, li')?.id || '')) {
      place.prepend(createIcon());
    }
  });

  // A conversation, and the message that is open.
  ids.forEach((id) => {
    const message = document.getElementById(`m${id}`);
    const place = message && (message.querySelector('.uim-under .uim-date') || message.cells?.[3]);
    place?.prepend(createIcon());
  });

  if (marked.has(open)) {
    (box.querySelector('.uim-from .uim-date') || box.querySelector('.uddeim-messageheader .uddeim-messagefrom'))?.append(' ', createIcon());
  }
})(document, Joomla);
