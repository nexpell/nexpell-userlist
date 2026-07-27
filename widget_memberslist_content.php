<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use nexpell\SeoUrlHandler;

require_once __DIR__ . '/userlist-functions.php';
userlist_ensure_schema($GLOBALS['_database']);

global $languageService;
if (isset($languageService) && method_exists($languageService, 'readModule')) {
    $languageService->readModule('userlist');
}

if (!defined('USERLIST_WIDGET_MEMBERS_CONTENT_CSS_LOADED')) {
    define('USERLIST_WIDGET_MEMBERS_CONTENT_CSS_LOADED', true);
    $membersCssPath = __DIR__ . '/css/widget_memberslist_content.css';
    $membersCssVersion = file_exists($membersCssPath) ? filemtime($membersCssPath) : time();
    echo '<link rel="stylesheet" href="/includes/plugins/userlist/css/widget_memberslist_content.css?v='
        . (int)$membersCssVersion . '">' . PHP_EOL;
}

if (!function_exists('userlist_widget_text')) {
    function userlist_widget_text(string $key, string $fallback): string
    {
        global $languageService;
        if (isset($languageService) && method_exists($languageService, 'get')) {
            $value = $languageService->get($key);
            if (is_string($value) && $value !== '' && !preg_match('/^\[.+\]$/', $value)) {
                return $value;
            }
        }

        return $fallback;
    }
}

if (!function_exists('userlist_widget_avatar')) {
    function userlist_widget_avatar(int $userID, string $username): string
    {
        $avatarRaw = (string)getavatar($userID);
        if (preg_match('#^https?://#i', $avatarRaw)) {
            return $avatarRaw;
        }

        $avatarPath = ltrim($avatarRaw, '/');
        $isMissing = $avatarRaw === ''
            || strpos(strtolower($avatarRaw), 'noavatar') !== false
            || !file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $avatarPath);

        if ($isMissing) {
            return '/images/avatars/svg-avatar.php?name=' . rawurlencode($username !== '' ? $username : 'User');
        }

        return $avatarRaw;
    }
}

if (!function_exists('userlist_widget_date')) {
    function userlist_widget_date(?string $value): string
    {
        $ts = strtotime((string)$value);
        return $ts ? date('d.m.Y', $ts) : '-';
    }
}

/* ============================================================
   SETTINGS
============================================================ */
$settings = mysqli_fetch_assoc(safe_query("SELECT * FROM plugins_userlist_settings WHERE id=1"));
$profileMode = userlist_profile_mode($settings ?: []);
$contextLabels = userlist_context_labels($profileMode);
$maxUsers = (int)($settings['users_widget_count'] ?? 25);
if ($maxUsers <= 0) {
    $maxUsers = 25;
}
$widgetSort = $settings['widget_sort'] ?? 'role';

/* ============================================================
   SORTIERUNG
============================================================ */
$orderBy = match ($widgetSort) {
    'role', 'role_id' => 'roleID ASC, u.username ASC',
    'username' => 'u.username ASC',
    'registerdate' => 'u.registerdate DESC',
    default => 'u.lastlogin DESC'
};

