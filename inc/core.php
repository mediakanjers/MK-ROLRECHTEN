<?php
// =============================================================================
// Kern: wie valt erbuiten, welke menu-items zijn verborgen en welke URL's zijn geblokkeerd
// =============================================================================
// Opslag: optie mkrr_hidden = [rol => [sleutel, ...]]. Een sleutel is '>slug' voor een hoofdmenu
// en 'ouder>slug' voor een submenu, hetzelfde als de template_id van Admin Menu Editor.

defined('ABSPATH') || exit;

// Administrators met een @mediakanjers.nl-adres (en super-admins op multisite) zien altijd alles
function mkrr_is_exempt($user = null) {
    static $cache = [];
    $user = $user ?: wp_get_current_user();
    if (!$user || !$user->exists()) return false;
    if (!isset($cache[$user->ID])) {
        $exempt = (in_array('administrator', (array) $user->roles, true) && preg_match('/@mediakanjers\.nl$/i', (string) $user->user_email))
            || (is_multisite() && is_super_admin($user->ID));
        $cache[$user->ID] = (bool) apply_filters('mkrr_is_exempt', $exempt, $user);
    }
    return $cache[$user->ID];
}

function mkrr_hidden() {
    $hidden = get_option('mkrr_hidden', []);
    return is_array($hidden) ? $hidden : [];
}

// Pagina's die nooit verborgen worden, zodat niemand zichzelf buitensluit
function mkrr_protected_keys() {
    return ['users.php>' . MKRR_PAGE];
}

// Verborgen sleutels voor een gebruiker: alleen verborgen als ál zijn rollen het verbergen
function mkrr_hidden_for_user($user = null) {
    $user = $user ?: wp_get_current_user();
    $roles = (array) $user->roles;
    if (!$roles || mkrr_is_exempt($user)) return [];
    $all = mkrr_hidden();
    $sets = [];
    foreach ($roles as $role) $sets[] = array_flip($all[$role] ?? []);
    $hidden = count($sets) > 1 ? array_intersect_key(...$sets) : $sets[0];
    foreach (mkrr_protected_keys() as $key) unset($hidden[$key]);
    return $hidden;
}

// Menutitel zonder tellers ("Plugins 3") en html
function mkrr_clean_title($title) {
    // Tellers (bijv. "Plugins 3", "Forms 1") staan altijd in een <span> achter de titel
    $title = preg_replace('/<span.*$/is', '', (string) $title);
    return trim(html_entity_decode(wp_strip_all_tags($title), ENT_QUOTES, 'UTF-8'));
}

// Hoe WordPress de link van een menu-item opbouwt: pluginpagina (?page=) of gewoon bestand
function mkrr_item_target($slug, $parent = '') {
    if (strpos($slug, '://') !== false) return null;
    if (get_plugin_page_hook($slug, $parent ?: $slug) || !preg_match('/\.php(\?|$)/', $slug)) return ['page' => $slug];
    $parts = explode('?', $slug, 2);
    parse_str($parts[1] ?? '', $args);
    return ['path' => $parts[0], 'args' => $args];
}

// Het volledige menu zoals WordPress het voor deze gebruiker opbouwt, vóór we iets verbergen
function mkrr_menu_snapshot() {
    global $menu, $submenu;
    $items = [];
    $sorted = (array) $menu;
    ksort($sorted); // WordPress sorteert pas na admin_menu
    foreach ($sorted as $item) {
        $slug = $item[2] ?? '';
        if ($slug === '' || strpos($item[4] ?? '', 'wp-menu-separator') !== false) continue;
        $children = [];
        foreach ((array) ($submenu[$slug] ?? []) as $sub) {
            $children[$slug . '>' . $sub[2]] = [
                'title' => mkrr_clean_title($sub[0]), 'cap' => $sub[1], 'slug' => $sub[2], 'parent' => $slug,
                'target' => mkrr_item_target($sub[2], $slug),
            ];
        }
        $items['>' . $slug] = [
            'title' => mkrr_clean_title($item[0]), 'cap' => $item[1], 'slug' => $slug, 'parent' => '',
            'icon' => $item[6] ?? '', 'target' => mkrr_item_target($slug), 'children' => $children,
        ];
    }
    return $items;
}

