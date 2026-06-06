<?php

// Session absichern
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use nexpell\LanguageService;
use nexpell\RoleManager;
use nexpell\SeoUrlHandler;

global $languageService;

use nexpell\AccessControl;
// Den Admin-Zugriff für das Modul überprüfen
AccessControl::checkAdminAccess('userlist');

require_once __DIR__ . '/../userlist-functions.php';
userlist_ensure_schema($_database);

$result = $_database->query("SELECT * FROM plugins_userlist_settings LIMIT 1");
if ($result && $result->num_rows > 0) {
    $config = $result->fetch_assoc();
} else {
    // Defaults
    $config = [
        'users_per_page' => 20,
        'users_widget_count' => 5,
        'widget_show_online' => 1,
        'widget_sort' => 'lastlogin',
        'show_avatars' => 1,
        'show_roles' => 1,
        'show_website' => 1,
        'show_lastlogin' => 1,
        'show_online_status' => 1,
        'show_registerdate' => 1,
        'default_sort' => 'username',
        'default_order' => 'ASC',
        'enable_search' => 1,
        'enable_role_filter' => 1,
        'default_role' => '',
        'pagination_style' => 'full',
        'table_style' => 'striped',
        'avatar_size' => 'small',
        'highlight_online_users' => 1,
        'profile_mode' => 'club',
        'show_profile_fields' => 1,
        'show_squad_widget' => 1,
        'default_squad_label' => '',
    ];

    // Defaults in DB speichern
    $columns = implode(", ", array_keys($config));
    $values  = implode(", ", array_map(fn($v) => "'".$v."'", $config));
    $_database->query("INSERT INTO plugins_userlist_settings ($columns) VALUES ($values)");
}

// Captcha vorbereiten
$CAPCLASS = new \nexpell\Captcha;
$CAPCLASS->createTransaction();
$hash = $CAPCLASS->getHash();
$profileMode = userlist_profile_mode($config);
$contextLabels = userlist_context_labels($profileMode);
$action = (string)($_GET['action'] ?? '');
if ($action === 'profiles' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    nx_redirect('admincenter.php?site=admin_userlist', '', '', false);
}
$isProfilesAction = $action === '' || $action === 'profiles';
$isProfileOptionsAction = $action === 'profile_options';
$optionProfileMode = userlist_valid_mode((string)($_GET['mode'] ?? $profileMode));

