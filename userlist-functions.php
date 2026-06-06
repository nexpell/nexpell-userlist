<?php
declare(strict_types=1);

if (!function_exists('userlist_ensure_schema')) {
    function userlist_ensure_schema(mysqli $database): void
    {
        static $done = false;
        if ($done) {
            return;
        }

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
        ) AUTO_INCREMENT=1 DEFAULT CHARSET=utf8");

        $columns = [
            'profile_mode' => "ALTER TABLE plugins_userlist_settings ADD COLUMN profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club' AFTER highlight_online_users",
            'show_profile_fields' => "ALTER TABLE plugins_userlist_settings ADD COLUMN show_profile_fields TINYINT(1) NOT NULL DEFAULT 1 AFTER profile_mode",
            'show_squad_widget' => "ALTER TABLE plugins_userlist_settings ADD COLUMN show_squad_widget TINYINT(1) NOT NULL DEFAULT 1 AFTER show_profile_fields",
            'default_squad_label' => "ALTER TABLE plugins_userlist_settings ADD COLUMN default_squad_label VARCHAR(100) NOT NULL DEFAULT '' AFTER show_squad_widget",
        ];
        foreach ($columns as $column => $sql) {
            $res = safe_query("SHOW COLUMNS FROM plugins_userlist_settings LIKE '" . mysqli_real_escape_string($database, $column) . "'");
            if (!$res || mysqli_num_rows($res) === 0) {
                safe_query($sql);
            }
        }

        safe_query("INSERT IGNORE INTO plugins_userlist_settings
            (id, users_per_page, users_widget_count, widget_show_online, widget_sort, show_avatars, show_roles, show_website, show_lastlogin, show_online_status, show_registerdate, default_sort, default_order, enable_search, enable_role_filter, default_role, pagination_style, table_style, avatar_size, highlight_online_users, profile_mode, show_profile_fields, show_squad_widget)
            VALUES
            (1, 10, 5, 1, 'lastlogin', 1, 1, 1, 1, 1, 1, 'username', 'ASC', 1, 1, '', 'full', 'striped', 'small', 1, 'club', 1, 1)");

        safe_query("
            UPDATE settings_plugins
            SET index_link = CASE
                WHEN FIND_IN_SET('userlist_squads', REPLACE(COALESCE(index_link, ''), ' ', '')) > 0 THEN index_link
                WHEN COALESCE(index_link, '') = '' THEN 'userlist,userlist_squads'
                ELSE CONCAT(COALESCE(index_link, ''), ',userlist_squads')
            END
            WHERE modulname = 'userlist'
        ");

        safe_query("CREATE TABLE IF NOT EXISTS plugins_userlist_profiles (
            userID INT(11) NOT NULL,
            squad_name VARCHAR(120) NOT NULL DEFAULT '',
            member_position VARCHAR(120) NOT NULL DEFAULT '',
            member_tag VARCHAR(120) NOT NULL DEFAULT '',
            member_status ENUM('active','inactive','trial','staff') NOT NULL DEFAULT 'active',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (userID),
            KEY idx_userlist_profile_squad (squad_name),
            KEY idx_userlist_profile_status (member_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        safe_query("CREATE TABLE IF NOT EXISTS plugins_userlist_profile_options (
            optionID INT(11) NOT NULL AUTO_INCREMENT,
            profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club',
            option_type ENUM('squad','position','tag') NOT NULL,
            label VARCHAR(160) NOT NULL,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (optionID),
            UNIQUE KEY uniq_userlist_profile_option (profile_mode, option_type, label),
            KEY idx_userlist_profile_option_type_sort (profile_mode, option_type, sort_order, label)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        safe_query("CREATE TABLE IF NOT EXISTS plugins_userlist_team_assets (
            assetID INT(11) NOT NULL AUTO_INCREMENT,
            profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club',
            squad_name VARCHAR(160) NOT NULL,
            image_path VARCHAR(255) NOT NULL DEFAULT '',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (assetID),
            UNIQUE KEY uniq_userlist_team_asset (profile_mode, squad_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        safe_query("CREATE TABLE IF NOT EXISTS plugins_userlist_mode_texts (
            textID INT(11) NOT NULL AUTO_INCREMENT,
            profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club',
            text_key VARCHAR(80) NOT NULL,
            content TEXT NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (textID),
            UNIQUE KEY uniq_userlist_mode_text (profile_mode, text_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $profileOptionModeColumn = safe_query("SHOW COLUMNS FROM plugins_userlist_profile_options LIKE 'profile_mode'");
        if (!$profileOptionModeColumn || mysqli_num_rows($profileOptionModeColumn) === 0) {
            safe_query("ALTER TABLE plugins_userlist_profile_options ADD COLUMN profile_mode ENUM('club','business','gaming','general') NOT NULL DEFAULT 'club' AFTER optionID");
        }
        $profileOptionUnique = safe_query("
            SELECT GROUP_CONCAT(Column_name ORDER BY Seq_in_index SEPARATOR ',') AS cols
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'plugins_userlist_profile_options'
              AND INDEX_NAME = 'uniq_userlist_profile_option'
        ");
        $profileOptionUniqueCols = '';
        if ($profileOptionUnique && ($indexRow = mysqli_fetch_assoc($profileOptionUnique))) {
            $profileOptionUniqueCols = (string)($indexRow['cols'] ?? '');
        }
        if ($profileOptionUniqueCols !== 'profile_mode,option_type,label') {
            if ($profileOptionUniqueCols !== '') {
                safe_query("ALTER TABLE plugins_userlist_profile_options DROP INDEX uniq_userlist_profile_option");
            }
            safe_query("ALTER TABLE plugins_userlist_profile_options ADD UNIQUE KEY uniq_userlist_profile_option (profile_mode, option_type, label)");
        }

        safe_query("INSERT IGNORE INTO plugins_userlist_profile_options (profile_mode, option_type, label, sort_order)
            SELECT 'club', 'squad', squad_name, 100 FROM plugins_userlist_profiles WHERE squad_name <> ''");
        safe_query("INSERT IGNORE INTO plugins_userlist_profile_options (profile_mode, option_type, label, sort_order)
            SELECT 'club', 'position', member_position, 100 FROM plugins_userlist_profiles WHERE member_position <> ''");
        safe_query("INSERT IGNORE INTO plugins_userlist_profile_options (profile_mode, option_type, label, sort_order)
            SELECT 'club', 'tag', member_tag, 100 FROM plugins_userlist_profiles WHERE member_tag <> ''");

        safe_query("INSERT INTO settings_widgets
            (widget_key, title, modulname, plugin, description, allowed_zones, active, version, created_at)
        VALUES
            ('widget_userlist_squads_content', 'Squad / Team Uebersicht', 'userlist', 'userlist', 'Gruppiert Mitglieder nach Squad, Abteilung oder Team.', 'maintop,mainbottom', 1, '1.0.0', NOW())
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            modulname = VALUES(modulname),
            plugin = VALUES(plugin),
            description = VALUES(description),
            allowed_zones = VALUES(allowed_zones),
            active = VALUES(active),
            version = VALUES(version)");

        $done = true;
    }
}

if (!function_exists('userlist_h')) {
    function userlist_h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('userlist_mode_labels')) {
    function userlist_mode_labels(): array
    {
        return [
            'club' => 'Verein',
            'business' => 'Business',
            'gaming' => 'Gaming',
            'general' => 'Allgemein',
        ];
    }
}

if (!function_exists('userlist_valid_mode')) {
    function userlist_valid_mode(string $mode): string
    {
        return array_key_exists($mode, userlist_mode_labels()) ? $mode : 'club';
    }
}

if (!function_exists('userlist_context_labels')) {
    function userlist_context_labels(?string $mode = null): array
    {
        $mode = userlist_valid_mode($mode ?? 'club');
        $labels = [
            'club' => [
                'title' => 'Mitglieder',
                'kicker' => 'Verein',
                'role' => 'Rolle',
                'squad' => 'Team / Abteilung',
                'position' => 'Position / Funktion',
                'tag' => 'Mitgliedsnummer',
                'status' => 'Status',
                'empty_squad' => 'Ohne Team',
            ],
            'business' => [
                'title' => 'Team',
                'kicker' => 'Business',
                'role' => 'Rolle',
                'squad' => 'Abteilung',
                'position' => 'Position / Jobtitel',
                'tag' => 'Kontakt / Durchwahl',
                'status' => 'Status',
                'empty_squad' => 'Ohne Abteilung',
            ],
            'gaming' => [
                'title' => 'Squads',
                'kicker' => 'Gaming',
                'role' => 'Rolle',
                'squad' => 'Squad / Team',
                'position' => 'Ingame-Rolle',
                'tag' => 'Gamertag / Main',
                'status' => 'Roster-Status',
                'empty_squad' => 'Ohne Squad',
            ],
            'general' => [
                'title' => 'Personen',
                'kicker' => 'Uebersicht',
                'role' => 'Rolle',
                'squad' => 'Gruppe',
                'position' => 'Funktion',
                'tag' => 'Zusatzinfo',
                'status' => 'Status',
                'empty_squad' => 'Ohne Gruppe',
            ],
        ];
        return $labels[$mode];
    }
}

if (!function_exists('userlist_status_labels')) {
    function userlist_status_labels(): array
    {
        return [
            'active' => 'Aktiv',
            'inactive' => 'Inaktiv',
            'trial' => 'Probe / Trial',
            'staff' => 'Staff / Leitung',
        ];
    }
}

if (!function_exists('userlist_default_squad_intro')) {
    function userlist_default_squad_intro(string $profileMode = 'club'): string
    {
        $profileMode = userlist_valid_mode($profileMode);
        $texts = [
            'club' => 'Hier sehen Sie alle Mitglieder, die einem Team, einer Abteilung oder einer Funktion im Verein zugeordnet sind. So bleiben Verantwortlichkeiten und Gruppen schnell erfassbar.',
            'business' => 'Hier werden alle Personen nach Abteilung oder Team gebündelt. So erhalten Besucher einen klaren Überblick über Ansprechpartner, Rollen und Zuständigkeiten.',
            'gaming' => 'Hier werden nur Mitglieder angezeigt, die einem Squad oder Team zugeordnet sind. Roster, Rollen und Mains bleiben dadurch auf einen Blick übersichtlich.',
            'general' => 'Hier werden Personen nach Gruppen gebündelt dargestellt. So bleiben Zugehörigkeiten, Funktionen und Zusatzinfos klar strukturiert.',
        ];
        return $texts[$profileMode];
    }
}

if (!function_exists('userlist_load_mode_text')) {
    function userlist_load_mode_text(mysqli $database, string $profileMode, string $textKey, string $fallback = ''): string
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        $modeSql = mysqli_real_escape_string($database, $profileMode);
        $keySql = mysqli_real_escape_string($database, $textKey);
        $res = safe_query("SELECT content FROM plugins_userlist_mode_texts WHERE profile_mode = '{$modeSql}' AND text_key = '{$keySql}' LIMIT 1");
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            $content = trim((string)($row['content'] ?? ''));
            if ($content !== '') {
                return $content;
            }
        }
        return $fallback;
    }
}

if (!function_exists('userlist_save_mode_text')) {
    function userlist_save_mode_text(mysqli $database, string $profileMode, string $textKey, string $content): void
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        $content = trim($content);
        $stmt = $database->prepare("
            INSERT INTO plugins_userlist_mode_texts (profile_mode, text_key, content)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                content = VALUES(content),
                updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('sss', $profileMode, $textKey, $content);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('userlist_profile_option_types')) {
    function userlist_profile_option_types(array $contextLabels): array
    {
        return [
            'squad' => (string)($contextLabels['squad'] ?? 'Squad / Team'),
            'position' => (string)($contextLabels['position'] ?? 'Ingame-Rolle'),
            'tag' => (string)($contextLabels['tag'] ?? 'Gamertag / Main'),
        ];
    }
}

if (!function_exists('userlist_load_profile_options')) {
    function userlist_load_profile_options(mysqli $database, string $profileMode = 'club'): array
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        $options = [
            'squad' => [],
            'position' => [],
            'tag' => [],
        ];
        $modeSql = mysqli_real_escape_string($database, $profileMode);
        $res = safe_query("SELECT option_type, label FROM plugins_userlist_profile_options WHERE profile_mode = '{$modeSql}' ORDER BY option_type, sort_order, label");
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $type = (string)($row['option_type'] ?? '');
            $label = trim((string)($row['label'] ?? ''));
            if (isset($options[$type]) && $label !== '') {
                $options[$type][] = $label;
            }
        }

        if ($profileMode !== 'club' && !array_filter($options)) {
            $res = safe_query("SELECT option_type, label FROM plugins_userlist_profile_options WHERE profile_mode = 'club' ORDER BY option_type, sort_order, label");
            while ($res && ($row = mysqli_fetch_assoc($res))) {
                $type = (string)($row['option_type'] ?? '');
                $label = trim((string)($row['label'] ?? ''));
                if (isset($options[$type]) && $label !== '') {
                    $options[$type][] = $label;
                }
            }
        }
        return $options;
    }
}

if (!function_exists('userlist_save_profile_options')) {
    function userlist_save_profile_options(mysqli $database, array $postedOptions, string $profileMode = 'club'): void
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        $stmt = $database->prepare("
            INSERT INTO plugins_userlist_profile_options (profile_mode, option_type, label, sort_order)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                sort_order = VALUES(sort_order),
                updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return;
        }

        $modeSql = mysqli_real_escape_string($database, $profileMode);
        safe_query("DELETE FROM plugins_userlist_profile_options WHERE profile_mode = '{$modeSql}'");

        foreach (['squad', 'position', 'tag'] as $type) {
            $values = is_array($postedOptions[$type] ?? null) ? $postedOptions[$type] : [];
            $seen = [];
            $sort = 0;
            foreach ($values as $value) {
                $label = trim((string)$value);
                if ($label === '') {
                    continue;
                }
                $key = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $sort += 10;
                $stmt->bind_param('sssi', $profileMode, $type, $label, $sort);
                $stmt->execute();
            }
        }
        $stmt->close();
    }
}

if (!function_exists('userlist_load_team_images')) {
    function userlist_load_team_images(mysqli $database, string $profileMode = 'club'): array
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        $modeSql = mysqli_real_escape_string($database, $profileMode);
        $images = [];
        $res = safe_query("SELECT squad_name, image_path FROM plugins_userlist_team_assets WHERE profile_mode = '{$modeSql}' AND image_path <> ''");
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $squad = trim((string)($row['squad_name'] ?? ''));
            $image = trim((string)($row['image_path'] ?? ''));
            if ($squad !== '' && $image !== '') {
                $images[$squad] = $image;
            }
        }
        return $images;
    }
}

if (!function_exists('userlist_save_team_images')) {
    function userlist_save_team_images(mysqli $database, array $files, array $labels, string $profileMode = 'club'): void
    {
        userlist_ensure_schema($database);
        $profileMode = userlist_valid_mode($profileMode);
        if (empty($files['name']) || !is_array($files['name'])) {
            return;
        }

        $uploadDir = __DIR__ . '/images/teams';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            return;
        }

        $stmt = $database->prepare("
            INSERT INTO plugins_userlist_team_assets (profile_mode, squad_name, image_path)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                image_path = VALUES(image_path),
                updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            return;
        }

        foreach ($files['name'] as $key => $name) {
            $squadName = trim((string)($labels[$key] ?? ''));
            $tmpName = (string)($files['tmp_name'][$key] ?? '');
            $error = (int)($files['error'][$key] ?? UPLOAD_ERR_NO_FILE);
            if ($squadName === '' || $error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($error !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName)) {
                continue;
            }

            $info = @getimagesize($tmpName);
            if (!$info || empty($info['mime'])) {
                continue;
            }
            $extensions = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            $mime = (string)$info['mime'];
            if (!isset($extensions[$mime])) {
                continue;
            }

            $filename = $profileMode . '-' . md5($squadName) . '-' . time() . '.' . $extensions[$mime];
            $target = $uploadDir . '/' . $filename;
            if (!move_uploaded_file($tmpName, $target)) {
                continue;
            }

            $imagePath = '/includes/plugins/userlist/images/teams/' . $filename;
            $stmt->bind_param('sss', $profileMode, $squadName, $imagePath);
            $stmt->execute();
        }
        $stmt->close();
    }
}

if (!function_exists('userlist_render_option_select')) {
    function userlist_render_option_select(string $name, string $currentValue, array $options, string $emptyLabel): string
    {
        $currentValue = trim($currentValue);
        $html = '<select class="form-select form-select-sm" name="' . userlist_h($name) . '">';
        $html .= '<option value="">' . userlist_h($emptyLabel) . '</option>';
        $hasCurrent = $currentValue === '';
        foreach ($options as $option) {
            $option = trim((string)$option);
            if ($option === '') {
                continue;
            }
            if ($option === $currentValue) {
                $hasCurrent = true;
            }
            $html .= '<option value="' . userlist_h($option) . '"' . ($option === $currentValue ? ' selected' : '') . '>' . userlist_h($option) . '</option>';
        }
        if (!$hasCurrent) {
            $html .= '<option value="' . userlist_h($currentValue) . '" selected>' . userlist_h($currentValue) . '</option>';
        }
        $html .= '</select>';
        return $html;
    }
}

if (!function_exists('userlist_load_settings')) {
    function userlist_load_settings(mysqli $database): array
    {
        userlist_ensure_schema($database);
        $res = safe_query("SELECT * FROM plugins_userlist_settings WHERE id=1 LIMIT 1");
        $settings = ($res && mysqli_num_rows($res) > 0) ? mysqli_fetch_assoc($res) : [];
        return is_array($settings) ? $settings : [];
    }
}

if (!function_exists('userlist_profile_mode')) {
    function userlist_profile_mode(array $settings): string
    {
        return userlist_valid_mode((string)($settings['profile_mode'] ?? 'club'));
    }
}
