<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * @var \Joomla\Registry\Registry $params
 * @var object  $module
 * @var ?object $me          name, picture, url (empty without a profile page)
 * @var ?object $messages    see Conversations::get()
 * @var ?object $forum       see Forum::getNewReplies()
 * @var ?object $connections see Connections::get()
 */

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
// Joomla ends this text with a full stop.
$ago    = static fn (int $time): string => rtrim(HTMLHelper::_('date.relative', Factory::getDate($time)->toSql(), null, null, Text::_('DATE_FORMAT_LC4')), '.');
$avatar = static fn (string $name, string $picture): string => '<span class="uddeim-community-avatar" aria-hidden="true">'
    . ($picture === '' ? $escape(mb_strtoupper(mb_substr($name, 0, 1))) : '<img src="' . $escape($picture) . '" alt="" loading="lazy">') . '</span>';

// The headings in this module are one level below its title.
$level   = (int) substr((string) $params->get('header_tag', 'h3'), 1) ?: 3;
$heading = 'h' . min(6, $module->showtitle ? $level + 1 : $level);
?>
<div class="uddeim-community"><div class="uddeim-community-body">
    <?php if ($me) : ?>
        <p class="uddeim-community-me">
            <?php echo $avatar($me->name, $me->picture); ?>
            <?php if ($me->url !== '') : ?>
                <a href="<?php echo $escape($me->url); ?>"><strong><?php echo $escape($me->name); ?></strong> <span><?php echo Text::_('MOD_UDDEIM_COMMUNITY_PROFILE'); ?></span></a>
            <?php else : ?>
                <strong><?php echo $escape($me->name); ?></strong>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if ($messages) : ?>
        <div class="uddeim-community-part">
            <<?php echo $heading; ?> class="uddeim-community-title">
                <a href="<?php echo $escape($messages->inbox); ?>"><?php echo Text::_('MOD_UDDEIM_COMMUNITY_MESSAGES'); ?><?php if ($messages->unread) : ?>
                    <span class="uddeim-community-new"><?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_UNREAD', $messages->unread); ?></span><?php endif; ?></a>
            </<?php echo $heading; ?>>
            <?php if ($messages->items) : ?>
                <ul class="uddeim-community-list">
                    <?php foreach ($messages->items as $item) : ?>
                        <li>
                            <a class="uddeim-community-row<?php echo $item->unread ? ' uddeim-community-unread' : ''; ?>" href="<?php echo $escape($item->url); ?>">
                                <?php echo $avatar($item->name, $item->picture); ?>
                                <span class="uddeim-community-text">
                                    <strong><?php echo $escape($item->name); ?></strong>
                                    <?php if ($item->unread) : ?><span class="visually-hidden">(<?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_UNREAD', $item->unread); ?>)</span><?php endif; ?>
                                    <?php if ($item->text !== '') : ?>
                                        <span class="uddeim-community-line"><?php echo $item->mine ? Text::_('MOD_UDDEIM_COMMUNITY_YOU') . ' ' : '', $escape($item->text); ?></span>
                                    <?php endif; ?>
                                    <small><?php echo $ago($item->date); ?></small>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <a class="uddeim-community-compose" href="<?php echo $escape($messages->compose); ?>"><?php echo Text::_('MOD_UDDEIM_COMMUNITY_COMPOSE'); ?></a>
        </div>
    <?php endif; ?>

    <?php if ($forum) : ?>
        <div class="uddeim-community-part">
            <<?php echo $heading; ?> class="uddeim-community-title"><?php echo Text::_('MOD_UDDEIM_COMMUNITY_FORUM'); ?></<?php echo $heading; ?>>
            <?php if ($forum->items) : ?>
                <ul class="uddeim-community-list">
                    <?php foreach ($forum->items as $item) : ?>
                        <li>
                            <a class="uddeim-community-row" href="<?php echo $escape($item->url); ?>">
                                <span class="uddeim-community-text">
                                    <strong><?php echo $escape($item->title); ?></strong>
                                    <span class="uddeim-community-line"><?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_REPLIES', $item->count, $escape($item->name)); ?></span>
                                    <small><?php echo $ago($item->date); ?></small>
                                </span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($forum->total > count($forum->items)) : ?>
                    <p class="uddeim-community-quiet"><a href="<?php echo $escape($forum->url); ?>"><?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_MORE_TOPICS', $forum->total - count($forum->items)); ?></a></p>
                <?php endif; ?>
            <?php else : ?>
                <p class="uddeim-community-quiet"><?php echo Text::_('MOD_UDDEIM_COMMUNITY_NO_REPLIES'); ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($connections) : ?>
        <div class="uddeim-community-part">
            <<?php echo $heading; ?> class="uddeim-community-title">
                <a href="<?php echo $escape($connections->url); ?>"><?php echo Text::_('MOD_UDDEIM_COMMUNITY_CONNECTIONS'); ?><?php if ($connections->total) : ?>
                    <span class="uddeim-community-total"><?php echo $connections->total; ?></span><?php endif; ?></a>
            </<?php echo $heading; ?>>
            <?php if ($connections->requests) : ?>
                <a class="uddeim-community-requests" href="<?php echo $escape($connections->url); ?>">
                    <strong><?php echo Text::plural('MOD_UDDEIM_COMMUNITY_N_REQUESTS', $connections->requests); ?></strong>
                    <span><?php echo $escape(implode(', ', $connections->names)), $connections->requests > count($connections->names) ? ', …' : ''; ?></span>
                </a>
            <?php endif; ?>
            <?php if ($connections->items) : ?>
                <ul class="uddeim-community-list">
                    <?php foreach ($connections->items as $item) : ?>
                        <li class="uddeim-community-person">
                            <a class="uddeim-community-row" href="<?php echo $escape($item->url); ?>">
                                <?php echo $avatar($item->name, $item->picture); ?>
                                <span class="uddeim-community-text"><strong><?php echo $escape($item->name); ?></strong></span>
                            </a>
                            <?php if ($item->compose !== '') : ?>
                                <a class="uddeim-community-write" rel="nofollow" href="<?php echo $escape($item->compose); ?>"<?php echo $item->quick, $item->quick === '' ? '' : ' data-uddeim-quick-place=".uddeim-community-person"'; ?>
                                    title="<?php echo $label = $escape(Text::sprintf('MOD_UDDEIM_COMMUNITY_WRITE', $item->name)); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/></svg><span class="visually-hidden"><?php echo $label; ?></span></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div></div>
