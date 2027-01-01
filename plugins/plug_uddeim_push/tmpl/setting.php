<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.
// The notifications of this browser, below the settings of uddeIM. The script fills in the state.
// A template can replace this file with html/plg_system_uddeim_push/setting.php

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

?>
<section class="uddeim-push-setting mt-4" data-uddeim-push-setting>
	<h3><?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_SETTING'); ?></h3>
	<p><?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_SETTING_DESC'); ?></p>
	<p data-uddeim-push-state role="status"></p>
	<p class="small" data-uddeim-push-last hidden></p>
	<button type="button" class="btn btn-primary" data-uddeim-push-on hidden><?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_TURN_ON'); ?></button>
	<button type="button" class="btn btn-secondary" data-uddeim-push-test hidden><?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_TEST'); ?></button>
	<button type="button" class="btn btn-secondary" data-uddeim-push-off hidden><?php echo Text::_('PLG_SYSTEM_UDDEIM_PUSH_TURN_OFF'); ?></button>
</section>
