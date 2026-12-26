<?php
defined('_JEXEC') or die;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\Event\DispatcherInterface;
use Joomla\DI\ServiceProviderInterface;
use Uddeim\Plugin\System\Modern\Extension\Modern;
return new class implements ServiceProviderInterface {
 public function register(Container $container): void {
  $container->set(PluginInterface::class, function(Container $container) {
   // Joomla 5 accepts the dispatcher and configuration; Joomla 6 accepts configuration.
   $config = (array) PluginHelper::getPlugin('system','uddeimmodern');
   $plugin = version_compare(JVERSION, '6.0', '<')
    ? new Modern($container->get(DispatcherInterface::class), $config)
    : new Modern($config);
   $plugin->setApplication(Factory::getApplication());
   return $plugin;
  });
 }
};
