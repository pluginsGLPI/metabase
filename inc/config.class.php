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

use function Safe\file_get_contents;
use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_replace;

class PluginMetabaseConfig extends Config
{
    public static function getTypeName($nb = 0)
    {
        return __s('Metabase', 'metabase');
    }

    /**
     * Return the current config of the plugin store in the glpi config table
     *
     * @return array config with keys => values
     */
    public static function getConfig()
    {
        return Config::getConfigurationValues('plugin:metabase');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        switch ($item->getType()) {
            case 'Config':
                return self::createTabEntry(self::getTypeName(), 0, $item::getType(), self::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(
        CommonGLPI $item,
        $tabnum = 1,
        $withtemplate = 0
    ) {
        switch (get_class($item)) {
            case Config::class:
                return self::showForConfig($item, $withtemplate);
        }

        return true;
    }

    public static function showForConfig(Config $config, $withtemplate = 0)
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        if (!self::canView()) {
            return false;
        }

        $current_config = self::getConfig();
        $canedit        = Session::haveRight(self::$rightname, UPDATE);
        echo "<div class='metabase_config'>";
        echo '<h1>' . __s('Configuration of Metabase integration') . '</h1>';

        if ($canedit) {
            echo "<form name='form' action='" . Toolbox::getItemTypeFormURL('Config') . "' method='post'>";
        }

        echo "<div id='base_config' class='metabase_config_block'>";
        echo self::showField([
            'label' => __s('Metabase host', 'metabase'),
            'attrs' => [
                'name'        => 'host',
                'value'       => $current_config['host'],
                'placeholder' => '127.0.0.1',
            ],
        ]);
        echo self::showField([
            'label' => __s('Metabase port', 'metabase'),
            'attrs' => [
                'name'        => 'port',
                'value'       => $current_config['port'],
                'required'    => false,
                'placeholder' => '3000',
            ],
        ]);
        echo self::showField([
            'label' => __s('username (metabase admin)', 'metabase'),
            'attrs' => [
                'name'  => 'username',
                'value' => $current_config['username'],
                'style' => 'width:200px;',
            ],
        ]);
        if (!empty($CFG_GLPI['proxy_name'])) {
            echo self::showField([
                'label'     => __s('Use proxy'),
                'inputtype' => 'yesno',
                'attrs'     => [
                    'name'  => 'use_proxy',
                    'value' => $current_config['use_proxy'],
                    'style' => 'width:200px;',
                ],
            ]);
        }
        echo self::showField([
            'inputtype' => 'password',
            'label'     => __s('password'),
            'attrs'     => [
                'name'     => 'password',
                'value'    => '',
                'style'    => 'width:200px;',
                'required' => false,
            ],
        ]);

        echo self::showField([
            'inputtype' => 'password',
            'label'     => __s('Metabase embedded token (to display dashboard in GLPI)', 'metabase'),
            'attrs'     => [
                'name'        => 'embedded_token',
                'value'       => '',
                'placeholder' => '',
                'required'    => false,
            ],
        ]);

        echo self::showField([
            'label' => __s('Metabase url', 'metabase'),
            'help'  => __s('You may want to have a different dashboard url (with https for example) than the host (used to push the data) ', 'metabase'),
            'attrs' => [
                'name'        => 'metabase_url',
                'value'       => $current_config['metabase_url'],
                'placeholder' => 'http(s)://...',
            ],
        ]);

        echo self::showField([
            'inputtype' => 'number',
            'label'     => __s('Timeout for sending data (in seconds)', 'metabase'),
            'attrs'     => [
                'name'        => 'timeout',
                'value'       => $current_config['timeout'],
                'placeholder' => '',
                'required'    => false,
            ],
        ]);

        if ($canedit) {
            echo Html::hidden('config_class', ['value' => self::class]);
            echo Html::hidden('config_context', ['value' => 'plugin:metabase']);
            echo Html::submit(_sx('button', 'Save'), [
                'class' => 'btn btn-primary',
                'icon'  => 'ti ti-device-floppy',
                'name'  => 'update',
            ]);
        }
        echo '</div>';

        Html::closeForm();

        if (self::isValid()) {
            echo '<h1>' . __s('API status', 'metabase') . '</h1>';
            $apiclient  = new PluginMetabaseAPIClient();
            $all_status = $apiclient->status();

            echo '<ul>';
            foreach ($all_status as $status_label => $status) {
                $color_png = 'greenbutton.png';
                if (!$status) {
                    $color_png = 'redbutton.png';
                }
                echo '<li>';
                echo Html::image($CFG_GLPI['root_doc'] . "/pics/$color_png");
                echo '&nbsp;' . $status_label;
                echo '</li>';
            }
            echo '</ul>';

            $error = $apiclient->getLastError();
            if ($canedit && count($error) > 0) {
                echo '<h1>' . __s('Last Error', 'metabase') . '</h1>';
                if (isset($error['exception'])) {
                    echo $error['exception'];
                } else {
                    // Messages are already escaped by __s()
                    echo '<ul>';
                    foreach ($error as $message) {
                        echo '<li>' . $message . '</li>';
                    }
                    echo '</ul>';
                }
            }

            echo "<div id='actions'>";
            if ($canedit) {
                echo "<form name='form' action='" . self::getFormUrl() . "' method='post'>";
            }

            echo '<h1>' . __s('Action(s)', 'metabase') . '</h1>';
            echo "<div class='btn-group-vertical'>";

            // If session is OK but database cannot be found, it has been probably deleted on metabase side
            $previousDbNotFound = $current_config['glpi_db_id'] != 0
             && $apiclient->checkSession()
             && false === $apiclient->getGlpiDatabase();

            if ($current_config['glpi_db_id'] == 0 || $previousDbNotFound) {
                if ($previousDbNotFound) {
                    echo '<p><strong>' . __s('Previously stored database is not existing anymore.', 'metabase') . '</strong></p>';
                }
                echo Html::submit(__s('Create GLPI database in local Metabase', 'metabase'), [
                    'name'  => 'create_database',
                    'icon'  => 'ti ti-database',
                    'class' => 'btn btn-outline-secondary',
                ]);

                $databases = $apiclient->getDatabases();
                if (is_array($databases) && array_key_exists('data', $databases) && count($databases['data']) > 0) {
                    echo __s('OR set an existing database: ', 'metabase');

                    Dropdown::showFromArray('db_id', array_column($databases['data'], 'name', 'id'));

                    echo Html::submit(__s('Set database', 'metabase'), [
                        'name'  => 'set_database',
                        'icon'  => 'ti ti-database-export',
                        'class' => 'btn btn-outline-secondary',
                    ]);
                }
            } elseif ($apiclient->checkSession()) {
                echo Html::hidden('glpi_db_id', ['value' => $current_config['glpi_db_id']]);

                if ($current_config['datamodel_done']) {
                    echo Html::submit(__s('Push reports and dashboards in Metabase', 'metabase'), [
                        'name'  => 'push_json',
                        'icon'  => 'ti ti-cloud-upload',
                        'class' => 'btn btn-outline-secondary',
                    ]);
                }

                echo Html::submit(__s('(Re)generate datamodel in Metabase', 'metabase'), [
                    'name'  => 'push_datamodel',
                    'icon'  => 'ti ti-relation-one-to-many',
                    'class' => 'btn btn-outline-secondary',
                ]);

                echo '<a href="' . $CFG_GLPI['root_doc'] . '/plugins/metabase/front/collections.php" class="btn btn-outline-secondary">'
                . "<i class='ti ti-chart-infographic'></i>"
                . '<span>' . __s('Show reports and dashboards specifications', 'metabase') . '</span>'
                . '</a>';
            }

            echo '</div>'; // .btn-group-vertical
            Html::closeForm();
            echo '</div>'; // #actions
        }
        echo '</div>'; // .metabase_config
    }

    public static function createGLPIDatabase()
    {
        $apiclient = new PluginMetabaseAPIClient();

        // Remove previous database configuration
        Config::setConfigurationValues(
            'plugin:metabase',
            [
                'glpi_db_id'     => 0,
                'datamodel_done' => 0,
            ],
        );

        $data = $apiclient->createGlpiDatabase();

        if ($data !== false) {
            self::setExistingDatabase($data['id']);

            return true;
        }

        return false;
    }

    public static function setExistingDatabase($db_id)
    {
        Config::setConfigurationValues('plugin:metabase', [
            'glpi_db_id' => $db_id,
        ]);
    }

    public static function createDataModel($db_id)
    {
        $api = new PluginMetabaseAPIClient();
        self::loadTablesAndFields($db_id);

        // detect foreign keys
        $fk_count = 0;
        $tables   = $_SESSION['metabase']['tables'];
        $fields   = $_SESSION['metabase']['fields'];
        foreach ($fields as $fieldname => $f_id_src) {
            [$table, $field] = explode('.', $fieldname);

            $fk_table = getTableNameForForeignKeyField($field);
            // create foreign key
            if ($fk_table !== '' && isset($tables[$fk_table]) && isset($fields[$fk_table . '.id'])) {
                $api->createForeignKey($f_id_src, $fields[$fk_table . '.id']);
                $fk_count++;
            }
        }

        Session::addMessageAfterRedirect("Foreign keys created: $fk_count");

        // map value for itilobjects harcoded fields
        $harcoded = $api->setItiObjectHardcodedMapping();

        // set config done
        if (
            $fk_count
            && $harcoded
        ) {
            Config::setConfigurationValues('plugin:metabase', [
                'datamodel_done' => 1,
            ]);
        }

        return true;
    }

    public static function loadTablesAndFields($db_id)
    {
        $api      = new PluginMetabaseAPIClient();
        $metadata = $api->getDatabaseMetadata($db_id);

        if (
            (!array_key_exists('tables', $metadata) || count($metadata['tables']) == 0)
            && (!array_key_exists(ERROR, $_SESSION['MESSAGE_AFTER_REDIRECT']) || count($_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR]) == 0)
        ) {
            Session::addMessageAfterRedirect('Issue with db metadata, no tables found. You should discard saved field values for this db in metabase databases administration.', true, ERROR);
        }

        //flat all tables and fields to have their id
        $tables = [];
        $fields = [];
        if (isset($metadata['tables'])) {
            foreach ($metadata['tables'] as $table) {
                $tables[$table['name']] = $table['id'];

                foreach ($table['fields'] as $field) {
                    $fields[$table['name'] . '.' . $field['name']] = $field['id'];
                }
            }
        }

        $_SESSION['metabase']['tables'] = $tables;
        $_SESSION['metabase']['fields'] = $fields;
    }

    public static function pushReports()
    {
        $current_config = self::getConfig();
        self::loadReports();
        self::loadTablesAndFields($current_config['glpi_db_id']);
        $api        = new PluginMetabaseAPIClient();
        $col_counts = 0;
        $rep_counts = 0;

        // create collections
        $collections      = array_unique(array_column($_SESSION['metabase']['reports'], 'collection'));
        $collections_keys = [];
        foreach ($collections as $collection) {
            if ($collection_id = $api->createOrGetCollection($collection)) {
                $col_counts++;
                $collections_keys[$collection] = $collection_id;
            }
        }

        Session::addMessageAfterRedirect("Collections created: $col_counts");

        // create reports (cards or questions in metabase)
        foreach ($_SESSION['metabase']['reports'] as &$report) {
            if (
                $report['card_id'] = $api->createOrUpdateCard($report['title'], [
                    'database_id'            => $current_config['glpi_db_id'],
                    'sql'                    => $report['sql'],
                    'collection_id'          => $collections_keys[$report['collection']],
                    'description'            => $report['description'],
                    'display'                => $report['display'],
                    'visualization_settings' => $report['visualization_settings'],
                    'template_tags'          => $report['template_tags'],
                ])
            ) {
                $rep_counts++;
            }
        }

        Session::addMessageAfterRedirect("questions created: $rep_counts");
    }

    public static function pushDashboards()
    {
        self::loadDashboards();
        $api       = new PluginMetabaseAPIClient();
        $dsh_count = 0;

        // Build collection "name to ID" mapping
        $collections      = $api->getCollections();
        $collections_keys = [];
        foreach ($collections as $collection) {
            $collections_keys[$collection['name']] = $collection['id'];
        }

        // create reports (cards or questions in metabase)
        foreach ($_SESSION['metabase']['dashboards'] as &$dashboard) {
            // Defines collection ID using "name to ID" mapping
            $dashboard['collection_id'] = $collections_keys[$dashboard['collection']];
            unset($dashboard['collection']);

            if ($dashboard['id'] = $api->createOrGetDashboard($dashboard['name'], $dashboard)) {
                $dsh_count++;

                // prepare parameters (tags)
                $dashboard_cfg = [];
                $r_index       = 0;
                foreach ($dashboard['reports'] as $report_key => &$report_cfg) {
                    if (isset($_SESSION['metabase']['reports'][$report_key]['card_id'])) {
                        $card_id = $_SESSION['metabase']['reports'][$report_key]['card_id'];

                        $report_cfg['card_id'] = (int) $card_id;

                        $r_index++;

                        $final_parameter_mapping = [];
                        if (isset($report_cfg['parameter_mappings'])) {
                            foreach ($report_cfg['parameter_mappings'] as $map_slug => $fieldname) {
                                $parameter_index = array_search(
                                    $map_slug,
                                    array_column($dashboard['parameters'], 'slug'),
                                );
                                $parameters_id             = $dashboard['parameters'][$parameter_index]['id'];
                                $final_parameter_mapping[] = [
                                    'card_id'      => (int) $card_id,
                                    'parameter_id' => $parameters_id,
                                    'target'       => [
                                        'dimension',
                                        [
                                            'template-tag',
                                            $map_slug,
                                        ],
                                    ],
                                ];
                            }
                        }
                        $report_cfg['parameter_mappings'] = $final_parameter_mapping;

                        $dashboard_cfg[] = $report_cfg;
                    } else {
                        Session::addMessageAfterRedirect("Report not found: $report_key");
                    }
                }
                $api->setDashboardCards($dashboard['id'], ['cards' => $dashboard_cfg]);
            }
        }

        Session::addMessageAfterRedirect("Dashboards created: $dsh_count");
    }

    public static function loadReports()
    {
        return self::loadDir(PLUGINMETABASE_REPORTS_DIR, 'reports');
    }

    public static function loadDashboards()
    {
        return self::loadDir(PLUGINMETABASE_DASHBOARDS_DIR, 'dashboards');
    }

    public static function loadDir($path = '', $session_key = '')
    {
        $_SESSION['metabase'][$session_key] = [];
        $iterator                           = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
        $success                            = true;
        foreach ($iterator as $file) {
            if ($file->isFile() && 'json' === $file->getExtension()) {
                $json = file_get_contents($file->getPathname());
                if (($report_array = json_decode($json, true))) {
                    $_SESSION['metabase'][$session_key][$file->getBasename('.json')] = $report_array;
                } else {
                    Session::addMessageAfterRedirect(sprintf(
                        __s('Cannot validate json for file %s'),
                        $file->getPathname(),
                    ));
                    $success = false;
                }
            }
        }

        return $success;
    }

    public static function displayQuestionJson($question_id)
    {
        $apiclient = new PluginMetabaseAPIClient();
        $card      = $apiclient->getCard($question_id);
        $extract   = [
            'title'       => $card['name'],
            'description' => $card['description'],
            'collection'  => $card['collection']['name'] ?? '',
            'display'                => $card['display'],
            'visualization_settings' => $card['visualization_settings'],
            'template_tags'          => [],
            // Metabase MBQL 5 moved the native query out of
            // dataset_query.native.query into dataset_query.stages[0].native.
            'sql'                    => $card['dataset_query']['native']['query']
                                        ?? $card['dataset_query']['stages'][0]['native'],
        ];

        $template_tags = $card['dataset_query']['native']['template-tags']
                        ?? $card['dataset_query']['stages'][0]['template-tags']
                        ?? [];
        foreach ($template_tags as $tag_name => $tag) {
            $extract['template_tags'][$tag_name] = [
                'type'         => $tag['type'],
                'display_name' => $tag['display-name'],
            ];

            if (isset($tag['default'])) {
                $extract['template_tags'][$tag_name]['default'] = $tag['default'];
            }

            if (isset($tag['required'])) {
                $extract['template_tags'][$tag_name]['required'] = (bool) $tag['required'];
            }

            if (isset($tag['widget-type'])) {
                $extract['template_tags'][$tag_name]['widget_type'] = $tag['widget-type'];
            }

            if (isset($tag['dimension'][1])) {
                $extract['template_tags'][$tag_name]['field']
                = array_search($tag['dimension'][1], $_SESSION['metabase']['fields']);
            }
        }

        self::displayPrettyJson($extract);
    }

    public static function displayDashboardJson($dashboard_id)
    {
        $apiclient = new PluginMetabaseAPIClient();
        $dashboard = $apiclient->getDashboard($dashboard_id);

        $extract = [
            'name'        => $dashboard['name'],
            'description' => $dashboard['description'],
            'reports'     => [],
            'parameters'  => [],
        ];

        $parameters_id = [];
        foreach ($dashboard['parameters'] as $parameter) {
            $extract['parameters'][] = [
                'default' => $parameter['default'] ?? '',
                'name' => $parameter['name'],
                'slug' => $parameter['slug'],
                'type' => $parameter['type'],
            ];

            $parameters_id[$parameter['id']] = $parameter['slug'];
        }

        // Metabase renamed 'ordered_cards' to 'dashcards' in newer API versions.
        $dashcards = $dashboard['dashcards'] ?? $dashboard['ordered_cards'] ?? [];
        foreach ($dashcards as $card) {
            // MBQL 5 replaced the top-level dataset_query.type === 'native'
            // flag with a dataset_query.stages[0].native structure.
            $is_native = isset($card['card']['dataset_query']['type'])
                ? $card['card']['dataset_query']['type'] === 'native'
                : isset($card['card']['dataset_query']['stages'][0]['native']);

            if (
                isset($card['card_id']) // only question (TODO support markdown cards)
                && $is_native
            ) { // only native questions
                $key = null;
                foreach ($_SESSION['metabase']['reports'] ?? [] as $session_key => $session_report) {
                    if ($session_report['title'] === $card['card']['name']) {
                        $key = $session_key;
                    }
                }

                if ($key !== null) {
                    $extract['reports'][$key] = [
                        'col'   => $card['col'],
                        'row'   => $card['row'],
                        'sizeX' => $card['sizeX'] ?? $card['size_x'],
                        'sizeY' => $card['sizeY'] ?? $card['size_y'],
                    ];

                    foreach ($card['parameter_mappings'] as $mapping) {
                        $mapping_key = $mapping['target'][1][1];
                        $field_id    = $card['card']['dataset_query']['native']['template-tags'][$mapping_key]['dimension'][1]
                                      ?? $card['card']['dataset_query']['stages'][0]['template-tags'][$mapping_key]['dimension'][1];
                        $field_name = array_search($field_id, $_SESSION['metabase']['fields']);
                        if ($field_name !== false) {
                            $extract['reports'][$key]['parameter_mappings']
                            [$parameters_id[$mapping['parameter_id']]] = $field_name;
                        }
                    }
                }
            }
        }

        self::displayPrettyJson($extract);
    }

    public static function displayPrettyJson($array = [])
    {
        echo Html::css('lib/prism/prism.css');
        echo Html::script('lib/prism/prism.js');

        echo "<pre><code class='language-json'>";
        echo preg_replace(
            "/(^|\G) {4}/m",
            '   ', // replace indentation from 4 to 3 spaces
            json_encode($array, JSON_PRETTY_PRINT
                                          + JSON_UNESCAPED_UNICODE
                                          + JSON_UNESCAPED_SLASHES),
        );
        echo '</code></pre>';
    }

    /**
     * Show a single config field
     * Generic method who call the different GLPI function to display a field
     *
     * @param  array  $options a list of options:
     *                            - inputtype (string), can be
     *                               * text
     *                               * password
     *                               * yesno
     *                               * dropdown
     *                            - itemtype (only for input=dropdown)
     *                            - label, <label> tag to append to the field
     *                            - attrs, an array containing html attributes
     * @return string the html
     */
    public static function showField($options = [])
    {
        $rand            = mt_rand();
        $default_options = [
            'inputtype' => 'text',
            'itemtype'  => '',
            'label'     => '',
            'help'      => '',
            'attrs'     => [
                'name'        => '',
                'value'       => '',
                'placeholder' => '',
                'style'       => 'width:50%;',
                'id'          => "metabaseconfig_field_$rand",
                'class'       => 'metabase_input form-control',
                'required'    => 'required',
                'on_change'   => '',
            ],
        ];
        $options = array_replace_recursive($default_options, $options);

        if ($options['attrs']['required'] === false) {
            unset($options['attrs']['required']);
        }

        $out = '';
        $out .= "<div class='metabase_field'>";

        // call the field according to its type
        switch ($options['inputtype']) {
            default:
            case 'text':
                $out .= Html::input('fakefield', ['style' => 'display:none;']);
                $out .= Html::input($options['attrs']['name'], $options['attrs']);
                break;

            case 'password':
                $out .= "<input type='password' name='fakefield' style='display:none;'>";
                $out .= "<input type='password'";
                foreach ($options['attrs'] as $key => $value) {
                    $out .= "$key='$value' ";
                }
                $out .= '>';
                break;

            case 'yesno':
                $options['attrs']['display'] = false;
                $out .= Dropdown::showYesNo($options['attrs']['name'], $options['attrs']['value'], -1, $options['attrs']);
                break;

            case 'dropdown':
                $options['attrs']['display'] = false;
                $out .= Dropdown::show($options['itemtype'], $options['attrs']);
                break;

            case 'number':
                $options['attrs']['display'] = false;
                $out .= Dropdown::showNumber($options['attrs']['name'], $options['attrs']);
                break;
        }

        $out .= "<label class='metabase_label' for='{$options['attrs']['id']}'>
              {$options['label']}</label>";

        if (strlen($options['help']) !== 0) {
            $out .= "<i class='fa metabase_help fa-info-circle' title='{$options['help']}'></i>";
        }

        $out .= '</div>';

        return $out;
    }

    /**
     * Check if current saved config is valid
     * @param  boolean $with_api also check api status
     * @return boolean
     */
    public static function isValid($with_api = false)
    {
        $current_config = self::getConfig();
        $valid_config   = (!empty($current_config['host'])
                        && !empty($current_config['username'])
                        && !empty($current_config['password']));

        $valid_api = true;
        if ($with_api) {
            $apiclient = new PluginMetabaseAPIClient();
            $apiclient->connect();
            $valid_api = !in_array(false, $apiclient->status());
        }

        return ($valid_config && $valid_api);
    }

    /**
     * Hook called when updating plugin configuration.
     *
     * @param array $input
     * @return array
     * @see Config::prepareInputForUpdate()
     */
    public static function configUpdate($input)
    {
        if (isset($input['password'])) {
            if (empty($input['password'])) {
                unset($input['password']);
            } else {
                // Remove existing metabase session token to force reconnection
                unset($_SESSION['metabase']['session_token']);
            }
        }

        if (isset($input['embedded_token']) && empty($input['embedded_token'])) {
            unset($input['embedded_token']);
        }

        return $input;
    }

    /**
     * Database table installation for the item type
     *
     * @param Migration $migration
     * @return boolean True on success
     */
    public static function install(Migration $migration)
    {
        $current_config = self::getConfig();

        // Encrypt password with sodium if previously stored without sodium encryption
        if (!array_key_exists('is_password_sodium_encrypted', $current_config) || !$current_config['is_password_sodium_encrypted']) {
            if (!empty($current_config['password'])) {
                $key = new GLPIKey();
                if (array_key_exists('is_password_random_encrypted', $current_config) && $current_config['is_password_random_encrypted']) {
                    // Decrypt using randomized key
                    $current_config['password'] = $key->decryptUsingLegacyKey($current_config['password'], $key->getLegacyKey());
                } elseif (array_key_exists('is_password_encrypted', $current_config) && $current_config['is_password_encrypted']) {
                    // Decrypt using GLPIKEY
                    $current_config['password'] = $key->decryptUsingLegacyKey($current_config['password'], GLPIKEY);
                }
                Config::setConfigurationValues(
                    'plugin:metabase',
                    [
                        'password' => $current_config['password'],
                    ],
                );
            }

            // Add flag in config to prevent re-encrypt
            Config::setConfigurationValues('plugin:metabase', ['is_password_sodium_encrypted' => 1]);
            Config::deleteConfigurationValues('plugin:metabase', ['is_password_encrypted', 'is_password_random_encrypted']);
        }

        // Encrypt embedded_token, previously stored in plain text
        if (!array_key_exists('is_embedded_token_encrypted', $current_config) || !$current_config['is_embedded_token_encrypted']) {
            if (!empty($current_config['embedded_token'])) {
                $current_config['embedded_token'] = (new GLPIKey())->encrypt($current_config['embedded_token']);
                Config::setConfigurationValues(
                    'plugin:metabase',
                    [
                        'embedded_token' => $current_config['embedded_token'],
                    ],
                );
            }

            // Add flag in config to prevent re-encrypt
            Config::setConfigurationValues('plugin:metabase', ['is_embedded_token_encrypted' => 1]);
        }

        // fill config table with default values if missing
        foreach (
            [
                // api access
                'host'           => '',
                'port'           => 3000,
                'username'       => '',
                'password'       => '',
                'glpi_db_id'     => 0,
                'datamodel_done' => 0,
                'embedded_token' => '',
                'metabase_url'   => '',
                'use_proxy'      => 1,
                'timeout'        => 30,
            ] as $key => $value
        ) {
            if (!isset($current_config[$key])) {
                Config::setConfigurationValues('plugin:metabase', [$key => $value]);
            }
        }

        return true;
    }

    /**
     * Database table uninstallation for the item type
     *
     * @return boolean True on success
     */
    public static function uninstall()
    {
        $config = new Config();
        $config->deleteByCriteria(['context' => 'plugin:metabase']);

        return true;
    }

    public static function getIcon()
    {
        return "ti ti-hexagon-letter-m";
    }
}
