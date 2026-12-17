<?php
// =============================================================================
// Beheerpagina: Gebruikers → Rolrechten
// =============================================================================

defined('ABSPATH') || exit;

function mkrr_tabs() {
    return [
        'menu'    => ['label' => 'Menu',          'icoon' => 'M3 6h18M3 12h18M3 18h18'],
        'rechten' => ['label' => 'Rechten',       'icoon' => 'M12 2l8 4v6c0 5-3.5 9-8 10-4.5-1-8-5-8-10V6zM9 12l2 2 4-4'],
        'rollen'  => ['label' => 'Rollen',        'icoon' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'],
        'import'  => ['label' => 'Importeren',    'icoon' => 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3'],
    ];
}

function mkrr_is_page() {
    return is_admin() && ($_GET['page'] ?? '') === MKRR_PAGE;
}

function mkrr_url($args = []) {
    return add_query_arg(array_merge(['page' => MKRR_PAGE], $args), admin_url('users.php'));
}

add_action('admin_menu', function () {
    $hook = add_users_page('Rolrechten', 'Rolrechten', 'manage_options', MKRR_PAGE, 'mkrr_render');
    add_action('load-' . $hook, 'mkrr_handle_post');
});

add_filter('plugin_action_links_' . plugin_basename(MKRR_FILE), function ($links) {
    array_unshift($links, '<a href="' . esc_url(mkrr_url()) . '">Instellingen</a>');
    return $links;
});

add_filter('admin_body_class', function ($classes) {
    if (!mkrr_is_page()) return $classes;
    $classes .= ' mk-admin mkrr-page';
    if (get_user_meta(get_current_user_id(), 'mkbase_dark', true)) $classes .= ' mk-dark';
    return $classes;
});

add_action('admin_enqueue_scripts', function () {
    if (!mkrr_is_page()) return;
    $url = plugin_dir_url(MKRR_FILE) . 'assets/';
    wp_enqueue_style('mkrr-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap', [], null);
    wp_enqueue_style('mkrr', $url . 'admin.css', ['mkrr-fonts'], MKRR_VERSION);
    wp_enqueue_script('mkrr', $url . 'admin.js', [], MKRR_VERSION, true);
});

// Rollen die de huidige gebruiker mag beheren (zoals WordPress zelf bij "Rol wijzigen")
function mkrr_roles() {
    $roles = [];
    foreach (get_editable_roles() as $slug => $role) $roles[$slug] = translate_user_role($role['name']);
    return $roles;
}

function mkrr_current_role() {
    $roles = mkrr_roles();
    $role = sanitize_key($_REQUEST['role'] ?? '');
    if (isset($roles[$role])) return $role;
    return isset($roles['editor']) ? 'editor' : (string) array_key_first($roles);
}

// ── Opslaan ──────────────────────────────────────────────────────────────────
function mkrr_handle_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['mkrr_action'])) return;
    check_admin_referer('mkrr');
    if (!current_user_can('manage_options')) wp_die('Geen toegang', 403);

    $action = sanitize_key($_POST['mkrr_action']);
    $roles = mkrr_roles();
    $role = sanitize_key($_POST['role'] ?? '');
    $tab = ['save_menu' => 'menu', 'save_caps' => 'rechten', 'import' => 'import'][$action] ?? 'rollen';
    $msg = 'opgeslagen';
    $back = ['tab' => $tab, 'role' => $role];

    if (in_array($action, ['save_menu', 'save_caps', 'rename_role', 'delete_role'], true) && !isset($roles[$role])) {
        $msg = 'onbekende-rol';
    } elseif ($action === 'save_menu') {
        $keys = array_map('wp_unslash', (array) ($_POST['keys'] ?? []));
        $on = (array) ($_POST['on'] ?? []);
        $hidden = mkrr_hidden();
        $hidden[$role] = [];
        foreach ($keys as $i => $key) {
            if (empty($on[$i])) $hidden[$role][] = (string) $key;
        }
        update_option('mkrr_hidden', $hidden, true);
    } elseif ($action === 'save_caps') {
        $wp_role = get_role($role);
        $shown = array_map('mkrr_sanitize_cap', (array) wp_unslash($_POST['shown'] ?? []));
        $on = array_flip(array_map('mkrr_sanitize_cap', (array) wp_unslash($_POST['caps'] ?? [])));
        $new = mkrr_sanitize_cap(wp_unslash($_POST['new_cap'] ?? ''));
        if ($new !== '') { $shown[] = $new; $on[$new] = true; }
        $own_role = in_array($role, wp_get_current_user()->roles, true) && !mkrr_is_exempt();
        $removed = [];
        foreach (array_unique($shown) as $cap) {
            if ($cap === '') continue;
            $had = !empty($wp_role->capabilities[$cap]);
            if (isset($on[$cap]) && !$had) {
                $wp_role->add_cap($cap);
            } elseif (!isset($on[$cap]) && $had) {
                // Niet jezelf buitensluiten van deze pagina
                if ($own_role && $cap === 'manage_options') { $msg = 'eigen-rol'; continue; }
                $wp_role->remove_cap($cap);
                $removed[] = $cap;
            }
        }
        // Weggehaalde rechten onthouden, zodat ze in de lijst blijven staan
        if ($removed) update_option('mkrr_known_caps', array_values(array_unique(array_merge((array) get_option('mkrr_known_caps', []), $removed))), false);
    } elseif ($action === 'add_role') {
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $slug = sanitize_key(wp_unslash($_POST['slug'] ?? '')) ?: sanitize_key(sanitize_title($name));
        $from = sanitize_key($_POST['copy'] ?? '');
        if ($name === '' || $slug === '') {
            $msg = 'naam-nodig';
        } elseif (wp_roles()->is_role($slug) || in_array(strtolower($name), array_map('strtolower', wp_roles()->get_names()), true)) {
            $msg = 'bestaat-al';
        } else {
            $caps = ($from && isset($roles[$from])) ? get_role($from)->capabilities : ['read' => true];
            add_role($slug, $name, $caps);
            $msg = 'rol-toegevoegd';
            $back = ['tab' => 'rechten', 'role' => $slug];
        }
    } elseif ($action === 'rename_role') {
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if ($name === '') {
            $msg = 'naam-nodig';
        } else {
            $wp_roles = wp_roles();
            $wp_roles->roles[$role]['name'] = $name;
            $wp_roles->role_names[$role] = $name;
            update_option($wp_roles->role_key, $wp_roles->roles);
            $msg = 'rol-hernoemd';
        }
    } elseif ($action === 'delete_role') {
        $users = count_users()['avail_roles'][$role] ?? 0;
        if ($role === 'administrator' || $role === get_option('default_role')) {
            $msg = 'rol-beschermd';
        } elseif ($users) {
            $msg = 'rol-in-gebruik';
        } else {
            remove_role($role);
            $hidden = mkrr_hidden();
            unset($hidden[$role]);
            update_option('mkrr_hidden', $hidden, true);
            $msg = 'rol-verwijderd';
            $back['role'] = '';
        }
    } elseif ($action === 'import') {
        $imported = mkrr_ame_hidden();
        if ($imported === null) {
            $msg = 'geen-ame';
        } else {
            update_option('mkrr_hidden', $imported, true);
            update_option('mkrr_imported', time(), false);
            $msg = 'geimporteerd';
        }
    }

    wp_safe_redirect(mkrr_url(array_filter($back + ['msg' => $msg])));
    exit;
}

