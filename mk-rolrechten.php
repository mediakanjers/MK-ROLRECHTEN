<?php
/*
Plugin Name: MK Rolrechten
Plugin URI: https://www.mediakanjers.nl
Description: Bepaal per rol welke onderdelen van het beheermenu zichtbaar zijn en welke rechten een rol heeft. Vervangt Admin Menu Editor Pro.
Version: 1.0.0
Author: Mediakanjers
Author URI: https://www.mediakanjers.nl
Requires at least: 6.4
Requires PHP: 7.4
Text Domain: mk-rolrechten
*/

defined('ABSPATH') || exit;

define('MKRR_VERSION', '1.0.0');
define('MKRR_FILE', __FILE__);
define('MKRR_PAGE', 'mk-rolrechten');

require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/caps.php';
require __DIR__ . '/inc/import.php';
require __DIR__ . '/inc/admin.php';
require __DIR__ . '/inc/updater.php';

// Eerste activatie: instellingen van Admin Menu Editor (Pro) overnemen, als die er zijn
register_activation_hook(__FILE__, function () {
    if (get_option('mkrr_hidden', null) === null) {
        $hidden = mkrr_ame_hidden();
        add_option('mkrr_hidden', $hidden ?: [], '', true);
        if ($hidden) update_option('mkrr_imported', time(), false);
    }
});
