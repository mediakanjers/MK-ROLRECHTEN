<?php
// =============================================================================
// Updates via GitHub-releases (zelfde aanpak als de updater van mkbase)
// =============================================================================
// Het manifest (mk-rolrechten-update.json in de repo) noemt de nieuwste versie en de zip van de
// release. Beide constanten zijn in wp-config.php te overschrijven, bijvoorbeeld om te testen.

defined('ABSPATH') || exit;

defined('MKRR_UPDATER_URL') || define('MKRR_UPDATER_URL', 'https://raw.githubusercontent.com/mediakanjers/MK-ROLRECHTEN/main/mk-rolrechten-update.json');
// Alleen zips uit de eigen GitHub-releases worden geïnstalleerd, wat het manifest ook zegt
defined('MKRR_UPDATER_DOWNLOAD_PREFIX') || define('MKRR_UPDATER_DOWNLOAD_PREFIX', 'https://github.com/mediakanjers/MK-ROLRECHTEN/releases/download/');

// Eén keer per request, 6 uur bewaard (mislukt: 30 minuten), opnieuw bij "Opnieuw controleren"
function mkrr_update_manifest() {
    static $manifest = false;
    if ($manifest !== false) return $manifest;

    $opnieuw = is_admin() && isset($_GET['force-check']) && current_user_can('update_plugins');
    $cache = $opnieuw ? false : get_site_transient('mkrr_update_manifest');
    if (is_array($cache)) return $manifest = $cache['data'];

    $remote = wp_remote_get(MKRR_UPDATER_URL, ['timeout' => 10, 'headers' => ['Accept' => 'application/json']]);
    $data = null;
    if (!is_wp_error($remote) && wp_remote_retrieve_response_code($remote) === 200) {
        $json = json_decode(wp_remote_retrieve_body($remote));
        if (is_object($json) && isset($json->version) && is_string($json->version)) $data = $json;
    }
    set_site_transient('mkrr_update_manifest', ['data' => $data], $data ? 6 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS);
    return $manifest = $data;
}

function mkrr_update_package($manifest) {
    $url = $manifest->download_url ?? '';
    return is_string($url) && strpos($url, MKRR_UPDATER_DOWNLOAD_PREFIX) === 0 ? $url : '';
}

add_filter('pre_set_site_transient_update_plugins', function ($transient) {
    if (empty($transient->checked)) return $transient;
    $file = plugin_basename(MKRR_FILE);
    $current = $transient->checked[$file] ?? MKRR_VERSION;
    $manifest = mkrr_update_manifest();
    $package = $manifest ? mkrr_update_package($manifest) : '';

    $item = (object) [
        'id' => $file,
        'slug' => 'mk-rolrechten',
        'plugin' => $file,
        'new_version' => $current,
        'url' => 'https://www.mediakanjers.nl',
        'package' => '',
        'icons' => [],
        'banners' => [],
        'requires' => $manifest->requires ?? '',
        'tested' => $manifest->tested ?? '',
        'requires_php' => $manifest->requires_php ?? '',
    ];
    if ($package && version_compare($manifest->version, $current, '>')) {
        $item->new_version = $manifest->version;
        $item->package = $package;
        $transient->response[$file] = $item;
        unset($transient->no_update[$file]);
    } else {
        // In no_update staan maakt de schakelaar "Automatische updates inschakelen" beschikbaar
        $transient->no_update[$file] = $item;
        unset($transient->response[$file]);
    }
    return $transient;
});

// "Details van versie x bekijken": WordPress toont de secties zelf in zijn plugin-popup
add_filter('plugins_api', function ($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== 'mk-rolrechten') return $result;
    $manifest = mkrr_update_manifest();
    return (object) [
        'name' => 'MK Rolrechten',
        'slug' => 'mk-rolrechten',
        'version' => $manifest->version ?? MKRR_VERSION,
        'author' => '<a href="https://www.mediakanjers.nl">Mediakanjers</a>',
        'homepage' => 'https://www.mediakanjers.nl',
        'requires' => $manifest->requires ?? '',
        'tested' => $manifest->tested ?? '',
        'requires_php' => $manifest->requires_php ?? '',
        'last_updated' => $manifest->last_updated ?? '',
        'download_link' => $manifest ? mkrr_update_package($manifest) : '',
        'sections' => [
            'changelog' => !empty($manifest->changelog) ? mkrr_markdown($manifest->changelog) : '<p>Geen changelog beschikbaar.</p>',
        ],
    ];
}, 10, 3);

// Genoeg markdown voor een changelog: koppen, lijstjes, vet en code
function mkrr_markdown($text) {
    $html = '';
    $in_list = false;
    foreach (preg_split('/\R/', (string) $text) as $line) {
        $line = esc_html(trim($line));
        $line = preg_replace(['/\*\*(.+?)\*\*/', '/`(.+?)`/'], ['<strong>$1</strong>', '<code>$1</code>'], $line);
        $is_item = preg_match('/^[-*] (.*)$/', $line, $m);
        if ($in_list && !$is_item) { $html .= '</ul>'; $in_list = false; }
        if ($is_item) {
            if (!$in_list) { $html .= '<ul>'; $in_list = true; }
            $html .= '<li>' . $m[1] . '</li>';
        } elseif (preg_match('/^(#{1,4}) (.*)$/', $line, $m)) {
            $level = min(4, strlen($m[1]) + 2);
            $html .= "<h$level>{$m[2]}</h$level>";
        } elseif ($line !== '') {
            $html .= "<p>$line</p>";
        }
    }
    return $html . ($in_list ? '</ul>' : '');
}