add_action('admin_menu', 'mkrr_filter_menu', PHP_INT_MAX);
function mkrr_filter_menu() {
    global $menu, $submenu, $mkrr_snapshot;
    $mkrr_snapshot = mkrr_menu_snapshot();
    $hidden = mkrr_hidden_for_user();
    if (!$hidden) return;
    $protected = array_flip(mkrr_protected_keys());

    foreach ((array) $menu as $i => $item) {
        $slug = $item[2] ?? '';
        $top_hidden = isset($hidden['>' . $slug]);
        $had_children = !empty($submenu[$slug]);
        foreach ((array) ($submenu[$slug] ?? []) as $j => $sub) {
            $key = $slug . '>' . $sub[2];
            if (($top_hidden || isset($hidden[$key])) && !isset($protected[$key])) unset($submenu[$slug][$j]);
        }
        // Hoofdmenu weg als het zelf verborgen is of al zijn submenu's verborgen zijn
        if (($top_hidden && empty($submenu[$slug])) || ($had_children && empty($submenu[$slug]))) {
            unset($menu[$i], $submenu[$slug]);
        }
    }
}

// Sleutels van de menu-items die bij de huidige URL horen (meest specifieke match)
function mkrr_current_keys() {
    global $mkrr_snapshot, $pagenow;
    $page = isset($_GET['page']) && is_string($_GET['page']) ? wp_unslash($_GET['page']) : null;
    $best = [];
    $score = -1;
    foreach ((array) $mkrr_snapshot as $key => $top) {
        $candidates = $top['children'];
        // Een hoofdmenu met submenu's linkt naar zijn eerste submenu; alleen de submenu's tellen
        if (!$candidates) $candidates = [$key => $top];
        foreach ($candidates as $k => $item) {
            $t = $item['target'];
            if (!$t) continue;
            if ($page !== null) {
                if (($t['page'] ?? null) !== $page) continue;
                $s = 0;
            } else {
                if (isset($t['page']) || $t['path'] !== $pagenow) continue;
                foreach ($t['args'] as $arg => $value) {
                    if (!isset($_GET[$arg]) || !is_string($_GET[$arg]) || wp_unslash($_GET[$arg]) !== (string) $value) continue 2;
                }
                $s = count($t['args']);
            }
            if ($s > $score) { $score = $s; $best = []; }
            if ($s === $score) $best[] = $k;
        }
    }
    return $best;
}

// Verborgen = ook geblokkeerd. admin_init draait na admin_menu, dus de snapshot is er al.
add_action('admin_init', function () {
    if (wp_doing_ajax() || !is_user_logged_in()) return;
    $hidden = mkrr_hidden_for_user();
    if (!$hidden) return;
    $keys = mkrr_current_keys();
    if (!$keys) return;
    foreach ($keys as $key) {
        $parent = strstr($key, '>', true);
        if (!isset($hidden[$key]) && !($parent !== '' && isset($hidden['>' . $parent]))) return;
    }

    // Dashboard verborgen: stuur door naar het eerste zichtbare menu-item in plaats van een foutmelding
    global $pagenow, $menu;
    if ($pagenow === 'index.php' && empty($_GET)) {
        foreach ((array) $menu as $item) {
            if (empty($item[2]) || strpos($item[4] ?? '', 'wp-menu-separator') !== false || $item[2] === 'index.php') continue;
            wp_safe_redirect(mkrr_menu_url($item[2]));
            exit;
        }
    }
    wp_die(
        '<h1>Geen toegang</h1><p>Je hebt geen rechten om deze pagina te bekijken.</p><p><a href="' . esc_url(admin_url('profile.php')) . '">Naar je profiel</a></p>',
        'Geen toegang',
        ['response' => 403]
    );
}, 1);

function mkrr_menu_url($slug, $parent = '') {
    global $submenu;
    if (!$parent && !empty($submenu[$slug])) {
        $first = reset($submenu[$slug]);
        return mkrr_menu_url($first[2], $slug);
    }
    $t = mkrr_item_target($slug, $parent);
    if (!$t) return $slug;
    if (isset($t['page'])) {
        $base = ($parent && preg_match('/\.php$/', $parent) && $parent !== 'admin.php') ? $parent : 'admin.php';
        return admin_url($base . '?page=' . rawurlencode($slug));
    }
    return admin_url($slug);
}

// Mediakanjers-accounts houden alle rechten, ook als die bij de rol administrator zijn weggehaald
add_filter('user_has_cap', function ($allcaps, $caps, $args, $user) {
    if (!$user instanceof WP_User || !mkrr_is_exempt($user)) return $allcaps;
    $known = mkrr_known_caps();
    foreach ((array) $caps as $cap) {
        if (isset($known[$cap]) && $cap !== 'unfiltered_upload') $allcaps[$cap] = true;
    }
    return $allcaps;
}, 999, 4);
