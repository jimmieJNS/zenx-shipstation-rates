<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX ShipStation Rates installer.
 *
 * Registers Tools > zenX ShipStation Rates (connection check + test
 * quote). The shipping module itself is installed from
 * Modules > Shipping like any other shipping module and ships
 * disabled with blank credentials. This plugin creates no tables
 * and no product columns; its only stored data is its module
 * configuration (including the ShipStation API key), which
 * uninstall removes.
 *
 * Zen Cart 2.1.0 added encapsulated module discovery. On
 * 2.0.0/2.0.1 core only loads shipping modules from the webroot,
 * so the installer copies the module + language files there
 * (refreshed on upgrade, removed on uninstall or when a later
 * Zen Cart discovers them in zc_plugins). A webroot file edited
 * by hand (md5 differs) is never deleted.
 *
 * @license GNU General Public License v2.0
 */
class ScriptedInstaller extends ScriptedInstallBase
{
    private function dbPrefix(): string
    {
        return defined('DB_PREFIX') ? (string)DB_PREFIX : '';
    }

    private function registerAdminPage(): void
    {
        global $db;
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxShipStationRates']);
        }
        if (function_exists('zen_register_admin_page')) {
            zen_register_admin_page(
                'toolsZenxShipStationRates',
                'BOX_TOOLS_ZENX_SHIPSTATION_RATES',
                'FILENAME_ZENX_SHIPSTATION_RATES', '', 'tools', 'Y', 27);
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : $this->dbPrefix() . 'admin_pages_to_profiles';
        $db->Execute(
            "INSERT IGNORE INTO " . $profilesTable .
            " (profile_id, page_key) VALUES (1, 'toolsZenxShipStationRates')");
    }

    private function syncWebrootModuleFiles(bool $remove = false): void
    {
        $files = [
            'includes/modules/shipping/zenxssrates.php',
            'includes/languages/english/modules/shipping/zenxssrates.php',
            'includes/languages/english/modules/shipping/lang.zenxssrates.php',
        ];
        $catalogRoot = defined('DIR_FS_CATALOG')
            ? DIR_FS_CATALOG : dirname(__DIR__, 4) . '/';
        $pluginCatalog = dirname(__DIR__) . '/catalog/';
        $encapsulatedDiscovery = file_exists(
            $catalogRoot . 'includes/classes/ResourceLoaders/ModuleFinder.php');
        foreach ($files as $rel) {
            $src = $pluginCatalog . $rel;
            $dst = $catalogRoot . $rel;
            if (!is_file($src)) {
                continue;
            }
            if ($remove || $encapsulatedDiscovery) {
                if (is_file($dst) && md5_file($dst) === md5_file($src)) {
                    @unlink($dst);
                }
                continue;
            }
            $dir = dirname($dst);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_file($dst) || md5_file($dst) !== md5_file($src)) {
                @copy($src, $dst);
                @chmod($dst, 0644);
            }
        }
    }

    /**
     * Add settings new in this version to an already-installed
     * module (insert missing keys only, never overwrite values).
     * A store that has not installed the module yet gets every
     * setting from Modules > Shipping as usual.
     */
    private function ensureModuleSettings(): void
    {
        global $db;
        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION
            : $this->dbPrefix() . 'configuration';
        $installed = $db->Execute(
            "SELECT configuration_value FROM " . $configTable .
            " WHERE configuration_key = 'MODULE_SHIPPING_INSTALLED' LIMIT 1"
        );
        if ($installed->EOF) {
            return;
        }
        $list = array_filter(array_map('trim',
            explode(';', (string)$installed->fields['configuration_value'])));
        if (!in_array('zenxssrates.php', $list, true)) {
            return;
        }
        $moduleFile = dirname(__DIR__)
            . '/catalog/includes/modules/shipping/zenxssrates.php';
        if (!class_exists('zenxssrates')) {
            if (!is_file($moduleFile)) {
                return;
            }
            require_once $moduleFile;
        }
        (new zenxssrates())->install();
    }

    protected function executeInstall()
    {
        $this->registerAdminPage();
        $this->syncWebrootModuleFiles();
        parent::executeInstall();
    }

    protected function executeUpgrade($oldVersion = null)
    {
        $this->ensureModuleSettings();
        $this->registerAdminPage();
        $this->syncWebrootModuleFiles();
        parent::executeUpgrade($oldVersion);
    }

    protected function executeUninstall()
    {
        global $db;
        $this->syncWebrootModuleFiles(true);
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['toolsZenxShipStationRates']);
        }
        $profilesTable = defined('TABLE_ADMIN_PAGES_TO_PROFILES')
            ? TABLE_ADMIN_PAGES_TO_PROFILES
            : $this->dbPrefix() . 'admin_pages_to_profiles';
        $db->Execute(
            "DELETE FROM " . $profilesTable .
            " WHERE page_key = 'toolsZenxShipStationRates'");

        $configTable = defined('TABLE_CONFIGURATION')
            ? TABLE_CONFIGURATION
            : $this->dbPrefix() . 'configuration';
        $installed = $db->Execute(
            "SELECT configuration_value FROM " . $configTable .
            " WHERE configuration_key = 'MODULE_SHIPPING_INSTALLED' LIMIT 1");
        if (!$installed->EOF) {
            $list = array_values(array_diff(
                array_filter(array_map(
                    'trim',
                    explode(';', (string)$installed->fields['configuration_value']))),
                ['zenxssrates.php']));
            $db->Execute(
                "UPDATE " . $configTable .
                " SET configuration_value = '" .
                $db->prepare_input(implode(';', $list)) . "'" .
                " WHERE configuration_key = 'MODULE_SHIPPING_INSTALLED'");
        }
        // Module configuration, credentials included, goes with it.
        $db->Execute(
            "DELETE FROM " . $configTable .
            " WHERE configuration_key LIKE 'MODULE_SHIPPING_ZENXSSRATES_%'");
        parent::executeUninstall();
    }
}
