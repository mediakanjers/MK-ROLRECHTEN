<?php
// Instellingen opruimen. Rollen en rechten blijven staan: die horen bij WordPress zelf.
defined('WP_UNINSTALL_PLUGIN') || exit;
delete_option('mkrr_hidden');
delete_option('mkrr_known_caps');
delete_option('mkrr_imported');