function mkrr_messages() {
    return [
        'opgeslagen'     => ['ok', 'De wijzigingen zijn opgeslagen.'],
        'rol-toegevoegd' => ['ok', 'De rol is toegevoegd. Stel hieronder de rechten in.'],
        'rol-hernoemd'   => ['ok', 'De rol heeft een nieuwe naam.'],
        'rol-verwijderd' => ['ok', 'De rol is verwijderd.'],
        'geimporteerd'   => ['ok', 'De instellingen van Admin Menu Editor zijn overgenomen.'],
        'eigen-rol'      => ['warn', 'Opgeslagen, behalve "manage_options": dat recht kun je niet van je eigen rol afhalen, anders kom je niet meer op deze pagina.'],
        'onbekende-rol'  => ['err', 'Deze rol bestaat niet (meer).'],
        'naam-nodig'     => ['err', 'Vul een naam in.'],
        'bestaat-al'     => ['err', 'Er bestaat al een rol met deze naam.'],
        'rol-beschermd'  => ['err', 'De rol administrator en de standaardrol voor nieuwe gebruikers kun je niet verwijderen.'],
        'rol-in-gebruik' => ['err', 'Deze rol heeft nog gebruikers. Geef die eerst een andere rol.'],
        'geen-ame'       => ['err', 'Er zijn geen instellingen van Admin Menu Editor gevonden.'],
    ];
}

