<?php

namespace Joomla\CMS\Dispatcher {
    class ComponentDispatcher
    {
        protected $input;
        protected $app;
        public int $parentDispatchCount = 0;

        public function __construct($input, $app = null)
        {
            $this->input = $input;
            $this->app = $app;
        }

        public function dispatch()
        {
            $this->parentDispatchCount++;
        }
    }
}

namespace {
    use Uddeim\Component\Uddeim\Administrator\Dispatcher\Dispatcher;
    use Uddeim\Component\Uddeim\Administrator\Dispatcher\LegacyRequestPolicy;

    define('_JEXEC', true);
    define('JPATH_BASE', __DIR__ . '/fixtures/dispatcher');

    require_once __DIR__ . '/../com_uddeim_j50/admin/src/Dispatcher/LegacyRequestPolicy.php';
    require_once __DIR__ . '/../com_uddeim_j50/admin/src/Dispatcher/Dispatcher.php';

    final class DispatcherRoutingTestInput
    {
        private array $values;
        private string $method;

        public function __construct(array $values, string $method)
        {
            $this->values = $values;
            $this->method = $method;
        }

        public function getCmd(string $name, string $default = ''): string
        {
            return (string) ($this->values[$name] ?? $default);
        }

        public function getMethod(): string
        {
            return $this->method;
        }

        public function set(string $name, string $value): void
        {
            $this->values[$name] = $value;
        }
    }

    $assertSame = static function ($expected, $actual, string $message): void {
        if ($expected !== $actual) {
            throw new \RuntimeException($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    };

    $dispatch = static function (array $values, string $method): array {
        $input = new DispatcherRoutingTestInput($values, $method);
        $dispatcher = new Dispatcher($input);
        $dispatcher->dispatch();

        return [$input, $dispatcher];
    };

    $routes = [
        ['legacy settings GET', ['task' => 'settings'], 'GET', 'settings', '', '', '', 1],
        ['legacy user settings link', ['task' => 'usersettings'], 'GET', 'usersettings', '', '', '', 1],
        ['legacy Unicode GET', ['task' => 'unicodemaintenance'], 'GET', 'maintenance', '', '', '', 1],
        ['legacy Unicode POST', ['task' => 'unicodemaintenance'], 'POST', '', 'maintenance.unicode', '', '', 1],
        ['legacy maintenance check', ['task' => 'maintenance', 'act' => 'check'], 'GET', 'maintenance', '', 'check', '', 1],
        ['legacy maintenance action link', ['task' => 'maintenanceprune'], 'GET', 'maintenance', '', 'default', '', 1],
        ['legacy import link', ['task' => 'importpms'], 'GET', 'import', '', '', '', 1],
    ];

    foreach ($routes as [$name, $values, $method, $expectedView, $expectedTask, $expectedLayout, $expectedAct, $expectedParentCalls]) {
        [$input, $dispatcher] = $dispatch($values, $method);
        $assertSame($expectedView, $input->getCmd('view'), $name . ' view mapping');
        $assertSame($expectedTask, $input->getCmd('task'), $name . ' task mapping');
        $assertSame($expectedLayout, $input->getCmd('layout'), $name . ' layout mapping');
        $assertSame($expectedAct, $input->getCmd('act'), $name . ' action cleanup');
        $assertSame($expectedParentCalls, $dispatcher->parentDispatchCount, $name . ' native dispatch');
    }

    $assertSame(true, LegacyRequestPolicy::isSettingsLandingRequest('settings', 'GET'), 'settings GET is allowed');
    foreach ([['settings', 'POST'], ['settings', 'HEAD'], ['backuprestore', 'POST'], ['maintenanceprune', 'GET']] as [$task, $method]) {
        $assertSame(false, LegacyRequestPolicy::isSettingsLandingRequest($task, $method), $task . ' ' . $method . ' is rejected');
    }

    $GLOBALS['uddeimLegacyFallbackReached'] = false;
    [$input, $dispatcher] = $dispatch(['task' => 'backuprestore'], 'POST');
    $assertSame(true, $GLOBALS['uddeimLegacyFallbackReached'], 'unsupported legacy task reaches the compatibility entry');
    $assertSame(0, $dispatcher->parentDispatchCount, 'unsupported legacy task is not sent to native MVC');

    echo "Administrator dispatcher routing passed.\n";
}
