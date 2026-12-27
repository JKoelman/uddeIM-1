<?php
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\Database\DatabaseInterface;

class pkg_uddeimInstallerScript extends InstallerScript
{
	protected $minimumJoomla = '5.0';
	protected $minimumPhp    = '8.1';

	// Files of older development versions that are no longer used.
	protected $deleteFiles = [
		'/media/plg_system_uddeimmodern/css/panel.css',
		'/administrator/language/en-GB/plg_system_uddeimmodern.ini',
		'/administrator/language/en-GB/plg_system_uddeimmodern.sys.ini',
		'/administrator/language/nl-NL/plg_system_uddeimmodern.ini',
		'/administrator/language/nl-NL/plg_system_uddeimmodern.sys.ini',
		'/language/en-GB/mod_uddeimmodern.ini',
		'/language/en-GB/mod_uddeimmodern.sys.ini',
		'/language/nl-NL/mod_uddeimmodern.ini',
		'/language/nl-NL/mod_uddeimmodern.sys.ini',
	];

	// Older Simple Notifier versions registered their own update server. The package updates all extensions.
	private const OBSOLETE_UPDATE_SITE = 'http://michal.prochaczek.pl/joomla/mod_uddeim_simple_notifier_update.xml';

	public function postflight(string $type, InstallerAdapter $adapter): void
	{
		if ($type === 'uninstall') {
			return;
		}

		$this->removeFiles();

		$db       = Factory::getContainer()->get(DatabaseInterface::class);
		$location = self::OBSOLETE_UPDATE_SITE;
		$query    = $db->getQuery(true)
			->select($db->quoteName('update_site_id'))
			->from($db->quoteName('#__update_sites'))
			->where($db->quoteName('location') . ' = :location')
			->bind(':location', $location);
		$ids = $db->setQuery($query)->loadColumn();

		foreach ($ids as $id) {
			foreach (['#__updates', '#__update_sites_extensions', '#__update_sites'] as $table) {
				$db->setQuery($db->getQuery(true)->delete($db->quoteName($table))->where($db->quoteName('update_site_id') . ' = ' . (int) $id))->execute();
			}
		}
	}
}
