<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use nexpell\SeoUrlHandler;

global $_database, $languageService, $tpl;

require_once __DIR__ . '/userlist-functions.php';
userlist_ensure_schema($_database);

if (isset($languageService) && method_exists($languageService, 'readModule')) {
    $languageService->readModule('userlist');
}

if (!defined('USERLIST_FRONTEND_CSS_LOADED')) {
    define('USERLIST_FRONTEND_CSS_LOADED', true);
    $userlistCssPath = __DIR__ . '/css/userlist.css';
    $userlistCssVersion = file_exists($userlistCssPath) ? filemtime($userlistCssPath) : time();
    echo '<link rel="stylesheet" href="/includes/plugins/userlist/css/userlist.css?v=' . (int)$userlistCssVersion . '">' . PHP_EOL;
}

$config = mysqli_fetch_array(safe_query("SELECT selected_style FROM settings_headstyle_config WHERE id=1"));
$class = htmlspecialchars((string)($config['selected_style'] ?? ''));
$settings = userlist_load_settings($_database);
$profileMode = userlist_profile_mode($settings);
$labels = userlist_context_labels($profileMode);
$statusLabels = userlist_status_labels();
$teamImages = userlist_load_team_images($_database, $profileMode);
$squadIntroText = userlist_load_mode_text($_database, $profileMode, 'squad_intro', userlist_default_squad_intro($profileMode));

$fallbackGroup = trim((string)($settings['default_squad_label'] ?? ''));
if ($fallbackGroup === '') {
    $fallbackGroup = $labels['empty_squad'];
}

