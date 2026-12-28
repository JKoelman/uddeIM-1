<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Plugin\System\UddeimChat\Helper;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** Remembers which messages were written in the chat window. uddeIM does not know that, so the plugin has a table for it. */
final class Marks
{
    public function __construct(private DatabaseInterface $db)
    {
    }

    public function add(int $id): void
    {
        $table = $this->db->quoteName('#__uddeim_chat');
        $this->db->setQuery('INSERT IGNORE INTO ' . $table . ' (mid) VALUES (' . $id . ')')->execute();

        // Now and then, forget the messages that uddeIM has deleted.
        if (!random_int(0, 199)) {
            $this->db->setQuery(
                'DELETE c FROM ' . $table . ' AS c LEFT JOIN ' . $this->db->quoteName('#__uddeim') . ' AS a ON a.id = c.mid WHERE a.id IS NULL'
            )->execute();
        }
    }

    /** @return int[] The messages on this page of uddeIM that were written in the chat window */
    public function find(string $html): array
    {
        preg_match_all('/(?:\bmessageid=|\bid="m)(\d{1,10})\b/', $html, $matches);

        if (!$matches[1]) {
            return [];
        }

        $query = 'SELECT mid FROM ' . $this->db->quoteName('#__uddeim_chat')
            . ' WHERE mid IN (' . implode(',', array_map('intval', array_unique($matches[1]))) . ')';

        return array_map('intval', $this->db->setQuery($query)->loadColumn());
    }
}