function mkrr_icon($path, $size = 18) {
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . esc_attr($path) . '"/></svg>';
}

// ── Weergave ─────────────────────────────────────────────────────────────────
function mkrr_render() {
    $tabs = mkrr_tabs();
    $tab = sanitize_key($_GET['tab'] ?? 'menu');
    if (!isset($tabs[$tab])) $tab = 'menu';
    $role = mkrr_current_role();
    $saves = in_array($tab, ['menu', 'rechten'], true);
    ?>
    <div class="mk-bar">
        <div class="mk-bar__inner">
            <a class="mk-bar__logo" href="<?php echo esc_url(admin_url()); ?>" aria-label="Naar het dashboard">
                <svg width="32" height="32" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#29A8E0"/><text x="16" y="21" text-anchor="middle" font-family="Plus Jakarta Sans, sans-serif" font-weight="800" font-size="13" fill="#fff">MK</text></svg>
            </a>
            <nav class="mk-bar__crumbs" aria-label="Kruimelpad">
                <span>Mediakanjers</span><span aria-hidden="true">/</span><span>Rolrechten</span><span aria-hidden="true">/</span><span aria-current="page"><?php echo esc_html($tabs[$tab]['label']); ?></span>
            </nav>
            <?php if ($saves) : ?>
                <div class="mk-bar__actions">
                    <span class="mk-bar__dirty" hidden><span></span>Niet opgeslagen</span>
                    <button type="submit" form="mkrr-form" class="mk-btn mk-bar__save"><?php echo mkrr_icon('M20 6 9 17l-5-5', 16); ?>Opslaan</button>
                </div>
            <?php endif; ?>
        </div>
        <nav class="mk-bar__tabs" aria-label="Onderdelen">
            <div class="mk-bar__tabgroep">
                <?php foreach ($tabs as $slug => $t) : ?>
                    <a href="<?php echo esc_url(mkrr_url(['tab' => $slug, 'role' => $role])); ?>"<?php echo $slug === $tab ? ' aria-current="page"' : ''; ?>><?php echo mkrr_icon($t['icoon'], 16) . esc_html($t['label']); ?></a>
                <?php endforeach; ?>
            </div>
        </nav>
    </div>

    <div class="wrap mkrr">
        <h1 class="mk-h1"><?php echo esc_html($tabs[$tab]['label']); ?></h1>
        <hr class="wp-header-end">
        <?php
        $msg = mkrr_messages()[sanitize_key($_GET['msg'] ?? '')] ?? null;
        if ($msg) echo '<div class="mkrr-msg mkrr-msg--' . esc_attr($msg[0]) . '" role="status">' . esc_html($msg[1]) . '</div>';

        if (is_plugin_active('admin-menu-editor-pro/menu-editor.php') || is_plugin_active('admin-menu-editor/menu-editor.php')) {
            echo '<div class="mk-note">' . mkrr_icon('M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z') . '<div><strong>Admin Menu Editor is nog actief.</strong> Controleer of de import klopt en deactiveer hem daarna, anders passen beide plugins het menu aan.</div></div>';
        }

        call_user_func('mkrr_render_' . $tab, $role);
        ?>
    </div>
    <?php
}

function mkrr_role_picker($role, $tab) {
    $counts = count_users()['avail_roles'];
    echo '<div class="mkrr-roles" role="navigation" aria-label="Kies een rol"><span class="mkrr-roles__label">Rol</span><div class="mk-segmented">';
    foreach (mkrr_roles() as $slug => $name) {
        printf(
            '<a href="%s"%s>%s <span class="mkrr-count">%d</span></a>',
            esc_url(mkrr_url(['tab' => $tab, 'role' => $slug])),
            $slug === $role ? ' aria-current="page"' : '',
            esc_html($name),
            (int) ($counts[$slug] ?? 0)
        );
    }
    echo '</div></div>';
}

