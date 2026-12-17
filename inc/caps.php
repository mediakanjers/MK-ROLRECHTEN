<?php
// =============================================================================
// Rechten (capabilities): groepen, Nederlandse omschrijvingen en de lijst van bekende rechten
// =============================================================================

defined('ABSPATH') || exit;

function mkrr_core_caps() {
    return [
        'Algemeen' => [
            'read' => 'Dashboard en eigen profiel bekijken',
            'edit_dashboard' => 'Dashboard aanpassen',
        ],
        'Berichten' => [
            'edit_posts' => 'Eigen berichten bewerken',
            'edit_others_posts' => 'Berichten van anderen bewerken',
            'edit_published_posts' => 'Gepubliceerde berichten bewerken',
            'edit_private_posts' => 'Privéberichten bewerken',
            'publish_posts' => 'Berichten publiceren',
            'read_private_posts' => 'Privéberichten lezen',
            'delete_posts' => 'Eigen berichten verwijderen',
            'delete_others_posts' => 'Berichten van anderen verwijderen',
            'delete_published_posts' => 'Gepubliceerde berichten verwijderen',
            'delete_private_posts' => 'Privéberichten verwijderen',
        ],
        "Pagina's" => [
            'edit_pages' => "Eigen pagina's bewerken",
            'edit_others_pages' => "Pagina's van anderen bewerken",
            'edit_published_pages' => "Gepubliceerde pagina's bewerken",
            'edit_private_pages' => "Privépagina's bewerken",
            'publish_pages' => "Pagina's publiceren",
            'read_private_pages' => "Privépagina's lezen",
            'delete_pages' => "Eigen pagina's verwijderen",
            'delete_others_pages' => "Pagina's van anderen verwijderen",
            'delete_published_pages' => "Gepubliceerde pagina's verwijderen",
            'delete_private_pages' => "Privépagina's verwijderen",
        ],
        'Media, reacties en categorieën' => [
            'upload_files' => 'Bestanden uploaden (mediabibliotheek)',
            'unfiltered_upload' => 'Elk bestandstype uploaden',
            'moderate_comments' => 'Reacties modereren',
            'manage_categories' => 'Categorieën en tags beheren',
            'manage_links' => 'Links beheren',
        ],
        'Weergave' => [
            'edit_theme_options' => "Menu's, widgets en de customizer",
            'switch_themes' => 'Thema wisselen',
            'install_themes' => "Thema's installeren",
            'update_themes' => "Thema's bijwerken",
            'delete_themes' => "Thema's verwijderen",
            'edit_themes' => 'Themabestanden bewerken',
        ],
        'Plugins' => [
            'activate_plugins' => 'Plugins activeren en deactiveren',
            'install_plugins' => 'Plugins installeren',
            'update_plugins' => 'Plugins bijwerken',
            'delete_plugins' => 'Plugins verwijderen',
            'edit_plugins' => 'Pluginbestanden bewerken',
        ],
        'Gebruikers' => [
            'list_users' => 'Gebruikers bekijken',
            'create_users' => 'Gebruikers aanmaken',
            'edit_users' => 'Gebruikers bewerken',
            'promote_users' => 'Rol van gebruikers wijzigen',
            'delete_users' => 'Gebruikers verwijderen',
            'remove_users' => 'Gebruikers van de site halen',
            'add_users' => 'Bestaande gebruikers toevoegen',
        ],
        'Instellingen en onderhoud' => [
            'manage_options' => 'Instellingen beheren',
            'unfiltered_html' => 'Ongefilterde HTML en scripts plaatsen',
            'import' => 'Importeren',
            'export' => 'Exporteren',
            'update_core' => 'WordPress bijwerken',
            'install_languages' => 'Talen installeren',
            'update_languages' => 'Talen bijwerken',
            'edit_files' => 'Bestanden bewerken',
            'view_site_health_checks' => 'Sitestatus bekijken',
        ],
    ];
}

// Plugin-rechten herkennen aan hun naam
function mkrr_cap_group($cap) {
    foreach (mkrr_core_caps() as $group => $caps) {
        if (isset($caps[$cap])) return $group;
    }
    $prefixes = [
        '/^wpseo_/' => 'Yoast SEO',
        '/^(gravityforms|gform_)/' => 'Gravity Forms',
        '/(woocommerce|_products?$|_product_|_shop_|_shop_orders?)/' => 'WooCommerce',
        '/^(acf|manage_acf)/' => 'Advanced Custom Fields',
        '/^(rocket_|wp_rocket)/' => 'WP Rocket',
        '/^(duplicator|export_duplicator)/' => 'Duplicator',
        '/wpml/' => 'WPML',
    ];
    foreach ($prefixes as $pattern => $group) {
        if (preg_match($pattern, $cap)) return $group;
    }
    return 'Overige (plugins)';
}

// Alle rechten die we kennen: uit de rollen, de kernlijst en eerder weggehaalde rechten
function mkrr_known_caps() {
    static $known = null;
    if ($known !== null) return $known;
    $known = [];
    foreach (wp_roles()->roles as $role) $known += (array) $role['capabilities'];
    foreach (mkrr_core_caps() as $caps) $known += $caps;
    $known += array_flip((array) get_option('mkrr_known_caps', []));
    // level_0..level_10 zijn verouderd sinds WP 3.0
    foreach (array_keys($known) as $cap) {
        if (preg_match('/^level_\d+$/', $cap)) unset($known[$cap]);
    }
    return $known;
}

// Rechten gegroepeerd voor het scherm: [groep => [cap => omschrijving]]
function mkrr_grouped_caps() {
    $core = mkrr_core_caps();
    $groups = array_fill_keys(array_keys($core), []);
    foreach (array_keys(mkrr_known_caps()) as $cap) {
        $group = mkrr_cap_group((string) $cap);
        $groups[$group][$cap] = $core[$group][$cap] ?? '';
    }
    foreach ($groups as $group => &$caps) {
        if (!isset($core[$group])) ksort($caps);
        else $caps = array_merge(array_intersect_key($core[$group], $caps), $caps);
    }
    return array_filter($groups);
}

function mkrr_sanitize_cap($cap) {
    return preg_replace('/[^A-Za-z0-9_\- ]/', '', trim((string) $cap));
}
