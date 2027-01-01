<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Plugin\System\UddeimPush\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Uddeim\Component\Uddeim\Site\Service\Fault;
use Uddeim\Plugin\System\UddeimPush\Helper\Devices;
use Uddeim\Plugin\System\UddeimPush\Helper\Keys;
use Uddeim\Plugin\System\UddeimPush\Helper\Sender;

/**
 * A notification of the browser about a new message, also while the site is closed.
 */
final class UddeimPush extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /** Texts for the script, see push.js. */
    private const TEXTS = ['TITLE', 'BODY', 'TITLE_MORE', 'BODY_MORE', 'ON', 'OFF', 'OTHER', 'DENIED', 'INSECURE', 'UNSUPPORTED', 'IPHONE', 'FAILED', 'TEST_SENT', 'TEST_SHOWN', 'TEST_LATE', 'TEST_FAILED', 'LAST_NONE', 'LAST_ACCEPTED', 'LAST_REFUSED'];

    /** Recipients of the messages in this request, as keys. */
    private array $recipients = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterDispatch'             => 'addScript',
            'onRenderModule'              => 'addButton',
            'onAjaxUddeimPush'            => 'answer',
            'onUddeimAfterSaveMessage'    => 'remember',
            'onUddeimAfterApproveMessage' => 'remember',
            'onUserAfterDelete'           => 'forgetUser',
            'onPrivacyRemoveData'         => 'forgetPerson',
        ];
    }

    // ------------------------------------------------------------------ sending

    /** The notifications go out after the page is finished, so that the sender does not wait for them. */
    public function remember(EventInterface $event): void
    {
        $userId = (int) $event->getArgument('toid');

        if (
            $userId < 1 || $event->getArgument('held', false) || $userId === (int) $event->getArgument('fromid')
            || ($event->getArgument('system', false) && !$this->params->get('notices', 1))
        ) {
            return;
        }

        if (!$this->recipients) {
            // The address of the site can depend on the request.
            $site = Uri::root();
            register_shutdown_function(fn () => $this->send($site));
        }

        $this->recipients[$userId] = true;
    }

    private function send(string $site): void
    {
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            ignore_user_abort(true);

            if (\function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (\function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }

            $devices = [];

            foreach (array_chunk(array_keys($this->recipients), 1000) as $userIds) {
                array_push($devices, ...$this->getDevices()->find($userIds));
            }

            if ($devices) {
                $this->getSender($site)->send($devices);
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }
    }

    // ------------------------------------------------------------------ pages

    public function addScript(EventInterface $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site') || !$app->getDocument() instanceof HtmlDocument || !$this->isMember()) {
            return;
        }

        try {
            $input    = $app->getInput();
            $document = $app->getDocument();
            $this->loadLanguage('plg_system_uddeim_push', \dirname(__DIR__, 2));

            // Not in the short form of uddeIM and other windows.
            if ($input->getCmd('tmpl') === 'component') {
                return;
            }

            if ($input->getCmd('option') === 'com_uddeim' && $input->getCmd('task', $input->getCmd('view', '')) === 'settings') {
                ob_start();
                include PluginHelper::getLayoutPath('system', 'uddeim_push', 'setting');
                $document->setBuffer($document->getBuffer('component') . ob_get_clean(), ['type' => 'component']);
            }

            $texts = [];

            foreach (self::TEXTS as $key) {
                $texts[$key] = Text::_('PLG_SYSTEM_UDDEIM_PUSH_' . $key);
            }

            // Chrome on Android can hide a notification as possible spam, and looks at the text for that. So it says which site it is.
            foreach (['TITLE', 'BODY', 'TITLE_MORE', 'BODY_MORE'] as $key) {
                $texts[$key] = str_replace('%s', (string) $app->get('sitename'), $texts[$key]);
            }

            $media  = Uri::root(true) . '/media/plg_system_uddeim_push/';
            $assets = $document->getWebAssetManager();
            $assets->getRegistry()->addExtensionRegistryFile('plg_system_uddeim_push');
            $assets->useScript('plg_system_uddeim_push.push')->useStyle('plg_system_uddeim_push.push');
            $document->addScriptOptions('csrf.token', Session::getFormToken());
            $document->addScriptOptions('plg_system_uddeim_push', [
                'url'      => $this->getAddress('json'),
                'user'     => (int) $app->getIdentity()->id,
                'key'      => (new Keys($this->getDatabase()))->getPublic(),
                'worker'   => $media . 'js/worker.js',
                'version'  => hash_file('crc32b', JPATH_ROOT . '/media/plg_system_uddeim_push/js/worker.js'),
                'icon'     => $media . 'images/message.png',
                'open'     => $this->getAddress('raw') . '&open=1',
                'manifest' => $this->params->get('homescreen', 1) ? $this->getAddress('raw') . '&manifest=1' : '',
                'site'     => (string) $app->get('sitename'),
                'text'     => $texts,
            ]);
        } catch (\Throwable $e) {
            $this->log($e);
        }
    }

    /** The button at the notifier. The script shows it if the notifications are off in this browser. */
    public function addButton(EventInterface $event): void
    {
        $module = $event->getArgument('subject');

        if (
            ($module->module ?? '') !== 'mod_uddeim' || trim((string) $module->content) === ''
            || str_contains($module->content, 'data-uddeim-push-offer') || !$this->params->get('button', 1)
            || !$this->getApplication()->isClient('site') || !$this->isMember()
        ) {
            return;
        }

        $this->loadLanguage('plg_system_uddeim_push', \dirname(__DIR__, 2));
        ob_start();
        include PluginHelper::getLayoutPath('system', 'uddeim_push', 'button');
        $module->content .= ob_get_clean();
    }

    // ------------------------------------------------------------------ requests

    /** The requests of the script and of the notification, by way of com_ajax. */
    public function answer(AjaxEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $input = $app->getInput();

        if ($input->get->getBool('open', false)) {
            $app->redirect($this->getMessageLink());
        }

        if ($input->get->getBool('manifest', false)) {
            $app->getDocument()->setMimeEncoding('application/manifest+json');
            $event->updateEventResult(json_encode([
                'name'      => (string) $app->get('sitename'),
                'start_url' => Uri::root(true) . '/',
                'scope'     => Uri::root(true) . '/',
                'display'   => 'standalone',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return;
        }

        if ($input->post->getCmd('action') === 'count') {
            $event->updateEventResult(['unread' => $this->countUnread()]);

            return;
        }

        if ($input->post->getCmd('action') === 'last') {
            $event->updateEventResult($this->getLast());

            return;
        }

        $event->updateEventResult(['done' => $this->change()]);
    }

    /**
     * The number of unread messages, for the text of the notification. The worker asks this, often long after the user was on the
     * site, so there is no login. Only this browser, the site and the push service know the address, and the answer is only a number.
     */
    private function countUnread(): int
    {
        try {
            $userId = $this->getDevices()->getUser((string) $this->getApplication()->getInput()->post->getRaw('endpoint', ''));

            if ($userId && $this->getApi()) {
                return (int) $this->getDatabase()->setQuery('SELECT COUNT(*)' . $this->getUnread($userId))->loadResult();
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }

        return 0;
    }

    /** Needs getApi() first. */
    private function getUnread(int $userId): string
    {
        return ' FROM ' . $this->getDatabase()->quoteName('#__uddeim') . " WHERE toid = $userId AND toread = 0 AND totrash = 0 AND archived = 0 AND "
            . $this->getDatabase()->quoteName('delayed') . ' = 0' . \uddeIMnotExpired('');
    }

    /** When the last message was reported to this browser: at (seconds, 0 = never) and accepted. Without checked, known says nothing. */
    private function getLast(): array
    {
        $last    = null;
        $checked = false;

        try {
            if ($this->isMember() && Session::checkToken()) {
                $userId = (int) $this->getApplication()->getIdentity()->id;
                // Not getString: a filter can change the address, and then the site seems not to know it.
                $last    = $this->getDevices()->getLast($userId, (string) $this->getApplication()->getInput()->post->getRaw('endpoint', ''));
                $checked = true;
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }

        return [
            'checked'  => $checked,
            'known'    => (bool) $last,
            'at'       => $last?->signaled ? Factory::getDate($last->signaled)->toUnix() : 0,
            'accepted' => $last && $last->status >= 200 && $last->status < 300,
        ];
    }

    private function change(): bool
    {
        if (!$this->isMember() || !Session::checkToken()) {
            return false;
        }

        $post     = $this->getApplication()->getInput()->post;
        $userId   = (int) $this->getApplication()->getIdentity()->id;
        $endpoint = $post->getRaw('endpoint', '');

        if (!\is_string($endpoint)) {
            return false;
        }

        try {
            switch ($post->getCmd('action')) {
                case 'on':
                    return $this->getDevices()->add($userId, $endpoint);

                case 'off':
                    $this->getDevices()->remove($userId, $endpoint);

                    return true;

                case 'test':
                    $own = array_filter($this->getDevices()->find([$userId]), static fn ($device) => $device->endpoint === $endpoint);

                    return $own && $this->getSender(Uri::root())->send($own, true) > 0;
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }

        return false;
    }

    /** Where a click on the notification goes: to the new message, or to the inbox if there is not exactly one. */
    private function getMessageLink(): string
    {
        $api = $this->getApi();

        if (!$api) {
            return Uri::root();
        }

        if ($this->isMember()) {
            $userId = (int) $this->getApplication()->getIdentity()->id;
            $ids    = $this->getDatabase()->setQuery('SELECT id' . $this->getUnread($userId), 0, 2)->loadColumn();

            if (\count($ids) === 1) {
                return $api->getLinkToMessage($ids[0], 2);
            }
        }

        return $api->getLinkToBox('inbox', 2);
    }

    // ------------------------------------------------------------------ users

    public function forgetUser(EventInterface $event): void
    {
        $this->forget((int) ($event->getArgument('user', $event->getArgument('subject', []))['id'] ?? 0));
    }

    /** After a privacy request the account can stay, without the data of the person. */
    public function forgetPerson(EventInterface $event): void
    {
        $this->forget((int) ($event->getArgument('user')?->id ?? 0));
    }

    private function forget(int $userId): void
    {
        try {
            if ($userId) {
                $this->getDevices()->removeUser($userId);
            }
        } catch (\Throwable $e) {
            $this->log($e);
        }
    }

    private function isMember(): bool
    {
        $user = $this->getApplication()->getIdentity();

        return $user && !$user->guest && ComponentHelper::isEnabled('com_uddeim');
    }

    // ------------------------------------------------------------------ parts

    private function getAddress(string $format): string
    {
        return Uri::root(true) . '/index.php?option=com_ajax&group=system&plugin=uddeimPush&format=' . $format;
    }

    private function getDevices(): Devices
    {
        return new Devices($this->getDatabase());
    }

    private function getSender(string $site): Sender
    {
        return new Sender(new Keys($this->getDatabase()), $this->getDevices(), $site);
    }

    /** The API of uddeIM, or null if uddeIM is disabled. */
    private function getApi(): ?\uddeIMAPI
    {
        if (!ComponentHelper::isEnabled('com_uddeim')) {
            return null;
        }

        $component = $this->getApplication()->bootComponent('com_uddeim');

        return method_exists($component, 'getApi') ? $component->getApi() : null;
    }

    /** After a fault the site goes on without notifications, the reason is in the log of Joomla. */
    private function log(\Throwable $e): void
    {
        if (class_exists(Fault::class)) {
            Fault::log($e, 'plg_system_uddeim_push');
        }
    }
}
