<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.
// The button at the notifier. It is hidden until the script finds out that this browser can use it.
// A template can replace this file with html/plg_system_uddeim_push/button.php

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<div class="uddeim-push-offer" data-uddeim-push-offer hidden>
	<button type="button" class="uddeim-push-offer-on" data-uddeim-push-on>
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
		<?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_TURN_ON'); ?>
	</button>
	<button type="button" class="uddeim-push-offer-hide" data-uddeim-push-hide aria-label="<?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_HIDE'); ?>" title="<?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_HIDE'); ?>">×</button>
</div>
