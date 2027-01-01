<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Plugin\System\UddeimPush\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The browsers in which users turned on the notifications. Each has an address at the push service of its maker.
 */
final class Devices
{
    /** More browsers for one user are not likely. The oldest one makes room. */
    private const MAXIMUM = 10;

    /**
     * The push services of Chrome and others, Firefox, Edge and Safari. The address comes from the browser and this site sends
     * requests to it, so no other host is accepted.
     */
    private const SERVICES = '~^https://(fcm\.googleapis\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)+notify\.windows\.com|([a-z0-9-]+\.)+push\.apple\.com)/[!-\~]+$~D';

    public function __construct(private DatabaseInterface $db)
    {
    }

    /** @return bool false if the address is not one of a known push service */
    public function add(int $userId, string $endpoint): bool
    {
        if (\strlen($endpoint) > 2000 || !preg_match(self::SERVICES, $endpoint)) {
            return false;
        }

        // The browser can belong to another user until now.
        $this->db->setQuery('INSERT INTO ' . $this->db->quoteName('#__uddeim_push') . ' (userid, hash, endpoint, created) VALUES ('
            . $userId . ', ' . $this->db->quote(hash('sha256', $endpoint)) . ', ' . $this->db->quote($endpoint) . ', '
            . $this->db->quote(Factory::getDate()->toSql()) . ') ON DUPLICATE KEY UPDATE userid = VALUES(userid), created = VALUES(created)')->execute();

        $query = $this->db->getQuery(true)->select($this->db->quoteName('id'))->from($this->db->quoteName('#__uddeim_push'))
            ->where($this->db->quoteName('userid') . ' = :user')->order($this->db->quoteName('created') . ' DESC, ' . $this->db->quoteName('id') . ' DESC')
            ->bind(':user', $userId, ParameterType::INTEGER);
        $this->removeIds(\array_slice($this->db->setQuery($query)->loadColumn(), self::MAXIMUM));

        return true;
    }

    public function remove(int $userId, string $endpoint): void
    {
        $hash  = hash('sha256', $endpoint);
        $query = $this->db->getQuery(true)->delete($this->db->quoteName('#__uddeim_push'))
            ->where($this->db->quoteName('userid') . ' = :user')->where($this->db->quoteName('hash') . ' = :hash')
            ->bind(':user', $userId, ParameterType::INTEGER)->bind(':hash', $hash);
        $this->db->setQuery($query)->execute();
    }

    public function removeUser(int $userId): void
    {
        $query = $this->db->getQuery(true)->delete($this->db->quoteName('#__uddeim_push'))
            ->where($this->db->quoteName('userid') . ' = :user')->bind(':user', $userId, ParameterType::INTEGER);
        $this->db->setQuery($query)->execute();
    }

    /** @param int[] $ids */
    public function removeIds(array $ids): void
    {
        if ($ids) {
            $ids = array_map('intval', $ids);
            $this->db->setQuery($this->db->getQuery(true)->delete($this->db->quoteName('#__uddeim_push'))->whereIn($this->db->quoteName('id'), $ids))->execute();
        }
    }

    /**
     * Keep when a message was reported to these browsers, and what the push service answered.
     *
     * @param int[] $ids
     */
    public function note(array $ids, int $status): void
    {
        $time = Factory::getDate()->toSql();

        foreach (array_chunk(array_map('intval', $ids), 1000) as $part) {
            $query = $this->db->getQuery(true)->update($this->db->quoteName('#__uddeim_push'))
                ->set($this->db->quoteName('signaled') . ' = ' . $this->db->quote($time))->set($this->db->quoteName('status') . ' = ' . $status)
                ->whereIn($this->db->quoteName('id'), $part);
            $this->db->setQuery($query)->execute();
        }
    }

    /** @return int the user who gets the notifications of this browser, 0 = unknown or disabled */
    public function getUser(string $endpoint): int
    {
        $hash  = hash('sha256', $endpoint);
        $query = $this->db->getQuery(true)->select($this->db->quoteName('p.userid'))->from($this->db->quoteName('#__uddeim_push', 'p'))
            ->innerJoin($this->db->quoteName('#__users', 'u'), $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('p.userid'))
            ->where($this->db->quoteName('u.block') . ' = 0')->where($this->db->quoteName('p.hash') . ' = :hash')->bind(':hash', $hash);

        return (int) $this->db->setQuery($query)->loadResult();
    }

    /** @return object|null signaled (null = never), status (0 = no answer) */
    public function getLast(int $userId, string $endpoint): ?object
    {
        $hash  = hash('sha256', $endpoint);
        $query = $this->db->getQuery(true)->select($this->db->quoteName(['signaled', 'status']))->from($this->db->quoteName('#__uddeim_push'))
            ->where($this->db->quoteName('userid') . ' = :user')->where($this->db->quoteName('hash') . ' = :hash')
            ->bind(':user', $userId, ParameterType::INTEGER)->bind(':hash', $hash);

        return $this->db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * @param int[] $userIds
     *
     * @return object[] id, userid, endpoint. Not of users who are disabled.
     */
    public function find(array $userIds): array
    {
        $userIds = array_map('intval', $userIds);
        $query   = $this->db->getQuery(true)->select($this->db->quoteName(['p.id', 'p.userid', 'p.endpoint']))
            ->from($this->db->quoteName('#__uddeim_push', 'p'))
            ->innerJoin($this->db->quoteName('#__users', 'u'), $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('p.userid'))
            ->where($this->db->quoteName('u.block') . ' = 0')->whereIn($this->db->quoteName('p.userid'), $userIds);

        return $this->db->setQuery($query)->loadObjectList() ?: [];
    }
}
