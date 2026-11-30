<?php

/**
 * -------------------------------------------------------------------------
 * Metabase plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Metabase.
 *
 * Metabase is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * Metabase is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Metabase. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2018-2023 by Metabase plugin team.
 * @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
 * @link      https://github.com/pluginsGLPI/metabase
 * -------------------------------------------------------------------------
 */

use function Safe\define;

define('PLUGIN_METABASE_VERSION', '1.5.0');

// Minimal GLPI version, inclusive
define('PLUGIN_METABASE_MIN_GLPI', '12.0.0');
// Maximum GLPI version, exclusive
define('PLUGIN_METABASE_MAX_GLPI', '12.0.99');

if (!defined('PLUGINMETABASE_DIR')) {
    define('PLUGINMETABASE_DIR', __DIR__);
}
if (!defined('PLUGINMETABASE_REPORTS_DIR')) {
    define('PLUGINMETABASE_REPORTS_DIR', PLUGINMETABASE_DIR . '/reports');
}
if (!defined('PLUGINMETABASE_DASHBOARDS_DIR')) {
    define('PLUGINMETABASE_DASHBOARDS_DIR', PLUGINMETABASE_DIR . '/dashboards');
}

/**
 * Init hooks of the plugin.
 * REQUIRED
 *
 * @return void
 */
function plugin_init_metabase()
{
    /** @var array $PLUGIN_HOOKS */
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['metabase'] = true;

    // add autoload for vendor
    include_once(PLUGINMETABASE_DIR . '/vendor/autoload.php');

    // don't load hooks if glpi not logged
    if (!Session::getLoginUserID()) {
        return;
    }

    // config page
    Plugin::registerClass('PluginMetabaseConfig', ['addtabon' => 'Config']);
    $PLUGIN_HOOKS['config_page']['metabase'] = "../../front/config.form.php?forcetab=PluginMetabaseConfig\$1";

    // add dashboards
    Plugin::registerClass('PluginMetabaseDashboard', ['addtabon' => 'Central']);

    //display helpdesk menu if self-service and if is able to view at least one dashboard.
    if (
        $_SESSION['glpiactiveprofile']['interface'] == 'helpdesk'
        && PluginMetabaseDashboard::canCurrentUserViewDashboards()
    ) {
        $PLUGIN_HOOKS['helpdesk_menu_entry']['metabase']      = '/front/selfservice.php';
        $PLUGIN_HOOKS['helpdesk_menu_entry_icon']['metabase'] = 'ti ti-chart-bar';
    }


    // profile rights management
    Plugin::registerClass('PluginMetabaseProfileright', ['addtabon' => 'Profile']);

<<<<<<< HEAD
    // group and user rights management
    Plugin::registerClass('PluginMetabaseItemright', ['addtabon' => [Group::class, User::class]]);
    $PLUGIN_HOOKS['item_purge']['metabase'] = [
        Group::class => [PluginMetabaseItemright::class, 'cleanForItem'],
        User::class  => [PluginMetabaseItemright::class, 'cleanForItem'],
    ];

    // css & js
    $PLUGIN_HOOKS['add_css']['metabase']        = 'metabase.css';
    $PLUGIN_HOOKS['add_javascript']['metabase'] = 'metabase.js';
=======
    // css & js, only on the pages displaying the plugin content
    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
    if (
        str_contains($request_uri, '/front/central.php')
        || str_contains($request_uri, '/front/config.form.php')
        || str_contains($request_uri, '/plugins/metabase/')
    ) {
        $PLUGIN_HOOKS['add_css']['metabase']        = 'metabase.css';
        $PLUGIN_HOOKS['add_javascript']['metabase'] = 'metabase.js';
    }
>>>>>>> 9a5eccd (Perf profile rights and api calls (#173))

    // Encryption
    $PLUGIN_HOOKS['secured_configs']['metabase'] = ['password', 'embedded_token'];
}


/**
 * Get the name and the version of the plugin
 * REQUIRED
 *
 * @return array
 */
function plugin_version_metabase()
{
    return [
        'name'         => 'Metabase',
        'version'      => PLUGIN_METABASE_VERSION,
        'author'       => '<a href="http://www.teclib.com">Teclib\'</a>',
        'license'      => 'GPLv2+',
        'homepage'     => 'https://github.com/pluginsGLPI/metabase',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_METABASE_MIN_GLPI,
                'max' => PLUGIN_METABASE_MAX_GLPI,
            ],
        ],
    ];
}

function plugin_metabase_recursive_remove_empty($haystack)
{
    foreach ($haystack as $key => $value) {
        if (is_array($value)) {
            if (count($value) == 0) {
                unset($haystack[$key]);
            } else {
                $haystack[$key] = plugin_metabase_recursive_remove_empty($haystack[$key]);
            }
        } elseif ($haystack[$key] === '') {
            unset($haystack[$key]);
        }
    }

    return $haystack;
}

function plugin_metabase_check_prerequisites()
{
    if (!is_readable(__DIR__ . '/vendor/autoload.php') || !is_file(__DIR__ . '/vendor/autoload.php')) {
        echo "Run composer install --no-dev in the plugin directory<br>";
        return false;
    }

    return true;
}
