<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Module\Community\Site\Helper;

defined('_JEXEC') or die;

use CBLib\Application\Application;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;

/** The connections of one user in Community Builder 2. */
final class Connections
{
    private const FOUNDATION = JPATH_ADMINISTRATOR . '/components/com_comprofiler/plugin.foundation.php';

    /** Names in the line about new requests. The number is always complete. */
    private const MAX_NAMES = 3;

    private ?bool $isReady = null;

    public function __construct(private DatabaseInterface $db, private \uddeIMAPI $api, private int $userId, private Pictures $pictures)
    {
    }

    /**
     * @return ?object requests (number), names (of the newest requests), total, url (page to manage connections) and
     *                 items: id, name, picture, url (profile), compose (address) and quick (attributes for the link), both
     *                 empty when the user may not write to this connection. null without connections in Community Builder.
     */
    public function get(int $limit): ?object
    {
        if (!$this->isReady() || !Application::Config()->getBool('allowConnections', true)) {
            return null;
        }

        // Somebody who asks for a connection has the user as "member", as long as the request is pending.
        $requests = $this->select('m.memberid = ' . $this->userId . ' AND m.pending = 1', 'referenceid', self::MAX_NAMES);
        $accepted = $this->select('m.referenceid = ' . $this->userId . ' AND m.accepted = 1 AND m.pending = 0', 'memberid', max(0, $limit));

        if (!$requests->total && !$accepted->total) {
            return null;
        }

        $this->pictures->prepare(array_column($accepted->rows, 'id'));

        return (object) [
            'requests' => $requests->total,
            'names'    => array_column($requests->rows, 'name'),
            'total'    => $accepted->total,
            'url'      => $this->getFramework()->viewUrl('manageconnections', false),
            'items'    => array_map($this->describe(...), $accepted->rows),
        ];
    }

    public function getProfileUrl(int $id = 0): string
    {
        return $this->isReady() ? (string) $this->getFramework()->userProfileUrl($id ?: $this->userId, false) : '';
    }

    private function describe(object $row): object
    {
        $id       = (int) $row->id;
        $mayWrite = $this->api->canShowMessageLink($this->userId, $id);

        return (object) [
            'id'      => $id,
            'name'    => (string) $row->name,
            'picture' => $this->pictures->get($id),
            'url'     => $this->getProfileUrl($id),
            'compose' => $mayWrite ? $this->api->getLinkToCompose($id, 2) : '',
            'quick'   => $mayWrite ? $this->api->getQuickMessageAttributes($id, 'inline') : '',
        ];
    }

    /**
     * The other users of some connections, the newest first. The conditions for these users are those of Community Builder.
     *
     * @param string $column Column with the ID of the other user
     *
     * @return object total and rows (id, name)
     */
    private function select(string $where, string $column, int $limit): object
    {
        $from = ' FROM ' . $this->db->quoteName('#__comprofiler_members', 'm')
            . ' INNER JOIN ' . $this->db->quoteName('#__comprofiler', 'c') . ' ON c.id = m.' . $column
            . ' INNER JOIN ' . $this->db->quoteName('#__users', 'u') . ' ON u.id = m.' . $column
            . ' WHERE ' . $where . ' AND c.approved = 1 AND c.confirmed = 1 AND c.banned = 0 AND u.block = 0';
        $total = (int) $this->db->setQuery('SELECT COUNT(*)' . $from)->loadResult();
        $query = 'SELECT u.id, ' . \uddeIMrecipientNameSQL('u', $this->api->getConfiguration()) . ' AS name' . $from
            . ' ORDER BY m.membersince DESC, u.id DESC';

        return (object) ['total' => $total, 'rows' => $total && $limit ? $this->db->setQuery($query, 0, $limit)->loadObjectList() : []];
    }

    private function getFramework(): object
    {
        global $_CB_framework;

        return $_CB_framework;
    }

    private function isReady(): bool
    {
        if ($this->isReady === null) {
            $this->isReady = ComponentHelper::isEnabled('com_comprofiler') && is_file(self::FOUNDATION)
                && is_file(JPATH_SITE . '/libraries/CBLib/CBLib/Core/CBLib.php');

            if ($this->isReady) {
                include_once self::FOUNDATION;
                // Its addresses need the database object, which is not loaded yet on a page without other parts of it.
                \cbimport('cb.database');
            }
        }

        return $this->isReady;
    }
}
