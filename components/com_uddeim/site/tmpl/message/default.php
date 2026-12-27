<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.
// One message: everything around the message itself, which is in default_message.php.
// Values and what they contain: components/com_uddeim/src/View/Message/HtmlView.php.
// All values are ready for output, do not escape them again.

defined('_JEXEC') or die;

/** @var \Uddeim\Component\Uddeim\Site\View\Message\HtmlView $this */
?>
<?php echo $this->menu; ?>
<?php
$summary = $this->inboxSummary;
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
?>
<?php if ($summary !== null) : ?>
<div class="udde-modern-workspace">
    <nav class="udde-modern-inbox-pane" aria-label="<?php echo $escape(_UDDEIM_INBOX); ?>">
        <h2><a href="<?php echo $summary['inboxUrl']; ?>"><?php echo $escape(_UDDEIM_INBOX); ?></a></h2>
        <ul>
        <?php foreach ($summary['items'] as $entry) : ?>
            <li><a href="<?php echo $entry['url']; ?>"<?php if ((int) $entry['id'] === (int) $this->item->id) : ?> aria-current="page"<?php endif; ?><?php if ($entry['unread']) : ?> class="udde-modern-unread"<?php endif; ?>>
                <span class="udde-modern-sender-avatar" aria-hidden="true"><?php if ($entry['picture']) : ?><?php echo $entry['picture']; ?><?php else : ?><?php echo $escape(mb_strtoupper(mb_substr(trim(strip_tags($entry['sender'])), 0, 1, 'UTF-8'), 'UTF-8')); ?><?php endif; ?></span>
                <span class="udde-modern-sender-meta">
                    <span class="udde-modern-sender-name"><?php echo $escape($entry['sender']); ?></span>
                    <span class="udde-modern-sender-preview"><?php echo $entry['preview']; ?></span>
                    <span class="udde-modern-sender-date"><?php echo $escape($entry['date']); ?></span>
                </span>
                <?php if ($entry['unread']) : ?><span class="udde-modern-unread-dot" aria-hidden="true"></span><span class="visually-hidden"><?php echo $escape(_UDDEIM_STATUS_UNREAD); ?></span><?php endif; ?>
            </a></li>
        <?php endforeach; ?>
        </ul>
    </nav>
    <div class="udde-modern-detail-pane">
<?php endif; ?>
<div id="uddeim-m">
<?php if ($this->item) : ?>
    <?php echo $this->loadTemplate('message'); ?>
<?php endif; ?>
<?php if ($this->limitWarning) : ?>
    <div id="uddeim-bottomlines"><span class="uddeim-warning"><?php echo $this->limitWarning; ?></span></div>
<?php endif; ?>
<?php echo $this->form; ?>
<?php if ($this->noReply) : ?>
    <div id="uddeim-bottomlines"><?php echo $this->noReply; ?></div>
<?php endif; ?>
<?php if ($this->recallUrl) : ?>
    <div id="uddeim-bottomlines"><a href="<?php echo $this->recallUrl; ?>"><?php echo _UDDEIM_RECALLTHISMESSAGE; ?></a></div>
<?php endif; ?>
</div>
<?php if ($summary !== null) : ?></div></div><?php endif; ?>
<div id="uddeim-bottomborder"><?php echo $this->footer; ?></div>
