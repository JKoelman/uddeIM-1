<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Module\Community\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

/** The private messages of one user: the number of unread messages, and the newest conversations with other users. */
final class Conversations
{
    private const TEXT_LENGTH = 70;

    /** Messages with a password, see the setting "Encryption" of uddeIM */
    private const WITH_PASSWORD = [2, 4];

    public function __construct(private DatabaseInterface $db, private \uddeIMAPI $api, private int $userId, private Pictures $pictures)
    {
    }

    /**
     * @return ?object unread, inbox, compose (addresses) and items: name, picture, text ('' without text), date (Unix time),
     *                 unread, mine (the user wrote the newest message), url. null when the user cannot use the mailbox.
     */
    public function get(int $limit, bool $withText): ?object
    {
        $config = $this->api->getConfiguration();

        if (\uddeIMisKeptOut($this->userId, $config)) {
            return null;
        }

        return (object) [
            // The same number as in the menu of uddeIM: outside the forum, its notices can be left out.
            'unread'  => (int) \uddeIMgetInboxCount($this->userId, 0, 1, 0, null, \uddeIMgetInboxKind()),
            'inbox'   => $this->api->getLinkToBox('inbox', 2),
            'compose' => $this->api->getLinkToBox('compose', 2),
            'items'   => $limit > 0 && $this->api->canReadMessages($this->userId) ? $this->getItems($limit, $withText, $config) : [],
        ];
    }

    private function getItems(int $limit, bool $withText, object $config): array
    {
        $rows  = $this->findNewest($limit);
        $items = [];
        $this->pictures->prepare(array_column($rows, 'partner'));

        foreach ($rows as $row) {
            $message = $this->api->getMessage($this->userId, (int) $row->id);

            if (!$message) {
                continue;
            }

            $mine    = $message->fromid === $this->userId;
            $items[] = (object) [
                'name'    => (string) ($mine ? $message->toname : $message->fromname),
                'picture' => $this->pictures->get((int) $row->partner),
                'text'    => $withText ? $this->shorten($message) : '',
                'date'    => $message->date,
                'unread'  => (int) $row->unread,
                'mine'    => $mine,
                'url'     => $this->getUrl($row, $mine, $config),
            ];
        }

        return $items;
    }

    /**
     * System messages and messages of visitors belong to no conversation. They only count as unread messages.
     *
     * @return object[] partner, id (newest message), unread
     */
    private function findNewest(int $limit): array
    {
        $table = $this->db->quoteName('#__uddeim', 'a');
        $query = 'SELECT partner, MAX(id) AS id, SUM(unread) AS unread FROM ('
            . 'SELECT a.fromid AS partner, a.id, CASE WHEN a.toread = 0 THEN 1 ELSE 0 END AS unread FROM ' . $table
            . ' WHERE a.toid = ' . $this->userId . ' AND a.fromid > 0 AND a.fromid <> ' . $this->userId
            . ' AND a.totrash = 0 AND a.archived = 0 AND a.' . $this->db->quoteName('delayed') . ' = 0 AND a.systemflag = 0' . \uddeIMnotExpired('a.')
            . ' UNION ALL SELECT a.toid AS partner, a.id, 0 AS unread FROM ' . $table
            . ' WHERE a.fromid = ' . $this->userId . ' AND a.toid > 0 AND a.toid <> ' . $this->userId
            . ' AND a.totrashoutbox = 0 AND a.systemflag = 0'
            . ') AS m GROUP BY partner ORDER BY id DESC';

        return $this->db->setQuery($query, 0, $limit)->loadObjectList();
    }

    /** The conversation if uddeIM has that page, otherwise the newest message. */
    private function getUrl(object $row, bool $mine, object $config): string
    {
        $itemId = $this->api->getItemid();
        $itemId = $itemId ? '&Itemid=' . (int) $itemId : '';

        if ($config->enablepostbox) {
            return Route::_('index.php?option=com_uddeim&task=postboxuser&recip=' . (int) $row->partner . $itemId, false);
        }

        if (!$mine) {
            return $this->api->getLinkToMessage((int) $row->id, 2);
        }

        $query = 'SELECT cryptmode FROM ' . $this->db->quoteName('#__uddeim') . ' WHERE id = ' . (int) $row->id;
        $task  = \in_array((int) $this->db->setQuery($query)->loadResult(), self::WITH_PASSWORD, true) ? 'showoutpass' : 'showout';

        return Route::_('index.php?option=com_uddeim&task=' . $task . '&messageid=' . (int) $row->id . $itemId, false);
    }

    /** The start of the message in plain text, without the earlier message that an answer can have below it. */
    private function shorten(object $message): string
    {
        if ($message->text === null) {
            return Text::_('MOD_UDDEIM_COMMUNITY_LOCKED');
        }

        $divider = (string) $this->api->getConfiguration()->quotedivider;
        $parts   = $divider === '' ? [$message->text] : explode($divider, $message->text, 2);
        $start   = clone $message;

        // An answer below the earlier message: show that text instead of nothing.
        $start->text = trim($parts[0]) === '' && isset($parts[1]) ? $parts[1] : $parts[0];

        $html = str_replace('<br />', ' ', $this->api->getMessageHtml($start));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')) ?? '');

        return mb_strlen($text) > self::TEXT_LENGTH ? rtrim(mb_substr($text, 0, self::TEXT_LENGTH - 1)) . '…' : ($text ?: '…');
    }
}
