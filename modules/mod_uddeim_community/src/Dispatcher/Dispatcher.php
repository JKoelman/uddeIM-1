<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Module\Community\Site\Dispatcher;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Uddeim\Component\Uddeim\Site\Service\Fault;
use Uddeim\Module\Community\Site\Helper\Connections;
use Uddeim\Module\Community\Site\Helper\Conversations;
use Uddeim\Module\Community\Site\Helper\Forum;
use Uddeim\Module\Community\Site\Helper\Pictures;

/**
 * A block for the member who is logged in: messages of uddeIM, new replies in the Kunena forum and connections of
 * Community Builder. A part is left out when its extension is not there.
 */
final class Dispatcher extends AbstractModuleDispatcher
{
    private const LOG_SOURCE = 'mod_uddeim_community';

    /** false (no output, so no module title either) for guests, and when there is nothing to show. */
    protected function getLayoutData(): array|false
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        if (!$user || $user->guest || $app->getDocument()->getType() !== 'html' || !ComponentHelper::isEnabled('com_uddeim')) {
            return false;
        }

        $api = $this->guard(static fn () => $app->bootComponent('com_uddeim')->getApi());

        if (!$api) {
            return false;
        }

        $data     = parent::getLayoutData();
        $params   = $data['params'];
        $userId   = (int) $user->id;
        // The summary only has the numbers. A template can have its own version of this layout.
        $isShort  = str_ends_with((string) $params->get('layout'), ':summary');
        $db       = Factory::getContainer()->get(DatabaseInterface::class);
        $pictures = new Pictures($api->getConfiguration(), (bool) $params->get('pictures', 1));

        $forum       = new Forum($db, $userId);
        $connections = new Connections($db, $api, $userId, $pictures);
        $messages    = new Conversations($db, $api, $userId, $pictures);

        // One extension with a fault must not take the other parts away.
        $data['messages'] = !$params->get('messages', 1) ? null : $this->guard(
            static fn () => $messages->get($isShort ? 0 : (int) $params->get('messages_limit', 3), (bool) $params->get('messages_text', 1))
        );
        $data['forum'] = !$params->get('forum', 1) ? null : $this->guard(
            static fn () => $forum->getNewReplies($isShort ? 1 : (int) $params->get('forum_limit', 3))
        );
        $data['connections'] = !$params->get('connections', 1) ? null : $this->guard(
            static fn () => $connections->get($isShort ? 0 : (int) $params->get('connections_limit', 5))
        );

        if (!$data['messages'] && !$data['forum'] && !$data['connections']) {
            return false;
        }

        $data['me'] = !$params->get('profile', 1) ? null : (object) [
            'name'    => $api->getConfiguration()->realnames ? $user->name : $user->username,
            'picture' => (string) $this->guard(static fn () => $pictures->get($userId)),
            'url'     => (string) ($this->guard(static fn () => $connections->getProfileUrl()) ?: $this->guard(static fn () => $forum->getProfileUrl())),
        ];

        $app->getDocument()->getWebAssetManager()->registerAndUseStyle('mod_uddeim_community', 'mod_uddeim_community/community.css', ['version' => 'auto']);

        return $data;
    }

    /** The result of the action, or null after a fault. The reason is in the log of uddeIM. */
    private function guard(callable $action): mixed
    {
        $level = ob_get_level();
        ob_start();

        try {
            return $action();
        } catch (\Throwable $error) {
            if (class_exists(Fault::class)) {
                Fault::log($error, self::LOG_SOURCE);
            }

            return null;
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
