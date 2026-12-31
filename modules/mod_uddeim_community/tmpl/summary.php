<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * One row with only the numbers, for example above the content.
 *
 * @var ?object $me          name, picture, url (empty without a profile page)
 * @var ?object $messages    see Conversations::get()
 * @var ?object $forum       see Forum::getNewReplies()
 * @var ?object $connections see Connections::get()
 */

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$items  = [];

if ($messages) {
    $items[] = ['MOD_UDDEIM_COMMUNITY_MESSAGES', $messages->unread, $messages->inbox];
}

if ($forum) {
    // With one topic, go to the new reply at once.
    $items[] = ['MOD_UDDEIM_COMMUNITY_FORUM_SHORT', $forum->total, $forum->total === 1 && $forum->items ? $forum->items[0]->url : $forum->url];
}

if ($connections) {
    $items[] = ['MOD_UDDEIM_COMMUNITY_CONNECTIONS', $connections->requests, $connections->url];
}
?>
<div class="uddeim-community"><div class="uddeim-community-summary">
    <?php if ($me) : ?>
        <?php $tag = $me->url === '' ? 'span' : 'a'; ?>
        <<?php echo $tag; ?> class="uddeim-community-self"<?php echo $me->url === '' ? '' : ' href="' . $escape($me->url) . '"'; ?>>
            <span class="uddeim-community-avatar" aria-hidden="true"><?php if ($me->picture === '') : ?><?php echo $escape(mb_strtoupper(mb_substr($me->name, 0, 1))); ?><?php else : ?><img src="<?php echo $escape($me->picture); ?>" alt="" loading="lazy"><?php endif; ?></span>
            <strong><?php echo $escape($me->name); ?></strong>
            <?php if ($me->url !== '') : ?><span class="visually-hidden">(<?php echo Text::_('MOD_UDDEIM_COMMUNITY_PROFILE'); ?>)</span><?php endif; ?>
        </<?php echo $tag; ?>>
    <?php endif; ?>
    <ul class="uddeim-community-numbers">
        <?php foreach ($items as [$label, $number, $url]) : ?>
            <li>
                <a href="<?php echo $escape($url); ?>"<?php echo $number ? ' class="uddeim-community-some"' : ''; ?>>
                    <span><?php echo Text::_($label); ?></span>
                    <?php if ($number) : ?><span class="uddeim-community-new"><?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_UNREAD', $number); ?></span><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div></div>