if (isset($_POST['save_profiles'])) {
    if ($CAPCLASS->checkCaptcha(0, $_POST['captcha_hash'])) {
        $profiles = is_array($_POST['profiles'] ?? null) ? $_POST['profiles'] : [];
        $allowedStatus = array_keys(userlist_status_labels());
        $stmt = $_database->prepare("
            INSERT INTO plugins_userlist_profiles (userID, squad_name, member_position, member_tag, member_status)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                squad_name = VALUES(squad_name),
                member_position = VALUES(member_position),
                member_tag = VALUES(member_tag),
                member_status = VALUES(member_status)
        ");
        if ($stmt) {
            foreach ($profiles as $userID => $row) {
                $uid = (int)$userID;
                if ($uid <= 0 || !is_array($row)) {
                    continue;
                }
                $squad = trim((string)($row['squad_name'] ?? ''));
                $position = trim((string)($row['member_position'] ?? ''));
                $tag = trim((string)($row['member_tag'] ?? ''));
                $status = (string)($row['member_status'] ?? 'active');
                if (!in_array($status, $allowedStatus, true)) {
                    $status = 'active';
                }
                $stmt->bind_param('issss', $uid, $squad, $position, $tag, $status);
                $stmt->execute();
            }
            $stmt->close();
        }
        nx_audit_update('admin_userlist_profiles', null, true, null, 'admincenter.php?site=admin_userlist');
        nx_redirect('admincenter.php?site=admin_userlist', 'success', 'settings_saved_success', false);
    } else {
        nx_redirect('admincenter.php?site=admin_userlist', 'danger', 'transaction_invalid', false);
    }
}

if (isset($_POST['save_profile_context'])) {
    if ($CAPCLASS->checkCaptcha(0, $_POST['captcha_hash'])) {
        $postedMode = userlist_valid_mode((string)($_POST['profile_mode'] ?? $profileMode));
        $defaultSquadLabel = mysqli_real_escape_string($_database, trim((string)($_POST['default_squad_label'] ?? '')));

        $_database->query("
            UPDATE plugins_userlist_settings
            SET profile_mode = '{$postedMode}',
                default_squad_label = '{$defaultSquadLabel}'
            LIMIT 1
        ");

        nx_audit_update('admin_userlist_profile_context', null, true, null, 'admincenter.php?site=admin_userlist');
        nx_redirect('admincenter.php?site=admin_userlist', 'success', 'settings_saved_success', false);
    } else {
        nx_redirect('admincenter.php?site=admin_userlist', 'danger', 'transaction_invalid', false);
    }
}

if (isset($_POST['save_profile_options'])) {
    if ($CAPCLASS->checkCaptcha(0, $_POST['captcha_hash'])) {
        $postedOptions = is_array($_POST['profile_options'] ?? null) ? $_POST['profile_options'] : [];
        $postedMode = userlist_valid_mode((string)($_POST['profile_mode'] ?? $optionProfileMode));
        userlist_save_profile_options($_database, $postedOptions, $postedMode);
        userlist_save_mode_text(
            $_database,
            $postedMode,
            'squad_intro',
            (string)($_POST['squad_intro_text'] ?? userlist_default_squad_intro($postedMode))
        );
        $teamImageLabels = is_array($_POST['team_image_labels'] ?? null) ? $_POST['team_image_labels'] : [];
        $teamImageFiles = is_array($_FILES['team_images'] ?? null) ? $_FILES['team_images'] : [];
        userlist_save_team_images($_database, $teamImageFiles, $teamImageLabels, $postedMode);
        nx_audit_update('admin_userlist_profile_options', null, true, null, 'admincenter.php?site=admin_userlist&action=profile_options&mode=' . rawurlencode($postedMode));
        nx_redirect('admincenter.php?site=admin_userlist&action=profile_options&mode=' . rawurlencode($postedMode), 'success', 'settings_saved_success', false);
    } else {
        nx_redirect('admincenter.php?site=admin_userlist&action=profile_options&mode=' . rawurlencode($optionProfileMode), 'danger', 'transaction_invalid', false);
    }
}

// Speichern, falls abgeschickt
if (isset($_POST['save_settings'])) {
    if ($CAPCLASS->checkCaptcha(0, $_POST['captcha_hash'])) {

        $fields = [
            'users_per_page', 'users_widget_count', 'widget_show_online', 'widget_sort',
            'show_avatars', 'show_roles', 'show_website', 'show_lastlogin', 'show_online_status',
            'show_registerdate', 'default_sort', 'default_order', 'enable_search',
            'enable_role_filter', 'default_role', 'pagination_style', 'table_style',
            'avatar_size', 'highlight_online_users', 'show_profile_fields',
            'show_squad_widget',
        ];

        $updates = [];
        foreach ($fields as $field) {
            if (isset($_POST[$field])) {
                $val = $_POST[$field];
                if (in_array($field, ['widget_show_online','show_avatars','show_roles','show_website','show_lastlogin','show_online_status','show_registerdate','enable_search','enable_role_filter','highlight_online_users','show_profile_fields','show_squad_widget'])) {
                    $val = $val ? 1 : 0;
                } elseif (is_numeric($val)) {
                    $val = intval($val);
                } else {
                    $val = mysqli_real_escape_string($_database, $val);
                }
            } else {
                $val = 0;
            }
            $updates[] = "$field = '$val'";
        }

        $sql = "UPDATE plugins_userlist_settings SET ".implode(", ", $updates)." LIMIT 1";
        $_database->query($sql);

        nx_audit_update('admin_userlist', null, true, null, 'admincenter.php?site=admin_userlist&action=settings');
        nx_redirect('admincenter.php?site=admin_userlist&action=settings', 'success', 'settings_saved_success', false);
    } else {
        nx_redirect('admincenter.php?site=admin_userlist&action=settings', 'danger', 'transaction_invalid', false);
    }
}

if ($isProfilesAction) {
    $profileOptions = userlist_load_profile_options($_database, $profileMode);
    $profileRows = [];
    $profileResult = safe_query("
        SELECT
            u.userID,
            u.username,
            COALESCE(p.squad_name, '') AS squad_name,
            COALESCE(p.member_position, '') AS member_position,
            COALESCE(p.member_tag, '') AS member_tag,
            COALESCE(p.member_status, 'active') AS member_status
        FROM users u
        LEFT JOIN plugins_userlist_profiles p ON p.userID = u.userID
        ORDER BY u.username ASC
        LIMIT 300
    ");
    while ($profileResult && ($row = mysqli_fetch_assoc($profileResult))) {
        $profileRows[] = $row;
    }
    ?>
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-2 mt-4 mb-3">
        <a href="admincenter.php?site=admin_userlist&action=settings" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
            <i class="bi bi-display"></i> Darstellungs-Einstellungen
        </a>
        <a href="admincenter.php?site=admin_userlist&action=profile_options&mode=<?= userlist_h($profileMode) ?>" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
            <i class="bi bi-sliders"></i> Auswahlwerte
        </a>
    </div>

    <form method="post" action="admincenter.php?site=admin_userlist" class="card shadow-sm mb-4">
        <input type="hidden" name="captcha_hash" value="<?= $hash ?>">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Verwendung</label>
                    <select name="profile_mode" class="form-select">
                        <?php foreach (userlist_mode_labels() as $mode => $label): ?>
                            <option value="<?= userlist_h($mode) ?>" <?= $profileMode === $mode ? 'selected' : '' ?>><?= userlist_h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Standard <?= userlist_h($contextLabels['squad']) ?></label>
                    <input type="text" name="default_squad_label" class="form-control" value="<?= userlist_h((string)($config['default_squad_label'] ?? '')) ?>" placeholder="<?= userlist_h($contextLabels['empty_squad']) ?>">
                </div>
                <div class="col-md-4 d-flex justify-content-md-end">
                    <button type="submit" name="save_profile_context" class="btn btn-primary d-inline-flex align-items-center gap-1 w-auto">
                        <i class="bi bi-check2"></i> <?= $languageService->get('save') ?>
                    </button>
                </div>
            </div>
        </div>
    </form>

    <form method="post" action="admincenter.php?site=admin_userlist" class="mt-4">
        <input type="hidden" name="captcha_hash" value="<?= $hash ?>">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <div class="card-title mb-0">
                    <i class="bi bi-diagram-3"></i>
                    <?= userlist_h($contextLabels['squad']) ?> Einstellungen
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Benutzer</th>
                                <th><?= userlist_h($contextLabels['squad']) ?></th>
                                <th><?= userlist_h($contextLabels['position']) ?></th>
                                <th><?= userlist_h($contextLabels['tag']) ?></th>
                                <th><?= userlist_h($contextLabels['status']) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($profileRows as $profile): ?>
                                <?php $uid = (int)$profile['userID']; ?>
                                <tr>
                                    <td>
                                        <strong><?= userlist_h((string)$profile['username']) ?></strong>
                                    </td>
                                    <td>
                                        <?= userlist_render_option_select("profiles[$uid][squad_name]", (string)$profile['squad_name'], $profileOptions['squad'], $contextLabels['empty_squad']) ?>
                                    </td>
                                    <td>
                                        <?= userlist_render_option_select("profiles[$uid][member_position]", (string)$profile['member_position'], $profileOptions['position'], '- Keine -') ?>
                                    </td>
                                    <td>
                                        <?= userlist_render_option_select("profiles[$uid][member_tag]", (string)$profile['member_tag'], $profileOptions['tag'], '- Keine -') ?>
                                    </td>
                                    <td>
                                        <select class="form-select form-select-sm" name="profiles[<?= $uid ?>][member_status]">
                                            <?php foreach (userlist_status_labels() as $statusKey => $statusLabel): ?>
                                                <option value="<?= userlist_h($statusKey) ?>" <?= (string)$profile['member_status'] === $statusKey ? 'selected' : '' ?>><?= userlist_h($statusLabel) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" name="save_profiles" class="btn btn-primary d-inline-flex align-items-center gap-1 w-auto">
                    <i class="bi bi-check2"></i> <?= $languageService->get('save') ?>
                </button>
            </div>
        </div>
    </form>
    <?php
    return;
}

if ($isProfileOptionsAction) {
    $optionContextLabels = userlist_context_labels($optionProfileMode);
    $profileOptions = userlist_load_profile_options($_database, $optionProfileMode);
    $teamImages = userlist_load_team_images($_database, $optionProfileMode);
    $squadIntroText = userlist_load_mode_text($_database, $optionProfileMode, 'squad_intro', userlist_default_squad_intro($optionProfileMode));
    $optionTypes = userlist_profile_option_types($optionContextLabels);
    ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-4 mb-3">
        <a href="admincenter.php?site=admin_userlist&action=settings" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
            <i class="bi bi-arrow-left"></i> Zurück zu den Einstellungen
        </a>
        <a href="admincenter.php?site=admin_userlist" class="btn btn-primary d-inline-flex align-items-center gap-1 w-auto">
            <i class="bi bi-diagram-3"></i> Zuordnungen öffnen
        </a>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold me-2">Bereich:</span>
                <?php foreach (userlist_mode_labels() as $modeKey => $modeLabel): ?>
                    <a
                        href="admincenter.php?site=admin_userlist&action=profile_options&mode=<?= userlist_h($modeKey) ?>"
                        class="btn btn-sm <?= $optionProfileMode === $modeKey ? 'btn-primary' : 'btn-secondary' ?> d-inline-flex align-items-center gap-1 w-auto"
                    >
                        <?= userlist_h($modeLabel) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <form method="post" action="admincenter.php?site=admin_userlist&action=profile_options&mode=<?= userlist_h($optionProfileMode) ?>" class="mt-4" enctype="multipart/form-data">
        <input type="hidden" name="captcha_hash" value="<?= $hash ?>">
        <input type="hidden" name="profile_mode" value="<?= userlist_h($optionProfileMode) ?>">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <div class="card-title mb-0">
                    <i class="bi bi-sliders"></i>
                    Auswahlwerte für <?= userlist_h(userlist_mode_labels()[$optionProfileMode] ?? $optionProfileMode) ?>
                </div>
            </div>
            <div class="card-body">
                <p class="text-muted mb-4">
                    Diese Werte erscheinen in den Dropdown-Feldern für <?= userlist_h($optionContextLabels['squad']) ?>, <?= userlist_h($optionContextLabels['position']) ?> und <?= userlist_h($optionContextLabels['tag']) ?>.
                </p>
                <div class="border rounded p-3 mb-4">
                    <label class="form-label fw-semibold">Introtext fuer die <?= userlist_h($optionContextLabels['squad']) ?> Seite</label>
                    <textarea name="squad_intro_text" class="form-control" rows="4"><?= userlist_h($squadIntroText) ?></textarea>
                    <div class="form-text">
                        Dieser Text erscheint oben auf index.php?site=userlist_squads fuer den Bereich <?= userlist_h(userlist_mode_labels()[$optionProfileMode] ?? $optionProfileMode) ?>.
                    </div>
                </div>
                <div class="row g-4">
                    <?php foreach ($optionTypes as $type => $label): ?>
                        <?php
                        $values = $profileOptions[$type] ?? [];
                        $rows = max(8, count($values) + 3);
                        ?>
                        <div class="col-lg-4">
                            <div class="border rounded p-3 h-100">
                                <h3 class="h6 mb-3"><?= userlist_h($label) ?></h3>
                                <div class="d-grid gap-2">
                                    <?php for ($i = 0; $i < $rows; $i++): ?>
                                        <input
                                            type="text"
                                            class="form-control form-control-sm"
                                            name="profile_options[<?= userlist_h((string)$type) ?>][]"
                                            value="<?= userlist_h((string)($values[$i] ?? '')) ?>"
                                            placeholder="Wert <?= $i + 1 ?>"
                                        >
                                    <?php endfor; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php $squadValues = array_values(array_filter($profileOptions['squad'] ?? [], static fn($value) => trim((string)$value) !== '')); ?>
                <?php if (!empty($squadValues)): ?>
                    <div class="border rounded p-3 mt-4">
                        <h3 class="h6 mb-3">Bilder fuer <?= userlist_h($optionContextLabels['squad']) ?></h3>
                        <div class="row g-3">
                            <?php foreach ($squadValues as $squadName): ?>
                                <?php $imageKey = md5((string)$squadName); ?>
                                <div class="col-lg-6">
                                    <div class="d-flex gap-3 align-items-center border rounded p-2 h-100">
                                        <?php if (!empty($teamImages[$squadName])): ?>
                                            <img src="<?= userlist_h((string)$teamImages[$squadName]) ?>" alt="<?= userlist_h((string)$squadName) ?>" style="width:96px;height:58px;object-fit:cover;border-radius:6px;">
                                        <?php else: ?>
                                            <div class="d-flex align-items-center justify-content-center bg-light text-muted" style="width:96px;height:58px;border-radius:6px;">
                                                <i class="bi bi-image"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div class="flex-grow-1">
                                            <label class="form-label mb-1"><?= userlist_h((string)$squadName) ?></label>
                                            <input type="hidden" name="team_image_labels[<?= userlist_h($imageKey) ?>]" value="<?= userlist_h((string)$squadName) ?>">
                                            <input type="file" name="team_images[<?= userlist_h($imageKey) ?>]" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp,image/gif">
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="mt-4 d-flex gap-2 flex-wrap">
                    <button type="submit" name="save_profile_options" class="btn btn-primary d-inline-flex align-items-center gap-1 w-auto">
                        <i class="bi bi-check2"></i> <?= $languageService->get('save') ?>
                    </button>
                    <a href="admincenter.php?site=admin_userlist" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
                        <i class="bi bi-diagram-3"></i> Zuordnungen öffnen
                    </a>
                </div>
            </div>
        </div>
    </form>
    <?php
    return;
}
?>
<div class="d-flex justify-content-end align-items-center flex-wrap gap-2 mt-4 mb-3">
    <a href="admincenter.php?site=admin_userlist" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
        <i class="bi bi-diagram-3"></i> <?= userlist_h($contextLabels['squad']) ?> Einstellungen
    </a>
    <a href="admincenter.php?site=admin_userlist&action=profile_options&mode=<?= userlist_h($profileMode) ?>" class="btn btn-secondary d-inline-flex align-items-center gap-1 w-auto">
        <i class="bi bi-sliders"></i> Auswahlwerte
    </a>
</div>

<form method="post" action="admincenter.php?site=admin_userlist&action=settings" class="needs-validation" novalidate>
    <input type="hidden" name="captcha_hash" value="<?= $hash ?>">
    <div class="row g-4">
        <div class="col-md-6">
            <div class="card shadow-sw h-100 mb-4 mt-4">
                <div class="card-header">
                    <div class="card-title">
                        <i class="bi bi-gear"></i> <?= $languageService->get('general_settings_header') ?>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6 d-flex align-items-center">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_profile_fields" value="1" <?= !empty($config['show_profile_fields']) ? 'checked' : '' ?>>
                                <label class="form-check-label">Profilfelder anzeigen</label>
                            </div>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="show_squad_widget" value="1" <?= !empty($config['show_squad_widget']) ? 'checked' : '' ?>>
                                <label class="form-check-label">Squad-Widget aktiv</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label"><?= $languageService->get('users_per_page_label') ?></label>
                            <input type="number" name="users_per_page" class="form-control" value="<?= $config['users_per_page'] ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label"><?= $languageService->get('users_widget_count_label') ?></label>
                            <input type="number" name="users_widget_count" class="form-control" value="<?= $config['users_widget_count'] ?>">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="widget_show_online" value="1" <?= $config['widget_show_online'] ? 'checked' : '' ?>>
                                <label class="form-check-label"><?= $languageService->get('widget_show_online_label') ?></label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label"><?= $languageService->get('widget_sort_label') ?></label>
                            <select name="widget_sort" class="form-select">
                                <option value="lastlogin" <?= $config['widget_sort'] == 'lastlogin' ? 'selected' : '' ?>><?= $languageService->get('sort_last_login_option') ?></option>
                                <option value="registerdate" <?= $config['widget_sort'] == 'registerdate' ? 'selected' : '' ?>><?= $languageService->get('sort_registered_option') ?></option>
                                <option value="username" <?= $config['widget_sort'] == 'username' ? 'selected' : '' ?>><?= $languageService->get('sort_username_option') ?></option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm h-100 mb-4 mt-4">
                <div class="card-header">
                    <div class="card-title">
                        <i class="bi bi-display"></i> <?= $languageService->get('display_settings_header') ?>
                    </div>
                </div>
                <div class="card-body row g-3">
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_avatars" value="1" <?= $config['show_avatars'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_avatars_label') ?></label>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_roles" value="1" <?= $config['show_roles'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_roles_label') ?></label>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_website" value="1" <?= $config['show_website'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_website_label') ?></label>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_lastlogin" value="1" <?= $config['show_lastlogin'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_last_login_label') ?></label>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_online_status" value="1" <?= $config['show_online_status'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_online_status_label') ?></label>
                        </div>
                    </div>
                    <div class="col-sm-6 col-xl-4">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="show_registerdate" value="1" <?= $config['show_registerdate'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('show_register_date_label') ?></label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm h-100 mb-4 mt-4">
                <div class="card-header">
                    <div class="card-title">
                        <i class="bi bi-filter"></i> <?= $languageService->get('sort_filter_header') ?>
                    </div>
                </div>
                <div class="card-body row g-3">
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('default_sort_label') ?></label>
                        <select name="default_sort" class="form-select">
                            <option value="username" <?= $config['default_sort'] == 'username' ? 'selected' : '' ?>><?= $languageService->get('sort_username_option') ?></option>
                            <option value="registerdate" <?= $config['default_sort'] == 'registerdate' ? 'selected' : '' ?>><?= $languageService->get('sort_registered_option') ?></option>
                            <option value="lastlogin" <?= $config['default_sort'] == 'lastlogin' ? 'selected' : '' ?>><?= $languageService->get('sort_last_login_option') ?></option>
                            <option value="is_online" <?= $config['default_sort'] == 'is_online' ? 'selected' : '' ?>><?= $languageService->get('sort_online_status_option') ?></option>
                            <option value="website" <?= $config['default_sort'] == 'website' ? 'selected' : '' ?>><?= $languageService->get('sort_website_option') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('default_order_label') ?></label>
                        <select name="default_order" class="form-select">
                            <option value="ASC" <?= $config['default_order'] == 'ASC' ? 'selected' : '' ?>><?= $languageService->get('order_asc_option') ?></option>
                            <option value="DESC" <?= $config['default_order'] == 'DESC' ? 'selected' : '' ?>><?= $languageService->get('order_desc_option') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('default_role_label') ?></label>
                        <select name="default_role" class="form-select">
                            <option value=""><?= $languageService->get('no_role_option') ?></option>
                            <?php
                            $rolesResult = safe_query("SELECT role_name FROM user_roles ORDER BY role_name ASC");
                            while ($r = mysqli_fetch_assoc($rolesResult)) :
                            ?>
                                <option value="<?= htmlspecialchars($r['role_name']) ?>" <?= $config['default_role'] == $r['role_name'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($r['role_name']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-center">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_search" value="1" <?= $config['enable_search'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('enable_search_label') ?></label>
                        </div>
                    </div>
                    <div class="col-md-4 d-flex align-items-center">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="enable_role_filter" value="1" <?= $config['enable_role_filter'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('enable_role_filter_label') ?></label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm h-100 mb-4 mt-4">
                <div class="card-header">
                    <div class="card-title">
                        <i class="bi bi-palette"></i> <?= $languageService->get('pagination_design_header') ?>
                    </div>
                </div>
                <div class="card-body row g-3">
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('pagination_style_label') ?></label>
                        <select name="pagination_style" class="form-select">
                            <option value="simple" <?= $config['pagination_style'] == 'simple' ? 'selected' : '' ?>><?= $languageService->get('pagination_simple_option') ?></option>
                            <option value="full" <?= $config['pagination_style'] == 'full' ? 'selected' : '' ?>><?= $languageService->get('pagination_full_option') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('table_style_label') ?></label>
                        <select name="table_style" class="form-select">
                            <option value="striped" <?= $config['table_style'] == 'striped' ? 'selected' : '' ?>><?= $languageService->get('table_striped_option') ?></option>
                            <option value="bordered" <?= $config['table_style'] == 'bordered' ? 'selected' : '' ?>><?= $languageService->get('table_bordered_option') ?></option>
                            <option value="compact" <?= $config['table_style'] == 'compact' ? 'selected' : '' ?>><?= $languageService->get('table_compact_option') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><?= $languageService->get('avatar_size_label') ?></label>
                        <select name="avatar_size" class="form-select">
                            <option value="small" <?= $config['avatar_size'] == 'small' ? 'selected' : '' ?>><?= $languageService->get('avatar_small_option') ?></option>
                            <option value="medium" <?= $config['avatar_size'] == 'medium' ? 'selected' : '' ?>><?= $languageService->get('avatar_medium_option') ?></option>
                            <option value="large" <?= $config['avatar_size'] == 'large' ? 'selected' : '' ?>><?= $languageService->get('avatar_large_option') ?></option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-center">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="highlight_online_users" value="1" <?= $config['highlight_online_users'] ? 'checked' : '' ?>>
                            <label class="form-check-label"><?= $languageService->get('highlight_online_users_label') ?></label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> <!-- row -->

    <div class="mt-5">
        <button type="submit" name="save_settings" class="btn btn-primary"><?= $languageService->get('save') ?></button>
    </div>
</form>
