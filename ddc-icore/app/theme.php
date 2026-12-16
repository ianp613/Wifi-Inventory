<?php
/** Per-person colour theme. Saved on the account, and in a cookie so the sign-in page matches. */

// key => [label, description, group, colours for the preview: nav, bg, card, accent]
const THEMES = [
    'system'     => ['System',    'Follows your device: light by day, dark by night.', 'Everyday', ['#0e1a29', '#f3f6f8', '#ffffff', '#0f766e']],
    'light'      => ['Light',     'Clean and bright. The default look.',               'Everyday', ['#0e1a29', '#f3f6f8', '#ffffff', '#0f766e']],
    'dark'       => ['Dark',      'Easy on the eyes in a dim room.',                   'Everyday', ['#070d18', '#0b1220', '#131c2e', '#2dd4bf']],
    'cloud'      => ['Cloud',     'Soft sky blue with drifting clouds.',               'Everyday', ['#243f66', '#eaf1fa', '#ffffff', '#2563eb']],
    'ocean'      => ['Ocean',     'Deep blue-green with rising bubbles.',              'Everyday', ['#083a55', '#e8f5f8', '#ffffff', '#0e7490']],
    'christmas'  => ['Christmas', 'Pine green and red, with falling snow.',            'Seasons & holidays', ['#123a2c', '#f8f4ee', '#ffffff', '#b3202a']],
    'newyear'    => ['New Year',  'Midnight and gold, with confetti.',                 'Seasons & holidays', ['#0a0716', '#120f24', '#1c1836', '#f5c542']],
    'valentines' => ['Valentines','Rose and wine, with floating hearts.',              'Seasons & holidays', ['#5b1230', '#fff1f4', '#ffffff', '#d6336c']],
    'sakura'     => ['Sakura',    'Cherry-blossom pink with falling petals.',          'Seasons & holidays', ['#3d2338', '#fff5f8', '#ffffff', '#be185d']],
    'summer'     => ['Summer',    'Sunny yellow and orange over deep sea blue.',       'Seasons & holidays', ['#0b5d7a', '#fff8e6', '#ffffff', '#ea580c']],
    'autumn'     => ['Autumn',    'Warm browns and amber, with falling leaves. (Also the fall look.)', 'Seasons & holidays', ['#3b2314', '#faf2e7', '#fffdf9', '#b45309']],
    'space'      => ['Space',     'Deep space with rockets, shooting stars and an asteroid belt.', 'Fun', ['#03040f', '#060818', '#0e1230', '#8b7bff']],
    'halloween'  => ['Halloween', 'Dark purple and pumpkin orange, with bats.',        'Seasons & holidays', ['#0b0610', '#140c1c', '#1f1429', '#f97316']],
];

/** Decorations: 0 = off, 1 = on (but hidden if the device asks for reduced motion), 2 = on even then. */
function fx_clean($v): int { $v = (int) $v; return $v >= 0 && $v <= 2 ? $v : 1; }

function theme_clean(?string $t): string { return isset(THEMES[$t ?? '']) ? $t : 'system'; }

/** The theme to draw this page with: the signed-in person's choice, else the cookie, else System. */
function user_theme(): array
{
    static $t = null;
    if ($t !== null) return $t;
    $t = ['theme' => theme_clean($_COOKIE['ddc_theme'] ?? null), 'fx' => fx_clean($_COOKIE['ddc_fx'] ?? 1)];
    $u = current_user();
    if ($u) {
        try {
            $row = ipf_run('SELECT theme, fx FROM inv_user_prefs WHERE user_id = ?', [$u['id']])->fetch(PDO::FETCH_ASSOC);
            if ($row) $t = ['theme' => theme_clean($row['theme']), 'fx' => fx_clean($row['fx'])];
        } catch (Throwable) { /* keep the cookie value */ }
    }
    return $t;
}

function theme_cookie(string $theme, int $fx): void
{
    if (headers_sent()) return;
    $opt = ['expires' => time() + 86400 * 365, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])];
    setcookie('ddc_theme', $theme, $opt);
    setcookie('ddc_fx', (string) $fx, $opt);
}

function theme_save(string $theme, int $fx): void
{
    $theme = theme_clean($theme);
    $u = current_user();
    try {
        ipf_run('INSERT INTO inv_user_prefs (user_id, theme, fx) VALUES (?,?,?) ON DUPLICATE KEY UPDATE theme = VALUES(theme), fx = VALUES(fx)', [$u['id'], $theme, $fx]);
    } catch (PDOException $e) {
        error_log('DDC ICORE theme save failed: ' . $e->getMessage());
        throw new UserError('Could not save the theme' . (can('settings.manage') ? ' (database: ' . mb_substr($e->getMessage(), 0, 200) . (isset($GLOBALS['ipf_ddl_error']) ? ' | creating the table failed: ' . mb_substr($GLOBALS['ipf_ddl_error'], 0, 250) : '') . ')' : '. Please tell the administrator.'));
    }
    theme_cookie($theme, $fx);
    flash(THEMES[$theme][0] . ' theme applied.');
}