$search = trim((string)($_GET['search'] ?? ''));
$groupFilter = trim((string)($_GET['group'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
if ($statusFilter !== '' && !array_key_exists($statusFilter, $statusLabels)) {
    $statusFilter = '';
}

if (!function_exists('userlist_squads_page_avatar')) {
    function userlist_squads_page_avatar(int $userID, string $username): string
    {
        $avatarRaw = (string)getavatar($userID);
        if (preg_match('#^https?://#i', $avatarRaw)) {
            return $avatarRaw;
        }
        $avatarPath = ltrim($avatarRaw, '/');
        if ($avatarRaw === '' || strpos(strtolower($avatarRaw), 'noavatar') !== false || !file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $avatarPath)) {
            return '/images/avatars/svg-avatar.php?name=' . rawurlencode($username !== '' ? $username : 'User');
        }
        return $avatarRaw;
    }
}

$groupsResult = safe_query("
    SELECT DISTINCT p.squad_name
    FROM users u
    INNER JOIN plugins_userlist_profiles p ON p.userID = u.userID
    WHERE u.is_active = 1 AND p.squad_name <> ''
    ORDER BY p.squad_name ASC
");
$availableGroups = [];
while ($groupsResult && ($row = mysqli_fetch_assoc($groupsResult))) {
    $groupName = trim((string)($row['squad_name'] ?? ''));
    if ($groupName !== '') {
        $availableGroups[$groupName] = $groupName;
    }
}
ksort($availableGroups, SORT_NATURAL | SORT_FLAG_CASE);

$where = ["u.is_active = 1"];
$params = [];
$where[] = "p.squad_name <> ''";
if ($search !== '') {
    $where[] = "(u.username LIKE ? OR p.squad_name LIKE ? OR p.member_position LIKE ? OR p.member_tag LIKE ?)";
    $searchLike = '%' . $search . '%';
    array_push($params, $searchLike, $searchLike, $searchLike, $searchLike);
}
if ($groupFilter !== '') {
    $where[] = "p.squad_name = ?";
    $params[] = $groupFilter;
}
if ($statusFilter !== '') {
    $where[] = "COALESCE(p.member_status, 'active') = ?";
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT
        u.userID,
        u.username,
        u.is_online,
        COALESCE(p.squad_name, '') AS squad_name,
        COALESCE(p.member_position, '') AS member_position,
        COALESCE(p.member_tag, '') AS member_tag,
        COALESCE(p.member_status, 'active') AS member_status,
        GROUP_CONCAT(r.role_name ORDER BY r.roleID ASC SEPARATOR ', ') AS roles
    FROM users u
    INNER JOIN plugins_userlist_profiles p ON p.userID = u.userID
    LEFT JOIN user_role_assignments ura ON ura.userID = u.userID
    LEFT JOIN user_roles r ON r.roleID = ura.roleID
    $whereSql
    GROUP BY u.userID
    ORDER BY squad_name ASC, p.member_status DESC, u.username ASC
";

$stmt = $_database->prepare($sql);
if (!$stmt) {
    echo '<div class="alert alert-danger">Teamseite konnte nicht geladen werden.</div>';
    return;
}
if ($params) {
    $bindTypes = str_repeat('s', count($params));
    $bindRefs = [];
    foreach ($params as $key => $value) {
        $bindRefs[$key] = &$params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], array_merge([$bindTypes], $bindRefs));
}
$stmt->execute();
$result = $stmt->get_result();

$groups = [];
$totalMembers = 0;
$onlineMembers = 0;
while ($result && ($row = $result->fetch_assoc())) {
    $groupName = trim((string)($row['squad_name'] ?? ''));
    if ($groupName !== '') {
        $groups[$groupName][] = $row;
        $totalMembers++;
        if (!empty($row['is_online'])) {
            $onlineMembers++;
        }
    }
}
ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

$headData = [
    'class' => $class,
    'title' => userlist_h($labels['title']),
    'subtitle' => 'Squad / Team'
];
echo $tpl->loadTemplate('userlist', 'head', $headData, 'plugin');
?>

<section class="nx-squad-page">
    <div class="nx-squad-hero">
        <div>
            <p class="nx-squad-kicker"><?= userlist_h($labels['kicker']) ?></p>
            <h2><?= userlist_h($labels['title']) ?></h2>
            <p class="nx-squad-copy">
                <?= nl2br(userlist_h($squadIntroText)) ?>
            </p>
        </div>
        <div class="nx-squad-stats" aria-label="Team Statistik">
            <div>
                <strong><?= count($groups) ?></strong>
                <span><?= userlist_h($labels['squad']) ?></span>
            </div>
            <div>
                <strong><?= $totalMembers ?></strong>
                <span>Mitglieder</span>
            </div>
            <div>
                <strong><?= $onlineMembers ?></strong>
                <span>Online</span>
            </div>
        </div>
    </div>

    <form method="get" action="/index.php" class="nx-squad-toolbar">
        <input type="hidden" name="site" value="userlist_squads">
        <label>
            <span>Suche</span>
            <input type="text" name="search" value="<?= userlist_h($search) ?>" placeholder="Name, <?= userlist_h($labels['squad']) ?>, <?= userlist_h($labels['position']) ?>">
        </label>
        <label>
            <span><?= userlist_h($labels['squad']) ?></span>
            <select name="group">
                <option value="">Alle</option>
                <?php foreach ($availableGroups as $groupName): ?>
                    <option value="<?= userlist_h($groupName) ?>" <?= $groupFilter === $groupName ? 'selected' : '' ?>><?= userlist_h($groupName) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span><?= userlist_h($labels['status']) ?></span>
            <select name="status">
                <option value="">Alle</option>
                <?php foreach ($statusLabels as $key => $label): ?>
                    <option value="<?= userlist_h($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= userlist_h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-funnel" aria-hidden="true"></i>
            Filtern
        </button>
        <a href="<?= userlist_h(SeoUrlHandler::convertToSeoUrl('index.php?site=userlist')) ?>" class="btn btn-outline-primary nx-squad-back">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            Userlist
        </a>
    </form>

    <?php if (empty($groups)): ?>
        <div class="nx-squad-empty">Keine zugeordneten Mitglieder gefunden.</div>
    <?php else: ?>
        <div class="nx-squad-grid">
            <?php foreach ($groups as $groupName => $members): ?>
                <article class="nx-squad-card">
                    <div class="nx-squad-card-image <?= empty($teamImages[$groupName]) ? 'nx-squad-card-image--placeholder' : '' ?>">
                        <?php if (!empty($teamImages[$groupName])): ?>
                            <img src="<?= userlist_h((string)$teamImages[$groupName]) ?>" alt="<?= userlist_h($groupName) ?>">
                        <?php else: ?>
                            <div class="nx-squad-card-placeholder" aria-hidden="true">
                                <i class="bi bi-diagram-3"></i>
                            </div>
                        <?php endif; ?>
                        <header class="nx-squad-card-head nx-squad-card-head--overlay">
                            <div>
                                <p><?= userlist_h($labels['squad']) ?></p>
                                <h3><?= userlist_h($groupName) ?></h3>
                            </div>
                            <span><?= count($members) ?> Mitglieder</span>
                        </header>
                    </div>
                    <div class="nx-squad-member-list">
                        <?php foreach ($members as $member): ?>
                            <?php
                            $uid = (int)$member['userID'];
                            $username = (string)$member['username'];
                            $profileUrl = SeoUrlHandler::convertToSeoUrl('index.php?site=profile&id=' . $uid);
                            $status = (string)($member['member_status'] ?? 'active');
                            $position = trim((string)($member['member_position'] ?? ''));
                            $tag = trim((string)($member['member_tag'] ?? ''));
                            $roles = trim((string)($member['roles'] ?? ''));
                            ?>
                            <a class="nx-squad-member" href="<?= userlist_h($profileUrl) ?>">
                                <img src="<?= userlist_h(userlist_squads_page_avatar($uid, $username)) ?>" alt="<?= userlist_h($username) ?>">
                                <span class="nx-squad-member-main">
                                    <strong><?= userlist_h($username) ?></strong>
                                    <small><?= userlist_h($position !== '' ? $position : ($roles !== '' ? $roles : $labels['role'])) ?></small>
                                </span>
                                <?php if ($tag !== ''): ?>
                                    <span class="nx-squad-tag"><?= userlist_h($tag) ?></span>
                                <?php endif; ?>
                                <span class="nx-squad-status nx-squad-status--<?= userlist_h($status) ?>">
                                    <?= userlist_h($statusLabels[$status] ?? $statusLabels['active']) ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