/* ============================================================
   SQL - Member laden + hoechste Rolle berechnen
============================================================ */
$query = safe_query("
    SELECT
        u.userID,
        u.username,
        u.registerdate,
        u.lastlogin,
        u.is_online,
        (
            SELECT MIN(ura2.roleID)
            FROM user_role_assignments AS ura2
            WHERE ura2.userID = u.userID
        ) AS roleID,
        (
            SELECT ur2.role_name
            FROM user_roles AS ur2
            WHERE ur2.roleID = (
                SELECT MIN(ura3.roleID)
                FROM user_role_assignments AS ura3
                WHERE ura3.userID = u.userID
            )
        ) AS role_name
        ,
        COALESCE(up.squad_name, '') AS squad_name,
        COALESCE(up.member_position, '') AS member_position,
        COALESCE(up.member_tag, '') AS member_tag
    FROM users AS u
    LEFT JOIN plugins_userlist_profiles up ON up.userID = u.userID
    WHERE u.is_active = 1
      AND u.userID IN (
        SELECT userID FROM user_role_assignments WHERE roleID = 9
    )
    ORDER BY $orderBy
    LIMIT $maxUsers
");

/* ============================================================
   USER SAMMELN
============================================================ */
$members = [];
$onlineCount = 0;

while ($query && ($ds = mysqli_fetch_assoc($query))) {
    $userID = (int)$ds['userID'];
    $usernameRaw = (string)($ds['username'] ?? '');
    $username = htmlspecialchars($usernameRaw, ENT_QUOTES, 'UTF-8');
    $isOnline = (int)($ds['is_online'] ?? 0) === 1;
    if ($isOnline) {
        $onlineCount++;
    }

    $rolesQ = safe_query("
        SELECT ur.roleID, ur.role_name
        FROM user_role_assignments AS ura
        LEFT JOIN user_roles AS ur ON ur.roleID = ura.roleID
        WHERE ura.userID = $userID
        ORDER BY ur.roleID ASC
    ");

    $roles = [];
    while ($rolesQ && ($r = mysqli_fetch_assoc($rolesQ))) {
        $roleName = trim((string)($r['role_name'] ?? ''));
        if ($roleName !== '') {
            $roles[] = [
                'roleID' => (int)($r['roleID'] ?? 0),
                'role_name' => $roleName,
            ];
        }
    }

    usort($roles, fn($a, $b) => $a['roleID'] <=> $b['roleID']);

    $social = mysqli_fetch_assoc(safe_query("
        SELECT facebook, twitter, instagram, website, github
        FROM user_socials
        WHERE userID = $userID
    "));

    $socialLinks = [];
    $socialMap = [
        'website' => 'bi-globe',
        'github' => 'bi-github',
        'twitter' => 'bi-twitter',
        'facebook' => 'bi-facebook',
        'instagram' => 'bi-instagram',
    ];
    foreach ($socialMap as $key => $icon) {
        $url = trim((string)($social[$key] ?? ''));
        if ($url !== '') {
            $socialLinks[] = [
                'url' => $url,
                'icon' => $icon,
                'label' => ucfirst($key),
            ];
        }
    }

    $members[] = [
        'id' => $userID,
        'username' => $username,
        'username_raw' => $usernameRaw,
        'profile' => SeoUrlHandler::convertToSeoUrl('index.php?site=profile&userID=' . $userID),
        'avatar' => userlist_widget_avatar($userID, $usernameRaw),
        'roles' => $roles,
        'social_links' => $socialLinks,
        'is_online' => $isOnline,
        'online_text' => $isOnline ? userlist_widget_text('online', 'Online') : userlist_widget_text('offline', 'Offline'),
        'registerdate' => userlist_widget_date($ds['registerdate'] ?? null),
        'lastlogin' => userlist_widget_date($ds['lastlogin'] ?? null),
        'roleID' => (int)($ds['roleID'] ?? 9999),
        'squad_name' => (string)($ds['squad_name'] ?? ''),
        'member_position' => (string)($ds['member_position'] ?? ''),
        'member_tag' => (string)($ds['member_tag'] ?? ''),
    ];
}

if (in_array($widgetSort, ['role', 'role_id'], true)) {
    usort($members, static function (array $a, array $b): int {
        $byRole = $a['roleID'] <=> $b['roleID'];
        if ($byRole !== 0) {
            return $byRole;
        }

        return strcasecmp((string)($a['username_raw'] ?? ''), (string)($b['username_raw'] ?? ''));
    });
} elseif ($widgetSort === 'username') {
    usort($members, static fn(array $a, array $b): int => strcasecmp(
        (string)($a['username_raw'] ?? ''),
        (string)($b['username_raw'] ?? '')
    ));
}

$memberCount = count($members);
$offlineCount = max(0, $memberCount - $onlineCount);

if (!function_exists('userlist_teamboard_cells')) {
    /**
     * Raster „OUR TEAM“ – Slots in Leserichtung (Zeile für Zeile, links nach rechts).
     * Mitglied #3: Info oben (1,2), Foto darunter (1,3). Mitglied #4: Info (2,3), Foto (3,3).
     * Ab Mitglied #5: Foto (4,2) + Info (4,3) mit Pfeil nach oben.
     *
     * @return list<array<string, mixed>>
     */
    function userlist_teamboard_cells(int $memberCount): array
    {
        $cells = [
            ['member' => 0, 'type' => 'photo', 'col' => 1, 'row' => 1],
            ['member' => 0, 'type' => 'info', 'col' => 2, 'row' => 1, 'variant' => 'left', 'tone' => 0],
            ['member' => 1, 'type' => 'photo', 'col' => 3, 'row' => 1],
            ['member' => 1, 'type' => 'info', 'col' => 4, 'row' => 1, 'variant' => 'left', 'tone' => 1],
            ['member' => 2, 'type' => 'info', 'col' => 1, 'row' => 2, 'variant' => 'down', 'tone' => 2],
            ['type' => 'panel', 'col' => 2, 'row' => 2, 'col_span' => 2],
            ['member' => 2, 'type' => 'photo', 'col' => 1, 'row' => 3],
            ['member' => 3, 'type' => 'info', 'col' => 2, 'row' => 3, 'variant' => 'right', 'tone' => 0],
            ['member' => 3, 'type' => 'photo', 'col' => 3, 'row' => 3],
            ['member' => 4, 'type' => 'photo', 'col' => 4, 'row' => 2],
            ['member' => 4, 'type' => 'info', 'col' => 4, 'row' => 3, 'variant' => 'up', 'tone' => 1],
        ];

        $row = 4;
        $memberIndex = 5;
        while ($memberIndex < $memberCount) {
            $cells[] = ['member' => $memberIndex, 'type' => 'photo', 'col' => 1, 'row' => $row];
            $cells[] = [
                'member' => $memberIndex,
                'type' => 'info',
                'col' => 2,
                'row' => $row,
                'variant' => 'left',
                'tone' => $memberIndex % 3,
            ];
            $memberIndex++;

            if ($memberIndex >= $memberCount) {
                break;
            }

            $cells[] = ['member' => $memberIndex, 'type' => 'photo', 'col' => 3, 'row' => $row];
            $cells[] = [
                'member' => $memberIndex,
                'type' => 'info',
                'col' => 4,
                'row' => $row,
                'variant' => 'left',
                'tone' => $memberIndex % 3,
            ];
            $memberIndex++;
            $row++;
        }

        return $cells;
    }
}

if (!function_exists('userlist_teamboard_member_copy')) {
    /**
     * Bis zu zwei kurze Absätze wie in der „OUR TEAM“-Referenz (keine Badge-Zeilen).
     *
     * @return list<string>
     */
    function userlist_teamboard_member_copy(array $member, array $contextLabels, array $settings): array
    {
        $lines = [];

        $roleParts = [];
        foreach (array_slice($member['roles'] ?? [], 0, 3) as $role) {
            $name = trim((string)($role['role_name'] ?? ''));
            if ($name !== '') {
                $roleParts[] = $name;
            }
        }
        if ($roleParts !== []) {
            $lines[] = implode(' · ', $roleParts);
        }

        $position = trim((string)($member['member_position'] ?? ''));
        if ($position !== '') {
            $lines[] = $position;
        } elseif (!empty($settings['show_profile_fields'])) {
            $squad = trim((string)($member['squad_name'] ?? ''));
            if ($squad === '') {
                $squad = trim((string)($settings['default_squad_label'] ?? $contextLabels['empty_squad'] ?? ''));
            }
            if ($squad !== '' && $squad !== '-') {
                $lines[] = $squad;
            }
        }

        $tag = trim((string)($member['member_tag'] ?? ''));
        if ($tag !== '' && count($lines) < 2) {
            $lines[] = $tag;
        }

        return array_values(array_slice($lines, 0, 2));
    }
}
?>

<section class="memberslist-widget-content memberslist-widget-content--teamboard my-4" aria-labelledby="memberslist-widget-content-title">
  <div class="memberslist-widget-content__head">
    <div>
      <p class="memberslist-widget-content__kicker mb-1"><?php echo userlist_h($contextLabels['kicker']); ?></p>
      <h4 id="memberslist-widget-content-title" class="memberslist-widget-content__title mb-0">
        <i class="bi bi-people-fill" aria-hidden="true"></i>
        <?php echo userlist_h($contextLabels['title']); ?>
      </h4>
    </div>
    <span class="memberslist-widget-content__count"><?php echo $memberCount; ?> Profile</span>
  </div>

  <div class="memberslist-widget-content__stats">
    <span><strong><?php echo $onlineCount; ?></strong> Online</span>
    <span><strong><?php echo $offlineCount; ?></strong> Offline</span>
    <span><strong><?php echo $maxUsers; ?></strong> Limit</span>
  </div>

  <?php if (empty($members)): ?>
    <div class="memberslist-widget-content__empty">
      Keine Mitglieder gefunden.
    </div>
  <?php else: ?>
    <div class="memberslist-widget-content__grid">
      <?php foreach (userlist_teamboard_cells($memberCount) as $cell): ?>
        <?php
        $col = (int)($cell['col'] ?? 1);
        $row = (int)($cell['row'] ?? 1);
        $colSpan = (int)($cell['col_span'] ?? 1);
        $gridStyle = 'grid-column:' . $col . ' / span ' . max(1, $colSpan) . ';grid-row:' . $row . ';';
        ?>

        <?php if (($cell['type'] ?? '') === 'panel'): ?>
          <article class="memberslist-widget-content__team-panel" style="<?php echo $gridStyle; ?>">
            <p class="memberslist-widget-content__team-kicker"><?php echo userlist_h($contextLabels['kicker']); ?></p>
            <strong><?php echo userlist_h($contextLabels['title']); ?></strong>
            <span><?php echo (int)$memberCount; ?> <?php echo userlist_h(userlist_widget_text('profiles', 'Profile')); ?></span>
          </article>
          <?php continue; ?>
        <?php endif; ?>

        <?php
        $memberIndex = (int)($cell['member'] ?? -1);
        if ($memberIndex < 0 || !isset($members[$memberIndex])) {
            continue;
        }
        $member = $members[$memberIndex];
        $profileUrl = htmlspecialchars($member['profile'], ENT_QUOTES, 'UTF-8');
        $avatarUrl = htmlspecialchars($member['avatar'], ENT_QUOTES, 'UTF-8');
        $onlineClass = $member['is_online'] ? ' is-online' : '';
        ?>

        <?php if (($cell['type'] ?? '') === 'photo'): ?>
          <article class="memberslist-widget-content__cell memberslist-widget-content__cell--photo<?php echo $onlineClass; ?>"
                   style="<?php echo $gridStyle; ?>">
            <a href="<?php echo $profileUrl; ?>"
               class="memberslist-widget-content__cover"
               title="<?php echo $member['username']; ?>">
              <img src="<?php echo $avatarUrl; ?>" alt="<?php echo $member['username']; ?>">
              <span class="memberslist-widget-content__status">
                <span aria-hidden="true"></span>
                <?php echo htmlspecialchars($member['online_text'], ENT_QUOTES, 'UTF-8'); ?>
              </span>
            </a>
          </article>
          <?php continue; ?>
        <?php endif; ?>

        <?php
        $variant = (string)($cell['variant'] ?? 'left');
        $tone = (int)($cell['tone'] ?? 0) % 3;
        $copyLines = userlist_teamboard_member_copy($member, $contextLabels, $settings ?: []);
        ?>
        <article class="memberslist-widget-content__cell memberslist-widget-content__cell--info is-arrow-<?php echo htmlspecialchars($variant, ENT_QUOTES, 'UTF-8'); ?> is-tone-<?php echo $tone; ?>"
                 style="<?php echo $gridStyle; ?>">
          <div class="memberslist-widget-content__body">
            <h5 class="memberslist-widget-content__name">
              <a href="<?php echo $profileUrl; ?>"><?php echo $member['username']; ?></a>
            </h5>

            <?php foreach ($copyLines as $copyLine): ?>
              <p class="memberslist-widget-content__copy"><?php echo userlist_h($copyLine); ?></p>
            <?php endforeach; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
