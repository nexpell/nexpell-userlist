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

if (!defined('USERLIST_WIDGET_USERONLINE_CONTENT_CSS_LOADED')) {
    define('USERLIST_WIDGET_USERONLINE_CONTENT_CSS_LOADED', true);
    $userOnlineCssPath = __DIR__ . '/css/widget_useronline_content.css';
    $userOnlineCssVersion = file_exists($userOnlineCssPath) ? filemtime($userOnlineCssPath) : time();
    echo '<link rel="stylesheet" href="/includes/plugins/userlist/css/widget_useronline_content.css?v='
        . (int)$userOnlineCssVersion . '">' . PHP_EOL;
}

if (!function_exists('useronline_widget_text')) {
    function useronline_widget_text(string $key, string $fallback): string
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

if (!function_exists('useronline_widget_avatar')) {
    function useronline_widget_avatar(int $userID, string $username): string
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

if (!function_exists('useronline_widget_profile_url')) {
    function useronline_widget_profile_url(int $userID): string
    {
        return SeoUrlHandler::convertToSeoUrl('index.php?site=profile&userID=' . $userID);
    }
}

if (!function_exists('useronline_widget_format_date')) {
    function useronline_widget_format_date(?string $value): string
    {
        $ts = strtotime((string)$value);
        return $ts ? date('d.m.Y', $ts) : '-';
    }
}

if (!function_exists('useronline_widget_last_active')) {
    function useronline_widget_last_active(?string $value, bool $isOnline): string
    {
        $ts = strtotime((string)$value);
        if (!$ts) {
            return '-';
        }

        if ($isOnline) {
            return useronline_widget_text('now_on', 'Jetzt online');
        }

        $diff = max(0, time() - $ts);
        $days = (int)floor($diff / 86400);
        $hours = (int)floor(($diff % 86400) / 3600);
        $minutes = (int)floor(($diff % 3600) / 60);

        $parts = [];
        if ($days > 0) {
            $parts[] = $days . ' ' . useronline_widget_text($days === 1 ? 'widget_day' : 'widget_days', $days === 1 ? 'Tag' : 'Tage');
        }
        if ($hours > 0) {
            $parts[] = $hours . ' ' . useronline_widget_text($hours === 1 ? 'widget_hour' : 'widget_hours', $hours === 1 ? 'Stunde' : 'Stunden');
        }
        if ($minutes > 0 && $days === 0) {
            $parts[] = $minutes . ' ' . useronline_widget_text($minutes === 1 ? 'widget_minute' : 'widget_minutes', $minutes === 1 ? 'Minute' : 'Minuten');
        }

        return date('d.m.Y - H:i', $ts) . ($parts ? ' / ' . useronline_widget_text('widget_ago', 'vor') . ' ' . implode(' ', $parts) : '');
    }
}

$settings = mysqli_fetch_assoc(safe_query("SELECT * FROM plugins_userlist_settings WHERE id=1"));
$profileMode = userlist_profile_mode($settings ?: []);
$contextLabels = userlist_context_labels($profileMode);
$onlineTitles = [
    'club' => 'Mitglieder online',
    'business' => 'Team online',
    'gaming' => 'Squad online',
    'general' => 'Personen online',
];
$maxUsers = (int)($settings['users_widget_count'] ?? 5);
if ($maxUsers <= 0) {
    $maxUsers = 5;
}
$widgetSort = $settings['widget_sort'] ?? 'lastlogin';
$showOnlyOnline = (int)($settings['widget_show_online'] ?? 1) === 1;

$orderBy = match ($widgetSort) {
    'username' => 'username ASC',
    'registerdate' => 'registerdate DESC',
    default => 'lastlogin DESC',
};

$where = $showOnlyOnline ? "WHERE is_active = 1 AND is_online = 1" : "WHERE is_active = 1";
$onlineResult = safe_query("
    SELECT userID, username, registerdate, lastlogin, is_online
    FROM users
    $where
    ORDER BY $orderBy
    LIMIT $maxUsers
");

$registeredResult = safe_query("
    SELECT userID, username, registerdate, lastlogin, is_online
    FROM users
    WHERE is_active = 1
    ORDER BY registerdate DESC
    LIMIT $maxUsers
");

$onlineUsers = [];
$onlineCount = 0;
while ($onlineResult && ($row = mysqli_fetch_assoc($onlineResult))) {
    $userID = (int)$row['userID'];
    $usernameRaw = (string)($row['username'] ?? '');
    $isOnline = (int)($row['is_online'] ?? 0) === 1;
    if ($isOnline) {
        $onlineCount++;
    }

    $onlineUsers[] = [
        'id' => $userID,
        'username' => htmlspecialchars($usernameRaw, ENT_QUOTES, 'UTF-8'),
        'profile' => useronline_widget_profile_url($userID),
        'avatar' => useronline_widget_avatar($userID, $usernameRaw),
        'is_online' => $isOnline,
        'status' => $isOnline ? useronline_widget_text('online', 'Online') : useronline_widget_text('offline', 'Offline'),
        'last_active' => useronline_widget_last_active($row['lastlogin'] ?? null, $isOnline),
    ];
}

$newUsers = [];
while ($registeredResult && ($row = mysqli_fetch_assoc($registeredResult))) {
    $userID = (int)$row['userID'];
    $usernameRaw = (string)($row['username'] ?? '');
    $isOnline = (int)($row['is_online'] ?? 0) === 1;

    $newUsers[] = [
        'id' => $userID,
        'username' => htmlspecialchars($usernameRaw, ENT_QUOTES, 'UTF-8'),
        'profile' => useronline_widget_profile_url($userID),
        'avatar' => useronline_widget_avatar($userID, $usernameRaw),
        'is_online' => $isOnline,
        'registerdate' => useronline_widget_format_date($row['registerdate'] ?? null),
        'last_active' => useronline_widget_last_active($row['lastlogin'] ?? null, $isOnline),
    ];
}

$totalUsers = 0;
$totalResult = safe_query("SELECT COUNT(*) AS total_users, SUM(is_online = 1) AS total_online FROM users WHERE is_active = 1");
if ($totalResult && ($totalRow = mysqli_fetch_assoc($totalResult))) {
    $totalUsers = (int)($totalRow['total_users'] ?? 0);
    $totalOnline = (int)($totalRow['total_online'] ?? 0);
} else {
    $totalOnline = $onlineCount;
}
?>

<section class="useronline-content-widget my-4" aria-labelledby="useronline-content-widget-title">
  <div class="useronline-content-widget__head">
    <div>
      <p class="useronline-content-widget__kicker mb-1"><?php echo userlist_h($contextLabels['kicker']); ?></p>
      <h4 id="useronline-content-widget-title" class="useronline-content-widget__title mb-0">
        <i class="bi bi-broadcast-pin" aria-hidden="true"></i>
        <?php echo userlist_h($onlineTitles[$profileMode] ?? $onlineTitles['general']); ?>
      </h4>
    </div>
    <div class="useronline-content-widget__stats" aria-label="User Statistik">
      <span><strong><?php echo $totalOnline; ?></strong> <?php echo htmlspecialchars(useronline_widget_text('online', 'Online'), ENT_QUOTES, 'UTF-8'); ?></span>
      <span><strong><?php echo $totalUsers; ?></strong> <?php echo htmlspecialchars(useronline_widget_text('registered_users', 'Registrierte Benutzer'), ENT_QUOTES, 'UTF-8'); ?></span>
    </div>
  </div>

  <div class="useronline-content-widget__layout">
    <div class="useronline-content-widget__panel">
      <div class="useronline-content-widget__panel-head">
        <span><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> <?php echo htmlspecialchars(useronline_widget_text('online', 'Online'), ENT_QUOTES, 'UTF-8'); ?></span>
        <small><?php echo count($onlineUsers); ?> / <?php echo $maxUsers; ?></small>
      </div>

      <?php if (empty($onlineUsers)): ?>
        <div class="useronline-content-widget__empty">
          <?php echo htmlspecialchars(useronline_widget_text('no_users_online', 'Momentan sind keine Benutzer online.'), ENT_QUOTES, 'UTF-8'); ?>
        </div>
      <?php else: ?>
        <div class="useronline-content-widget__list">
          <?php foreach ($onlineUsers as $user): ?>
            <a class="useronline-content-widget__row<?php echo $user['is_online'] ? ' is-online' : ''; ?>"
               href="<?php echo htmlspecialchars($user['profile'], ENT_QUOTES, 'UTF-8'); ?>">
              <span class="useronline-content-widget__avatar">
                <img src="<?php echo htmlspecialchars($user['avatar'], ENT_QUOTES, 'UTF-8'); ?>"
                     alt="<?php echo $user['username']; ?>">
              </span>
              <span class="useronline-content-widget__info">
                <strong><?php echo $user['username']; ?></strong>
                <small><?php echo htmlspecialchars($user['last_active'], ENT_QUOTES, 'UTF-8'); ?></small>
              </span>
              <span class="useronline-content-widget__status">
                <span aria-hidden="true"></span>
                <?php echo htmlspecialchars($user['status'], ENT_QUOTES, 'UTF-8'); ?>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="useronline-content-widget__panel">
      <div class="useronline-content-widget__panel-head">
        <span><i class="bi bi-person-plus-fill" aria-hidden="true"></i> <?php echo htmlspecialchars(useronline_widget_text('lastregistered', 'Zuletzt registriert'), ENT_QUOTES, 'UTF-8'); ?></span>
        <small>Top <?php echo $maxUsers; ?></small>
      </div>

      <?php if (empty($newUsers)): ?>
        <div class="useronline-content-widget__empty">
          <?php echo htmlspecialchars(useronline_widget_text('no_users_found', 'Keine Benutzer in der Datenbank gefunden.'), ENT_QUOTES, 'UTF-8'); ?>
        </div>
      <?php else: ?>
        <div class="useronline-content-widget__cards">
          <?php foreach ($newUsers as $user): ?>
            <a class="useronline-content-widget__mini-card<?php echo $user['is_online'] ? ' is-online' : ''; ?>"
               href="<?php echo htmlspecialchars($user['profile'], ENT_QUOTES, 'UTF-8'); ?>">
              <span class="useronline-content-widget__mini-avatar">
                <img src="<?php echo htmlspecialchars($user['avatar'], ENT_QUOTES, 'UTF-8'); ?>"
                     alt="<?php echo $user['username']; ?>">
              </span>
              <span>
                <strong><?php echo $user['username']; ?></strong>
                <small><?php echo htmlspecialchars(useronline_widget_text('registered', 'Registriert'), ENT_QUOTES, 'UTF-8'); ?> <?php echo htmlspecialchars($user['registerdate'], ENT_QUOTES, 'UTF-8'); ?></small>
              </span>
              <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
