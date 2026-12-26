<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.
// One message: sender or recipient, links, text and attachments.
// Values and what they contain: prepareItem() in components/com_uddeim/src/View/Message/HtmlView.php.
// All values are ready for output, do not escape them again.

defined('_JEXEC') or die;

/** @var \Uddeim\Component\Uddeim\Site\View\Message\HtmlView $this */

$item  = $this->item;
$image = fn (string $file, string $label): string
    => '<img src="' . $this->icon($file) . '" alt="' . $label . '" title="' . $label . '" />';

// Links to the message that this one answers and to the answers.
$related = [];
if ($item->original) {
    $related[] = $item->original->url
        ? '<a class="btn btn-sm btn-outline-info" href="' . $item->original->url . '">' . _UDDEIM_PMNAV_THISISARESPONSE . ' '
            . $image('envelope.gif', _UDDEIM_PMNAV_EXISTS) . '</a>'
        : $image('envelope_deleted.gif', _UDDEIM_PMNAV_DELETED);
}
foreach ($item->replies as $reply) {
    $related[] = '<a class="btn btn-sm btn-outline-secondary" href="' . $reply->url . '">' . _UDDEIM_PMNAV_THEREARERESPONSES . ' '
        . $image('envelope.gif', _UDDEIM_PMNAV_EXISTS) . '</a>' . ($reply->copy ? ' ' . _UDDEIM_PMNAV_COPY2ME : '');
}
?>
<div class="uddeim-messageheader">
    <table class="innermost">
        <tr>
            <?php if ($item->picture) : ?>
                <td valign="top" rowspan="2"><?php echo $item->picture; ?></td>
            <?php endif; ?>
            <td valign="top" width="99%"><div class="uddeim-messagefrom"><?php echo $item->user; ?><br /><?php echo $item->date; ?></div></td>
            <td valign="top"<?php echo $item->sent ? ' rowspan="2"' : ''; ?>>
                <?php if ($this->config->templatedir === 'modern') : ?>
                    <?php if ($item->actions) : ?>
                        <?php
                        $actions = $item->actions;
                        $forward = $actions['forward'] ?? null;
                        unset($actions['forward']);
                        if (isset($actions['delete'])) { $delete = $actions['delete']; unset($actions['delete']); $actions['delete'] = $delete; }
                        $icons = ['archive' => 'icon-archive', 'block' => 'icon-ban-circle', 'spam' => 'icon-flag', 'recall' => 'icon-undo', 'delete' => 'icon-trash'];
                        ?>
                        <div class="udde-modern-toolbar">
                            <?php if ($forward) : ?>
                                <a class="udde-modern-primary <?php echo $forward['class']; ?>" href="<?php echo $forward['url']; ?>"><span class="icon-share" aria-hidden="true"></span> <span><?php echo $forward['label']; ?></span></a>
                            <?php endif; ?>
                            <?php if ($actions) : ?>
                            <details class="udde-modern-actions">
                                <summary><span class="icon-ellipsis-h" aria-hidden="true"></span> <span class="udde-modern-actions-label"><?php echo \Joomla\CMS\Language\Text::_('COM_UDDEIM_MODERN_ACTIONS'); ?></span><span class="udde-modern-chevron" aria-hidden="true"></span></summary>
                                <div class="udde-modern-actions-menu">
                                    <?php foreach ($actions as $key => $action) : ?>
                                        <a class="<?php echo $action['class']; ?><?php echo $key === 'delete' ? ' udde-modern-delete' : ''; ?>" href="<?php echo $action['url']; ?>"><span class="<?php echo $icons[$key] ?? 'icon-ellipsis-h'; ?>" aria-hidden="true"></span> <span><?php echo $action['label']; ?></span></a>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else : ?>
                <span class="uddeim-clear">&nbsp;</span>
                <ul>
                    <?php foreach ($item->actions as $action) : ?>
                        <li class="<?php echo $action['class']; ?>"><a href="<?php echo $action['url']; ?>"><?php echo $action['label']; ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <td valign="bottom"><div class="uddeim-messagefrom"><?php echo $this->config->enablereply ? implode(' ', $related) : '&nbsp;'; ?></div></td>
            <?php if (!$item->sent) : ?>
                <td valign="bottom"><?php if ($item->reported) : ?><div class="uddeim-messagefrom-spam badge bg-success"><?php echo _UDDEIM_SPAMCONTROL_MARKED; ?></div>&nbsp;<?php endif; ?></td>
            <?php endif; ?>
        </tr>
    </table>
</div>
<div class="uddeim-messagebody"><?php echo $item->body; ?></div>
<?php echo $item->files; ?>