function mkrr_hidden_fields($action, $role) {
    wp_nonce_field('mkrr');
    echo '<input type="hidden" name="mkrr_action" value="' . esc_attr($action) . '"><input type="hidden" name="role" value="' . esc_attr($role) . '">';
}

function mkrr_render_menu($role) {
    global $mkrr_snapshot;
    $hidden = array_flip(mkrr_hidden()[$role] ?? []);
    $wp_role = get_role($role);
    $protected = array_flip(mkrr_protected_keys());
    $i = 0;
    $row = function ($key, $item, $is_child) use (&$i, $hidden, $wp_role, $protected) {
        $no_cap = $wp_role && $wp_role->name !== 'administrator' && !$wp_role->has_cap($item['cap']);
        $locked = isset($protected[$key]);
        $id = 'mkrr-item-' . $i;
        ?>
        <div class="mkrr-item<?php echo $is_child ? ' mkrr-item--child' : ''; ?>" data-search="<?php echo esc_attr(strtolower($item['title'] . ' ' . $item['slug'])); ?>">
            <input type="hidden" name="keys[<?php echo $i; ?>]" value="<?php echo esc_attr($key); ?>">
            <?php if ($locked) : ?><input type="hidden" name="on[<?php echo $i; ?>]" value="1"><?php endif; ?>
            <label class="mkrr-item__label" for="<?php echo $id; ?>">
                <?php if (!$is_child) echo '<span class="mkrr-item__icon dashicons-before ' . esc_attr(strpos($item['icon'], 'dashicons-') === 0 ? $item['icon'] : 'dashicons-admin-generic') . '" aria-hidden="true"></span>'; ?>
                <span class="mkrr-item__title"><?php echo esc_html($item['title'] ?: $item['slug']); ?></span>
                <code class="mkrr-item__slug"><?php echo esc_html($item['slug']); ?></code>
                <?php if ($no_cap) : ?><span class="mk-pill mk-pill--uit" title="Deze rol mist het recht &quot;<?php echo esc_attr($item['cap']); ?>&quot;. WordPress verbergt dit item dan al.">Geen recht</span><?php endif; ?>
                <?php if ($locked) : ?><span class="mk-pill mk-pill--gepland" title="Deze pagina blijft altijd zichtbaar, zodat je jezelf niet buitensluit.">Altijd zichtbaar</span><?php endif; ?>
            </label>
            <input type="checkbox" class="mkrr-switch" role="switch" id="<?php echo $id; ?>" name="on[<?php echo $i; ?>]" value="1" <?php checked(!isset($hidden[$key])); disabled($locked); ?> aria-label="<?php echo esc_attr(($item['title'] ?: $item['slug']) . ' zichtbaar'); ?>">
        </div>
        <?php
        $i++;
    };
    ?>
    <p class="mk-intro">Kies per rol welke onderdelen van het beheermenu zichtbaar zijn. Een verborgen onderdeel is ook via de directe link niet bereikbaar. Heeft een gebruiker meerdere rollen, dan ziet hij een onderdeel als één van zijn rollen het mag zien.</p>
    <?php mkrr_role_picker($role, 'menu'); ?>
    <?php if ($role === 'administrator') : ?>
        <div class="mkrr-msg mkrr-msg--info">Administrators met een <strong>@mediakanjers.nl</strong>-adres zien altijd alles, wat je hier ook instelt.</div>
    <?php endif; ?>
    <form id="mkrr-form" method="post" class="mkrr-form" data-dirty-check>
        <?php mkrr_hidden_fields('save_menu', $role); ?>
        <div class="mkrr-toolbar">
            <label class="mk-search"><span class="screen-reader-text">Zoeken</span><input type="search" data-filter=".mkrr-item" placeholder="Zoek in het menu…"></label>
            <button type="button" class="mk-btn mk-btn--secondary mk-btn--sm" data-all="1">Alles aan</button>
            <button type="button" class="mk-btn mk-btn--secondary mk-btn--sm" data-all="0">Alles uit</button>
        </div>
        <div class="mkrr-menu">
            <?php foreach ((array) $mkrr_snapshot as $key => $top) : ?>
                <div class="mk-section mkrr-group">
                    <?php $row($key, $top, false); ?>
                    <?php if ($top['children']) : ?>
                        <div class="mkrr-children">
                            <?php foreach ($top['children'] as $child_key => $child) $row($child_key, $child, true); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </form>
    <?php
}

