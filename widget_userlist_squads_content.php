<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use nexpell\SeoUrlHandler;

global $_database, $languageService;

require_once __DIR__ . '/userlist-functions.php';
userlist_ensure_schema($_database);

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

if (!function_exists('userlist_squad_widget_avatar')) {
    function userlist_squad_widget_avatar(int $userID, string $username): string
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

$settings = userlist_load_settings($_database);
if (empty($settings['show_squad_widget'])) {
    return;
}
$profileMode = userlist_profile_mode($settings);
$labels = userlist_context_labels($profileMode);
$limit = max(1, min(100, (int)($settings['users_widget_count'] ?? 24)));
$fallbackSquad = trim((string)($settings['default_squad_label'] ?? ''));
if ($fallbackSquad === '') {
    $fallbackSquad = $labels['empty_squad'];
}

$res = safe_query("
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
    LEFT JOIN plugins_userlist_profiles p ON p.userID = u.userID
    LEFT JOIN user_role_assignments ura ON ura.userID = u.userID
    LEFT JOIN user_roles r ON r.roleID = ura.roleID
    WHERE u.is_active = 1
    GROUP BY u.userID
    ORDER BY squad_name ASC, p.member_status DESC, u.username ASC
    LIMIT " . (int)$limit
);

$groups = [];
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $squad = trim((string)($row['squad_name'] ?? ''));
    if ($squad === '') {
        $squad = $fallbackSquad;
    }
    $groups[$squad][] = $row;
}
?>

<section class="memberslist-widget-content my-4" aria-labelledby="userlist-squad-widget-title">
  <div class="memberslist-widget-content__head">
    <div>
      <p class="memberslist-widget-content__kicker mb-1"><?= userlist_h($labels['kicker']) ?></p>
      <h4 id="userlist-squad-widget-title" class="memberslist-widget-content__title mb-0">
        <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>
        <?= userlist_h($labels['title']) ?>
      </h4>
    </div>
    <span class="memberslist-widget-content__count"><?= count($groups) ?> <?= userlist_h($labels['squad']) ?></span>
  </div>

  <?php if (empty($groups)): ?>
    <div class="memberslist-widget-content__empty">Keine Mitglieder gefunden.</div>
  <?php else: ?>
    <div class="memberslist-widget-content__grid">
      <?php foreach ($groups as $squadName => $members): ?>
        <article class="memberslist-widget-content__card memberslist-widget-content__card--squad">
          <div class="memberslist-widget-content__body">
            <h5 class="memberslist-widget-content__name mb-2"><?= userlist_h($squadName) ?></h5>
            <div class="memberslist-widget-content__roles mb-3">
              <span><?= count($members) ?> Mitglieder</span>
            </div>
            <?php foreach ($members as $member): ?>
              <?php
                $uid = (int)$member['userID'];
                $username = (string)$member['username'];
                $profileUrl = SeoUrlHandler::convertToSeoUrl('index.php?site=profile&userID=' . $uid);
                $statusLabels = userlist_status_labels();
                $status = (string)($member['member_status'] ?? 'active');
              ?>
              <div class="memberslist-widget-content__member-row">
                <img src="<?= userlist_h(userlist_squad_widget_avatar($uid, $username)) ?>" alt="<?= userlist_h($username) ?>" class="memberslist-widget-content__member-avatar">
                <div class="memberslist-widget-content__member-info">
                  <a href="<?= userlist_h($profileUrl) ?>" class="memberslist-widget-content__member-name"><?= userlist_h($username) ?></a>
                  <div class="memberslist-widget-content__member-meta">
                    <?= userlist_h((string)($member['member_position'] ?: ($member['roles'] ?: $labels['role']))) ?>
                    <?php if (!empty($member['member_tag'])): ?> &middot; <?= userlist_h((string)$member['member_tag']) ?><?php endif; ?>
                  </div>
                  <div class="memberslist-widget-content__member-status"><?= userlist_h($statusLabels[$status] ?? $statusLabels['active']) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
