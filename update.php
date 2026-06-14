<?php

if (!function_exists('safe_query')) {
    die('Access denied');
}

global $_database, $modulname, $version, $plugin;

$modulname = 'userlist';
$version = isset($plugin['version']) ? (string)$plugin['version'] : ($version ?? '0.0.0');

$installedNameResult = safe_query("SHOW COLUMNS FROM settings_plugins_installed LIKE 'name'");
if (!$installedNameResult || mysqli_num_rows($installedNameResult) === 0) {
    safe_query("
        ALTER TABLE settings_plugins_installed
        ADD COLUMN name VARCHAR(255) NOT NULL DEFAULT '' AFTER id
    ");
}

require __DIR__ . '/install.php';

safe_query("UPDATE settings_widgets_positions
    SET widget_key = 'widget_useronline_content',
        title = 'User Online Content',
        position = CASE
            WHEN position IN ('left', 'right') THEN 'mainbottom'
            ELSE position
        END
    WHERE widget_key IN ('widget_lastregistered_sidebar', 'widget_useronline_sidebar')");

safe_query("DELETE FROM settings_widgets WHERE widget_key IN ('widget_lastregistered_sidebar', 'widget_useronline_sidebar')");