function mkrr_render_rechten($role) {
    $wp_role = get_role($role);
    $caps = $wp_role ? $wp_role->capabilities : [];
    ?>
    <p class="mk-intro">Zet rechten aan om een rol meer te laten doen, of uit om hem te beperken. Wijzigingen gelden direct voor alle gebruikers met deze rol.</p>
    <?php mkrr_role_picker($role, 'rechten'); ?>
    <?php if ($role === 'administrator') : ?>
        <div class="mkrr-msg mkrr-msg--info">Administrators met een <strong>@mediakanjers.nl</strong>-adres houden altijd alle rechten.</div>
    <?php endif; ?>
    <form id="mkrr-form" method="post" class="mkrr-form" data-dirty-check>
        <?php mkrr_hidden_fields('save_caps', $role); ?>
        <div class="mkrr-toolbar">
            <label class="mk-search"><span class="screen-reader-text">Zoeken</span><input type="search" data-filter=".mkrr-cap" placeholder="Zoek een recht…"></label>
            <span class="mkrr-total"><?php echo count(array_filter($caps)); ?> rechten aan</span>
        </div>
        <div class="mkrr-caps">
            <?php foreach (mkrr_grouped_caps() as $group => $list) : ?>
                <section class="mk-section mkrr-capgroup">
                    <header class="mkrr-capgroup__head">
                        <h2 class="mk-h2"><?php echo esc_html($group); ?></h2>
                        <button type="button" class="mk-btn mk-btn--link mk-btn--sm" data-group-toggle>Alles aan/uit</button>
                    </header>
                    <div class="mkrr-capgroup__list">
                        <?php foreach ($list as $cap => $label) : ?>
                            <label class="mkrr-cap" data-search="<?php echo esc_attr(strtolower($cap . ' ' . $label)); ?>">
                                <input type="hidden" name="shown[]" value="<?php echo esc_attr($cap); ?>">
                                <input type="checkbox" name="caps[]" value="<?php echo esc_attr($cap); ?>" <?php checked(!empty($caps[$cap])); ?>>
                                <span><?php if ($label) echo '<span class="mkrr-cap__label">' . esc_html($label) . '</span>'; ?><code><?php echo esc_html($cap); ?></code></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
            <section class="mk-section">
                <h2 class="mk-h2">Eigen recht toevoegen</h2>
                <p class="mk-hint">Voor een recht dat een plugin of het thema controleert, maar dat nog bij geen enkele rol staat.</p>
                <label class="mk-field mkrr-newcap"><span class="mk-field__label">Naam van het recht</span><input type="text" name="new_cap" pattern="[A-Za-z0-9_\- ]*" placeholder="bijv. manage_bookings"></label>
            </section>
        </div>
    </form>
    <?php
}

