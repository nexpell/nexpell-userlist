<?php

if (!function_exists('safe_query')) {
    die('Access denied');
}

global $plugin;

PluginInstallerHelper::install([

    'modulname'  => 'userlist',
    'name'       => 'Userlist',
    'version'    => (string)($plugin['version'] ?? '0.0.0'),
    'author'     => 'T-Seven',
    'website'    => 'https://www.nexpell.de',
    'path'       => 'includes/plugins/userlist/',

    'admin_file' => 'admin_userlist',
    'index_link' => 'userlist,userlist_squads',
    'sidebar'    => 'deactivated',

    'languages' => [
        'plugin_info_userlist' => [
            'de' => 'Mit diesem Plugin könnt ihr registrierte Benutzer anzeigen lassen.',
            'en' => 'With this plugin you can display your registered users.',
            'it' => 'Con questo plugin puoi visualizzare la lista dei tuoi utenti registrati.'
        ]
    ],

    'permissions' => [
        'userlist'
    ],

    'widgets' => [
        [
            'widget_key'    => 'widget_useronline_content',
            'title'         => 'User Online Content',
            'description'   => 'Shows currently online users.',
            'allowed_zones' => 'maintop,mainbottom'
        ],
        [
            'widget_key'    => 'widget_memberslist_content',
            'title'         => 'User Memberlist',
            'description'   => 'Shows a member list.',
            'allowed_zones' => 'maintop,mainbottom'
        ],
        [
            'widget_key'    => 'widget_userlist_squads_content',
            'title'         => 'Squad / Team Übersicht',
            'description'   => 'Gruppiert Mitglieder nach Squad, Abteilung oder Team.',
            'allowed_zones' => 'maintop,mainbottom'
        ]
    ],

    'admin_navigation' => [
        [
            'url'   => 'admincenter.php?site=admin_userlist',
            'catID' => 3,
            'sort'  => 1,
            'labels' => [
                'de' => 'Userliste-Einstellungen',
                'en' => 'User List Settings',
                'it' => 'Impostazioni elenco utenti'
            ]
        ]
    ],

    'website_navigation' => [
        [
            'url'        => 'index.php?site=userlist',
            'mnavID'     => 3,
            'sort'       => 1,
            'indropdown' => 1,
            'labels' => [
                'de' => 'Mitglieder',
                'en' => 'Members',
                'it' => 'Membri'
            ]
        ]
    ]

]);

require_once __DIR__ . '/userlist-functions.php';
userlist_ensure_schema($_database);

safe_query("CREATE TABLE IF NOT EXISTS plugins_userlist_settings (
    id int(11) NOT NULL AUTO_INCREMENT,
    users_per_page INT DEFAULT 10,
    users_widget_count INT DEFAULT 5,
    widget_show_online TINYINT(1) DEFAULT 1,
    widget_sort ENUM('lastlogin','registerdate','username') DEFAULT 'lastlogin',
    show_avatars TINYINT(1) DEFAULT 1,
    show_roles TINYINT(1) DEFAULT 1,
    show_website TINYINT(1) DEFAULT 1,
    show_lastlogin TINYINT(1) DEFAULT 1,
    show_online_status TINYINT(1) DEFAULT 1,
    show_registerdate TINYINT(1) DEFAULT 1,
    default_sort ENUM('username','registerdate','lastlogin','is_online','website') DEFAULT 'username',
    default_order ENUM('ASC','DESC') DEFAULT 'ASC',
    enable_search TINYINT(1) DEFAULT 1,
    enable_role_filter TINYINT(1) DEFAULT 1,
    default_role VARCHAR(100) DEFAULT '',
    pagination_style ENUM('simple','full') DEFAULT 'full',
    table_style ENUM('striped','bordered','compact') DEFAULT 'striped',
    avatar_size ENUM('small','medium','large') DEFAULT 'small',
    highlight_online_users TINYINT(1) DEFAULT 1,
    PRIMARY KEY (id)
) AUTO_INCREMENT=1
  DEFAULT CHARSET=utf8");

safe_query("INSERT IGNORE INTO plugins_userlist_settings
    (id, users_per_page, users_widget_count, widget_show_online, widget_sort, show_avatars, show_roles, show_website, show_lastlogin, show_online_status, show_registerdate, default_sort, default_order, enable_search, enable_role_filter, default_role, pagination_style, table_style, avatar_size, highlight_online_users)
VALUES
    (1, 10, 5, 1, 'lastlogin', 1, 1, 1, 1, 1, 1, 'username', 'ASC', 1, 1, '', 'full', 'striped', 'small', 1)");
