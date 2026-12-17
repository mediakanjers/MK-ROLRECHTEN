<?php
// =============================================================================
// Import uit Admin Menu Editor (Pro)
// =============================================================================
// AME bewaart de menu-instellingen in de optie ws_menu_editor_pro (of ws_menu_editor) onder
// 'custom_menu'. Per item staat in grant_access welke rol er wel ('role:x' => true) of niet
// (false) bij mag. Rolrechten zelf schrijft AME's rol-editor direct in de WordPress-rollen,
// die hoeven dus niet geïmporteerd te worden.

defined('ABSPATH') || exit;

function mkrr_ame_menu() {
    foreach (['ws_menu_editor_pro', 'ws_menu_editor'] as $name) {
        foreach ([get_option($name), is_multisite() ? get_site_option($name) : null] as $options) {
            if (!is_array($options) || empty($options['custom_menu'])) continue;
            $menu = $options['custom_menu'];
            if (is_string($menu)) $menu = json_decode($menu, true);
            if (is_array($menu) && !empty($menu['tree'])) return $menu;
        }
    }
    return null;
}

function mkrr_ame_available() {
    return mkrr_ame_menu() !== null;
}

// [rol => [sleutel, ...]] uit de AME-configuratie, of null als er niets is
function mkrr_ame_hidden() {
    $menu = mkrr_ame_menu();
    if (!$menu) return null;
    $common = !empty($menu['format']['compressed']) ? ($menu['format']['common']['properties'] ?? []) : [];
    $roles = array_keys(wp_roles()->roles);
    $hidden = [];

    $walk = function ($items, $parent) use (&$walk, &$hidden, $roles, $common) {
        foreach ((array) $items as $item) {
            if (!is_array($item)) continue;
            $item += $common;
            if (!empty($item['custom']) || !empty($item['separator'])) continue;
            $id = $item['template_id'] ?? '';
            if ($id === '' || $id === null) {
                $file = $item['defaults']['file'] ?? ($item['file'] ?? '');
                if ($file === '') continue;
                $id = $parent . '>' . $file;
            }
            foreach ($roles as $role) {
                $actor = 'role:' . $role;
                $denied = isset($item['grant_access'][$actor]) && $item['grant_access'][$actor] === false;
                $cosmetic = !empty($item['hidden_from_actor'][$actor]) || !empty($item['hidden']);
                if ($denied || $cosmetic) $hidden[$role][] = $id;
            }
            if (!empty($item['items'])) $walk($item['items'], $id[0] === '>' ? substr($id, 1) : $parent);
        }
    };
    $walk($menu['tree'], '');

    return array_map('array_values', array_map('array_unique', $hidden));
}