function mkrr_render_rollen($role) {
    $counts = count_users()['avail_roles'];
    $roles = mkrr_roles();
    $default = get_option('default_role');
    ?>
    <p class="mk-intro">Voeg een rol toe, bijvoorbeeld als kopie van Redacteur met een paar extra rechten. Daarna stel je bij Menu en Rechten in wat de rol mag.</p>
    <div class="mkrr-cols">
        <section class="mk-section">
            <h2 class="mk-h2">Alle rollen</h2>
            <table class="mkrr-table">
                <thead><tr><th>Naam</th><th>Gebruikers</th><th>Rechten</th><th><span class="screen-reader-text">Acties</span></th></tr></thead>
                <tbody>
                <?php foreach ($roles as $slug => $name) :
                    $protected = $slug === 'administrator' || $slug === $default;
                    $wp_role = get_role($slug); ?>
                    <tr>
                        <td>
                            <form method="post" class="mkrr-rename">
                                <?php mkrr_hidden_fields('rename_role', $slug); ?>
                                <label class="screen-reader-text" for="mkrr-name-<?php echo esc_attr($slug); ?>">Naam van <?php echo esc_html($name); ?></label>
                                <input id="mkrr-name-<?php echo esc_attr($slug); ?>" type="text" name="name" value="<?php echo esc_attr(wp_roles()->roles[$slug]['name']); ?>" required>
                                <button type="submit" class="mk-btn mk-btn--secondary mk-btn--sm">Hernoem</button>
                            </form>
                            <code class="mkrr-item__slug"><?php echo esc_html($slug); ?></code>
                        </td>
                        <td><?php echo (int) ($counts[$slug] ?? 0); ?></td>
                        <td><a href="<?php echo esc_url(mkrr_url(['tab' => 'rechten', 'role' => $slug])); ?>"><?php echo count(array_filter($wp_role ? $wp_role->capabilities : [])); ?></a></td>
                        <td class="mkrr-table__actions">
                            <?php if (!$protected) : ?>
                                <form method="post" data-confirm="De rol &quot;<?php echo esc_attr($name); ?>&quot; verwijderen?">
                                    <?php mkrr_hidden_fields('delete_role', $slug); ?>
                                    <button type="submit" class="mk-btn mk-btn--danger mk-btn--sm"<?php disabled(!empty($counts[$slug])); ?> title="<?php echo !empty($counts[$slug]) ? 'Deze rol heeft nog gebruikers' : 'Verwijderen'; ?>">Verwijder</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <section class="mk-section">
            <h2 class="mk-h2">Nieuwe rol</h2>
            <form method="post" class="mkrr-newrole">
                <?php mkrr_hidden_fields('add_role', ''); ?>
                <label class="mk-field"><span class="mk-field__label">Naam</span><input type="text" name="name" required placeholder="bijv. Redacteur plus"></label>
                <label class="mk-field"><span class="mk-field__label">Kopieer rechten van</span>
                    <select name="copy">
                        <option value="">Niets (alleen lezen)</option>
                        <?php foreach ($roles as $slug => $name) printf('<option value="%s"%s>%s</option>', esc_attr($slug), selected($slug, 'editor', false), esc_html($name)); ?>
                    </select>
                </label>
                <button type="submit" class="mk-btn"><?php echo mkrr_icon('M12 5v14M5 12h14', 16); ?>Rol toevoegen</button>
            </form>
        </section>
    </div>
    <?php
}

function mkrr_render_import($role) {
    $available = mkrr_ame_available();
    $when = get_option('mkrr_imported');
    ?>
    <p class="mk-intro">Neem de menu-instellingen van Admin Menu Editor (Pro) over: welke menu-items per rol verborgen of geblokkeerd zijn. Rechten die je in AME bij een rol hebt aangepast, staan al in WordPress zelf en blijven gewoon werken.</p>
    <section class="mk-section mkrr-import">
        <h2 class="mk-h2">Admin Menu Editor</h2>
        <?php if ($available) : ?>
            <p class="mk-text">Er zijn instellingen van Admin Menu Editor gevonden.<?php if ($when) echo ' Laatst geïmporteerd op ' . esc_html(wp_date('j F Y \o\m H:i', (int) $when)) . '.'; ?></p>
            <p class="mk-hint">Importeren overschrijft wat je hier bij Menu hebt ingesteld. Eigen (zelfgemaakte) menu-items, andere menunamen en volgorde neemt Rolrechten niet over, en instellingen per losse gebruiker ook niet.</p>
            <form method="post" data-confirm="De menu-instellingen van Admin Menu Editor importeren? Je huidige instellingen bij Menu worden overschreven.">
                <?php mkrr_hidden_fields('import', ''); ?>
                <button type="submit" class="mk-btn"><?php echo mkrr_icon('M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3', 16); ?>Nu importeren</button>
            </form>
        <?php else : ?>
            <p class="mk-text">Er zijn geen instellingen van Admin Menu Editor gevonden op deze website.</p>
        <?php endif; ?>
    </section>
    <?php
}
