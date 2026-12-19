<?php

namespace Joomla\CMS\Language {
    class Text
    {
        public static function _($key)
        {
            return $key;
        }
    }
}

namespace Joomla\CMS\Dispatcher {
    class ComponentDispatcher
    {
        protected $app;
        protected $input;
        public $dispatchCount = 0;

        public function __construct($app, $input)
        {
            $this->app   = $app;
            $this->input = $input;
        }

        public function dispatch()
        {
            $this->dispatchCount++;
        }
    }
}

namespace {
    define('_JEXEC', true);
    require_once __DIR__ . '/../admin/src/Dispatcher/Dispatcher.php';

    use Uddeim\Component\Uddeim\Administrator\Dispatcher\Dispatcher;

    class DispatcherTestIdentity
    {
        private $permissions;

        public function __construct(array $permissions)
        {
            $this->permissions = $permissions;
        }

        public function authorise($action, $asset)
        {
            return $this->permissions[$action] ?? false;
        }
    }

    class DispatcherTestApplication
    {
        private $identity;
        public $messages = [];

        public function __construct(array $permissions)
        {
            $this->identity = new DispatcherTestIdentity($permissions);
        }

        public function getIdentity()
        {
            return $this->identity;
        }

        public function enqueueMessage($message, $type)
        {
            $this->messages[] = [$message, $type];
        }
    }

    class DispatcherTestPostInput
    {
        private $values;

        public function __construct(array $values)
        {
            $this->values = $values;
        }

        public function getArray()
        {
            return $this->values;
        }
    }

    class DispatcherTestInput
    {
        private $values;
        private $method;
        public $post;

        public function __construct(array $values, $method, array $post = [])
        {
            $this->values = $values;
            $this->method = $method;
            $this->post   = new DispatcherTestPostInput($post);
        }

        public function getCmd($name, $default = '')
        {
            return $this->values[$name] ?? $default;
        }

        public function getMethod()
        {
            return $this->method;
        }

        public function set($name, $value)
        {
            $this->values[$name] = $value;
        }
    }

    function runDispatcherTest(array $values, $method, array $permissions, array $post = [])
    {
        $app        = new DispatcherTestApplication($permissions);
        $input      = new DispatcherTestInput($values, $method, $post);
        $dispatcher = new Dispatcher($app, $input);
        $dispatcher->dispatch();

        return [$app, $input, $dispatcher];
    }

    function assertDispatcherValue($expected, $actual, $message)
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    [$app] = runDispatcherTest(['task' => 'unknown'], 'GET', ['core.manage' => true]);
    assertDispatcherValue('COM_UDDEIM_CONFIG_ACTION_UNAVAILABLE', $app->messages[0][0], 'Authorized legacy requests are refused');

    [$app] = runDispatcherTest(['task' => 'unknown'], 'GET', []);
    assertDispatcherValue('JERROR_ALERTNOAUTHOR', $app->messages[0][0], 'Requests without core.manage are denied');

    [$app] = runDispatcherTest(['task' => 'settings'], 'POST', ['core.manage' => true, 'core.admin' => true], ['backup_action' => 'export']);
    assertDispatcherValue('COM_UDDEIM_CONFIG_MAINTENANCE_REFUSED', $app->messages[0][0], 'Configuration snapshot actions remain refused');

    [$app] = runDispatcherTest(['task' => 'settings'], 'POST', ['core.manage' => true], ['backup_action' => 'export']);
    assertDispatcherValue('JERROR_ALERTNOAUTHOR', $app->messages[0][0], 'Settings POST still requires core.admin');

    [$app, $input, $dispatcher] = runDispatcherTest(['view' => 'unknown'], 'GET', ['core.manage' => true, 'core.admin' => true]);
    assertDispatcherValue(1, $dispatcher->dispatchCount, 'Unknown views use the native MVC dispatcher');
    assertDispatcherValue('settings', $input->getCmd('view'), 'Unknown views preserve the settings landing behavior');

    [$app, $input, $dispatcher] = runDispatcherTest(['task' => 'settings', 'view' => 'maintenance'], 'GET', ['core.manage' => true, 'core.admin' => true]);
    assertDispatcherValue(1, $dispatcher->dispatchCount, 'Legacy settings tasks use native MVC');
    assertDispatcherValue('settings', $input->getCmd('view'), 'Legacy settings tasks open settings');

    [$app, $input, $dispatcher] = runDispatcherTest([], 'GET', ['core.manage' => true, 'core.admin' => true]);
    assertDispatcherValue(1, $dispatcher->dispatchCount, 'Component landing uses native MVC');
    assertDispatcherValue('dashboard', $input->getCmd('view'), 'Component landing opens the dashboard');

    echo "Administrator dispatcher routing tests passed.\n";
}
