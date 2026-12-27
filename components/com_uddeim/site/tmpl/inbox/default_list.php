<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.
// The inbox: the list of messages.
// Values and what they contain: components/com_uddeim/src/View/MessageListHtmlView.php
// and, for one message, prepareItem() in components/com_uddeim/src/View/Inbox/HtmlView.php.
// All values are ready for output, do not escape them again.
// Keep the name of the form and of the checkboxes, the delete action needs them.

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;

/** @var \Uddeim\Component\Uddeim\Site\View\Inbox\HtmlView $this */

// No white space between the links in one cell: some uddeIM styles hide the line breaks between them.
$image = fn (string $file, string $label): string
    => '<img src="' . $this->icon($file) . '" alt="' . $label . '" title="' . $label . '" border="0" />';

$actionLink = fn (array $action): string => '<a href="' . $action['url'] . '">' . ($this->config->actionicons
    ? '<img src="' . $this->icon($action['icon']) . '" alt="' . $action['label'] . '" title="' . $action['label'] . '" />'
    : $action['label']) . '</a>';

$sortLink = fn (string $column): string => !isset($this->sortLinks[$column]) ? '' : '&nbsp;<a href="'
    . $this->sortLinks[$column]['url'] . '">' . $image($this->sortLinks[$column]['icon'], $this->sortLinks[$column]['label']) . '</a>';
?>
<form method="post" name="messages" action="<?php echo $this->formAction; ?>">
<?php echo HTMLHelper::_('form.token'); ?>
<div id="uddeim-overview">
<?php if ($this->config->templatedir === 'modern') : ?>
<div class="udde-modern-compact-list">
    <div class="udde-modern-list-controls"><label><input type="checkbox" name="arcmes[]" value="" onclick="wiglwogl(this);" /> <?php echo _UDDEIM_CHECKALL; ?></label>
    <span><?php echo _UDDEIM_FROM_IN . $sortLink('user'); ?> · <?php echo _UDDEIM_DATE . $sortLink('date'); ?></span></div>
    <?php foreach ($this->items as $item) : ?>
    <article class="udde-modern-list-item<?php echo $item->unread ? ' udde-modern-unread' : ''; ?>">
        <input type="checkbox" name="arcmes[]" value="<?php echo $item->id; ?>" aria-label="<?php echo _UDDEIM_MESSAGE . ' ' . $item->id; ?>" />
        <div class="udde-modern-list-content">
            <div class="udde-modern-list-sender udde-modern-sender-name"><?php if (stripos($item->user, 'uddeim-tn') === false) : ?><span class="udde-modern-sender-avatar" aria-hidden="true"><?php echo $item->picture ?: htmlspecialchars(mb_strtoupper(mb_substr(trim(html_entity_decode(strip_tags($item->user), ENT_QUOTES, 'UTF-8')), 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span><?php endif; ?><span><?php echo $item->user; ?></span></div>
            <a class="udde-modern-list-preview" href="<?php echo $item->url; ?>"><?php echo $item->text; ?></a>
            <div class="udde-modern-list-meta"><?php echo $item->date; ?> <?php echo $item->readStatus . ($item->attachments ? $image('attachment.gif', _UDDEIM_ATTACHMENT) : '') . $item->flagStatus; ?></div>
            <details class="udde-modern-list-actions"><summary><span class="icon-ellipsis-h" aria-hidden="true"></span> <?php echo \Joomla\CMS\Language\Text::_('COM_UDDEIM_MODERN_ACTIONS'); ?></summary><div class="udde-modern-list-menu">
            <?php foreach ($item->actions as $key => $action) : ?>
                <a href="<?php echo $action['url']; ?>"<?php if ($key === 'delete') : ?> class="udde-modern-delete"<?php endif; ?>><span aria-hidden="true" class="<?php echo ['forward' => 'icon-share', 'archive' => 'icon-archive', 'delete' => 'icon-trash'][$key] ?? 'icon-ellipsis-h'; ?>"></span><span><?php echo $action['label']; ?></span></a>
            <?php endforeach; ?>
            </div></details>
        </div>
    </article>
    <?php endforeach; ?>
    <?php if ($this->config->bottomlineicons) : ?>
        <a href="#" onclick="inboxDelete('<?php echo $this->deleteUrl; ?>'); return false;"><?php echo _UDDEIM_TRASHCHECKED; ?></a>
    <?php endif; ?>
</div>
<?php else : ?>
<table cellpadding="7" width="100%">
    <tr>
        <th style="text-align:center;" class="sectiontableheader"><input type="checkbox" name="arcmes[]" value="" onclick="wiglwogl(this);" title="<?php echo _UDDEIM_CHECKALL; ?>" aria-label="<?php echo _UDDEIM_CHECKALL; ?>" /></th>
        <th class="sectiontableheader">&nbsp;</th>
        <th class="sectiontableheader"><?php echo _UDDEIM_FROM_IN . $sortLink('user'); ?></th>
        <th class="sectiontableheader"><?php echo _UDDEIM_MESSAGE; ?></th>
        <th class="sectiontableheader"><?php echo _UDDEIM_DATE . $sortLink('date'); ?></th>
        <th class="sectiontableheader"><span class="visually-hidden"><?php echo \Joomla\CMS\Language\Text::_('COM_UDDEIM_MODERN_ACTIONS'); ?></span></th>
    </tr>
    <?php foreach ($this->items as $i => $item) : ?>
        <tr class="sectiontableentry<?php echo $i % 2 + 1; ?>">
            <td style="width:32px; text-align:center; vertical-align:middle"><input type="checkbox" name="arcmes[]" value="<?php echo $item->id; ?>" aria-label="<?php echo _UDDEIM_MESSAGE . ' ' . $item->id; ?>" /></td>
            <td style="width:32px; text-align:center; vertical-align:middle"><?php echo $item->readStatus . ($item->attachments ? '<br />' . $image('attachment.gif', _UDDEIM_ATTACHMENT) : '') . $item->flagStatus; ?></td>
            <td <?php echo $item->userStyle; ?>><?php echo $item->user; ?></td>
            <td><a href="<?php echo $item->url; ?>"><?php echo $item->text; ?></a></td>
            <td><?php echo $item->date; ?></td>
            <td <?php echo $this->config->actionicons ? 'style="width:32px; text-align:center; vertical-align:middle"' : 'class="pathway"'; ?>><?php echo implode('<br />', array_map($actionLink, $item->actions)); ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if ($this->config->bottomlineicons) : ?>
        <tr>
            <th style="text-align:center;" class="sectiontablefooter"><a href="#" onclick="inboxDelete('<?php echo $this->deleteUrl; ?>'); return false;"><img src="<?php echo $this->icon('trash.gif'); ?>" alt="<?php echo _UDDEIM_TRASHCHECKED; ?>" title="<?php echo _UDDEIM_TRASHCHECKED; ?>" /></a></th>
            <?php echo str_repeat('<th class="sectiontablefooter">&nbsp;</th>', 5); ?>
        </tr>
    <?php endif; ?>
</table>
<?php endif; ?>
</div>
</form>
