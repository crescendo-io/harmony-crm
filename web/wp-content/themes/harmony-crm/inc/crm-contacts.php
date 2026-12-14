<?php

declare(strict_types=1);

const HARMONY_CRM_CONTACT_POST_TYPE = 'harmony_contact';
const HARMONY_CRM_PIPELINE_OPTION = 'harmony_crm_pipeline_stages';
const HARMONY_CRM_BOARD_REVISION_OPTION = 'harmony_crm_board_revision';
const HARMONY_CRM_DEMO_STAGES_OPTION = 'harmony_crm_demo_stage_overrides';
const HARMONY_CRM_SEED_CONTACT_COUNT = 100;

/**
 * Colonnes par défaut du pipeline contacts.
 *
 * @return array<string, string> slug => label
 */
function harmony_crm_get_default_pipeline_stages(): array
{
    return [
        'nouvelle_demande'   => __('Nouvelle demande', 'default'),
        'echange_en_cours'   => __('Échange en cours', 'default'),
        'creation_devis'     => __('Création de devis', 'default'),
        'devis_a_relancer'   => __('Devis à relancer', 'default'),
        'negociation'        => __('Négociation', 'default'),
        'facturation'        => __('Facturation', 'default'),
    ];
}

function harmony_crm_normalize_stage_slug(string $slug): string
{
    $slug = sanitize_title($slug);
    $slug = str_replace('-', '_', $slug);

    return sanitize_key($slug);
}

/**
 * Colonnes du pipeline contacts (ordre d’affichage).
 *
 * @return array<string, string> slug => label
 */
function harmony_crm_get_contact_pipeline_stages(): array
{
    $raw = get_option(HARMONY_CRM_PIPELINE_OPTION);
    if (!is_array($raw) || $raw === []) {
        return harmony_crm_get_default_pipeline_stages();
    }

    $stages = [];
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $slug = isset($row['slug']) ? harmony_crm_normalize_stage_slug((string) $row['slug']) : '';
        $label = isset($row['label']) ? sanitize_text_field((string) $row['label']) : '';
        if ($slug !== '' && $label !== '') {
            $stages[$slug] = $label;
        }
    }

    return $stages !== [] ? $stages : harmony_crm_get_default_pipeline_stages();
}

/**
 * @param array<string, string> $slug_to_label
 */
function harmony_crm_set_contact_pipeline_stages(array $slug_to_label): bool
{
    $payload = [];
    foreach ($slug_to_label as $slug => $label) {
        $slug = harmony_crm_normalize_stage_slug((string) $slug);
        $label = sanitize_text_field((string) $label);
        if ($slug === '' || $label === '') {
            continue;
        }
        $payload[] = [
            'slug'  => $slug,
            'label' => $label,
        ];
    }

    if ($payload === []) {
        return false;
    }

    $saved = update_option(HARMONY_CRM_PIPELINE_OPTION, $payload, false);
    if ($saved) {
        harmony_crm_bump_board_revision();
    }

    return $saved;
}

function harmony_crm_get_board_revision(): int
{
    return (int) get_option(HARMONY_CRM_BOARD_REVISION_OPTION, 0);
}

function harmony_crm_bump_board_revision(): void
{
    update_option(HARMONY_CRM_BOARD_REVISION_OPTION, harmony_crm_get_board_revision() + 1, false);
}

/**
 * @return array<string, string> demo contact id => stage slug
 */
function harmony_crm_get_demo_stage_overrides(): array
{
    $raw = get_option(HARMONY_CRM_DEMO_STAGES_OPTION, []);

    return is_array($raw) ? $raw : [];
}

function harmony_crm_set_demo_contact_stage(string $contact_id, string $stage): bool
{
    if (!preg_match('/^demo-\d+$/', $contact_id)) {
        return false;
    }

    $overrides = harmony_crm_get_demo_stage_overrides();
    $overrides[$contact_id] = $stage;

    return update_option(HARMONY_CRM_DEMO_STAGES_OPTION, $overrides, false);
}

function harmony_crm_is_demo_contact_id(string $contact_id): bool
{
    return (bool) preg_match('/^demo-\d+$/', $contact_id);
}

/**
 * @return array{
 *     revision: int,
 *     stages: array<string, string>,
 *     contacts: array<int, array<string, string>>,
 *     total: int
 * }
 */
function harmony_crm_get_contacts_board_payload(): array
{
    $stages = harmony_crm_get_contact_pipeline_stages();
    $by_stage = harmony_crm_get_contacts_by_stage();
    $contacts = [];

    foreach ($stages as $stage_slug => $_label) {
        foreach ($by_stage[$stage_slug] ?? [] as $contact) {
            $contacts[] = [
                'id'           => (string) $contact['id'],
                'stage'        => $contact['stage'],
                'name'         => $contact['name'],
                'company'      => $contact['company'],
                'email'        => $contact['email'],
                'updated_at'   => $contact['updated_at'],
                'date_display' => date_i18n('d/m/Y', strtotime((string) $contact['updated_at'])),
                'initials'     => harmony_crm_get_contact_initials($contact['name']),
            ];
        }
    }

    return [
        'revision' => harmony_crm_get_board_revision(),
        'stages'   => $stages,
        'contacts' => $contacts,
        'total'    => count(harmony_crm_get_contacts()),
    ];
}

/**
 * @param array<string, mixed> $data
 */
function harmony_crm_send_contacts_board_success(array $data): void
{
    $data['revision'] = harmony_crm_get_board_revision();
    wp_send_json_success($data);
}

function harmony_crm_get_first_pipeline_stage_slug(): string
{
    $stages = harmony_crm_get_contact_pipeline_stages();
    $first = array_key_first($stages);

    return is_string($first) ? $first : 'nouvelle_demande';
}

function harmony_crm_make_unique_stage_slug(string $label, array $existing_stages): string
{
    $base = harmony_crm_normalize_stage_slug($label);
    if ($base === '') {
        $base = 'colonne';
    }

    $slug = $base;
    $index = 2;
    while (isset($existing_stages[$slug])) {
        $slug = $base . '_' . $index;
        $index++;
    }

    return $slug;
}

function harmony_crm_assert_pipeline_ajax_request(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

/**
 * @return array<int, array{
 *     id: int|string,
 *     name: string,
 *     company: string,
 *     email: string,
 *     stage: string,
 *     updated_at: string
 * }>
 */
function harmony_crm_get_contacts(): array
{
    $posts = get_posts([
        'post_type'      => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ]);

    if ($posts !== []) {
        $contacts = [];
        $stages = array_keys(harmony_crm_get_contact_pipeline_stages());

        foreach ($posts as $post) {
            $stage = (string) get_post_meta($post->ID, '_harmony_stage', true);
            if (!in_array($stage, $stages, true)) {
                $stage = harmony_crm_get_first_pipeline_stage_slug();
            }

            $contacts[] = [
                'id'         => $post->ID,
                'name'       => get_the_title($post),
                'company'    => (string) get_post_meta($post->ID, '_harmony_company', true),
                'email'      => (string) get_post_meta($post->ID, '_harmony_email', true),
                'stage'      => $stage,
                'updated_at' => get_the_modified_date('Y-m-d', $post),
            ];
        }

        return $contacts;
    }

    return harmony_crm_get_demo_contacts();
}

/**
 * Données de démonstration si aucun contact en base.
 *
 * @return array<int, array{
 *     id: int|string,
 *     name: string,
 *     company: string,
 *     email: string,
 *     stage: string,
 *     updated_at: string
 * }>
 */
function harmony_crm_get_demo_contacts(): array
{
    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $overrides = harmony_crm_get_demo_stage_overrides();

    $contacts = [
        ['id' => 'demo-1', 'name' => 'Emma Collins', 'company' => 'Nextera Solutions', 'email' => 'emma@nextera.io', 'stage' => 'nouvelle_demande', 'updated_at' => '2026-03-12'],
        ['id' => 'demo-2', 'name' => 'Amelia Evans', 'company' => 'Brightline', 'email' => 'amelia@brightline.fr', 'stage' => 'nouvelle_demande', 'updated_at' => '2026-03-11'],
        ['id' => 'demo-3', 'name' => 'Lucas Martin', 'company' => 'Horizon Labs', 'email' => 'lucas@horizonlabs.com', 'stage' => 'echange_en_cours', 'updated_at' => '2026-03-10'],
        ['id' => 'demo-4', 'name' => 'Sarah Chen', 'company' => 'Atlas Group', 'email' => 'sarah@atlasgroup.co', 'stage' => 'echange_en_cours', 'updated_at' => '2026-03-09'],
        ['id' => 'demo-5', 'name' => 'Noah Dubois', 'company' => 'Crescendo Studio', 'email' => 'noah@crescendo.io', 'stage' => 'creation_devis', 'updated_at' => '2026-03-08'],
        ['id' => 'demo-6', 'name' => 'Léa Petit', 'company' => 'Volt Services', 'email' => 'lea@volt.fr', 'stage' => 'devis_a_relancer', 'updated_at' => '2026-03-07'],
        ['id' => 'demo-7', 'name' => 'James Wilson', 'company' => 'Northwind', 'email' => 'james@northwind.com', 'stage' => 'negociation', 'updated_at' => '2026-03-06'],
        ['id' => 'demo-8', 'name' => 'Inès Moreau', 'company' => 'Studio Kline', 'email' => 'ines@studiokline.fr', 'stage' => 'facturation', 'updated_at' => '2026-03-05'],
    ];

    foreach ($contacts as &$contact) {
        $id = (string) $contact['id'];
        if (isset($overrides[$id]) && in_array($overrides[$id], $stages, true)) {
            $contact['stage'] = $overrides[$id];
        }
    }
    unset($contact);

    return $contacts;
}

/**
 * Contacts groupés par colonne du pipeline.
 *
 * @return array<string, array<int, array<string, mixed>>>
 */
function harmony_crm_get_contacts_by_stage(): array
{
    $grouped = [];
    foreach (array_keys(harmony_crm_get_contact_pipeline_stages()) as $stage) {
        $grouped[$stage] = [];
    }

    foreach (harmony_crm_get_contacts() as $contact) {
        $grouped[$contact['stage']][] = $contact;
    }

    return $grouped;
}

/**
 * Initiales d’un contact à partir de son nom.
 */
function harmony_crm_get_contact_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    return $initials !== '' ? $initials : '?';
}

function harmony_crm_find_contact_id_by_email(string $email): int
{
    $email = sanitize_email($email);
    if ($email === '') {
        return 0;
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'   => '_harmony_email',
                'value' => $email,
            ],
        ],
    ]);

    return isset($posts[0]) ? (int) $posts[0] : 0;
}

/**
 * Crée un contact importé (Gmail, etc.) ou 0 si l’e-mail existe déjà.
 */
function harmony_crm_import_contact_from_email(string $name, string $email, string $stage = 'echange_en_cours'): int
{
    $email = sanitize_email($email);
    $name = sanitize_text_field(trim($name));

    if ($email === '') {
        return 0;
    }

    if (harmony_crm_find_contact_id_by_email($email) > 0) {
        return 0;
    }

    if ($name === '') {
        $name = sanitize_text_field(ucfirst((string) strstr($email, '@', true)));
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }

    $post_id = wp_insert_post([
        'post_type'   => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $name,
    ], true);

    if (is_wp_error($post_id)) {
        return 0;
    }

    update_post_meta((int) $post_id, '_harmony_email', $email);
    update_post_meta((int) $post_id, '_harmony_stage', $stage);
    update_post_meta((int) $post_id, '_harmony_company', '');

    return (int) $post_id;
}

/**
 * Enregistrement du type de contenu « Contact ».
 */
function harmony_crm_register_contact_post_type(): void
{
    register_post_type(HARMONY_CRM_CONTACT_POST_TYPE, [
        'labels' => [
            'name'          => __('Contacts CRM', 'default'),
            'singular_name' => __('Contact', 'default'),
            'add_new_item'  => __('Ajouter un contact', 'default'),
            'edit_item'     => __('Modifier le contact', 'default'),
        ],
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => true,
        'menu_icon'    => 'dashicons-groups',
        'supports'     => ['title'],
        'capability_type' => 'post',
    ]);
}
add_action('init', 'harmony_crm_register_contact_post_type');

/**
 * Meta box pipeline / coordonnées (admin).
 */
function harmony_crm_contact_meta_boxes(): void
{
    add_meta_box(
        'harmony_contact_details',
        __('Informations CRM', 'default'),
        'harmony_crm_render_contact_meta_box',
        HARMONY_CRM_CONTACT_POST_TYPE,
        'normal',
        'high'
    );
}
add_action('add_meta_boxes', 'harmony_crm_contact_meta_boxes');

function harmony_crm_render_contact_meta_box(WP_Post $post): void
{
    wp_nonce_field('harmony_contact_save', 'harmony_contact_nonce');

    $stage = (string) get_post_meta($post->ID, '_harmony_stage', true);
    $company = (string) get_post_meta($post->ID, '_harmony_company', true);
    $email = (string) get_post_meta($post->ID, '_harmony_email', true);

    if ($stage === '') {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }
    ?>
    <p>
        <label for="harmony_stage"><strong><?php esc_html_e('Étape', 'default'); ?></strong></label><br>
        <select name="harmony_stage" id="harmony_stage">
            <?php foreach (harmony_crm_get_contact_pipeline_stages() as $slug => $label) : ?>
                <option value="<?php echo esc_attr($slug); ?>" <?php selected($stage, $slug); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <p>
        <label for="harmony_company"><strong><?php esc_html_e('Entreprise', 'default'); ?></strong></label><br>
        <input type="text" class="widefat" name="harmony_company" id="harmony_company" value="<?php echo esc_attr($company); ?>">
    </p>
    <p>
        <label for="harmony_email"><strong><?php esc_html_e('E-mail', 'default'); ?></strong></label><br>
        <input type="email" class="widefat" name="harmony_email" id="harmony_email" value="<?php echo esc_attr($email); ?>">
    </p>
    <?php
}

function harmony_crm_save_contact_meta(int $post_id): void
{
    if (!isset($_POST['harmony_contact_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['harmony_contact_nonce'])), 'harmony_contact_save')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $stage = isset($_POST['harmony_stage']) ? sanitize_text_field(wp_unslash((string) $_POST['harmony_stage'])) : harmony_crm_get_first_pipeline_stage_slug();
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }

    update_post_meta($post_id, '_harmony_stage', $stage);
    update_post_meta($post_id, '_harmony_company', isset($_POST['harmony_company']) ? sanitize_text_field(wp_unslash((string) $_POST['harmony_company'])) : '');
    update_post_meta($post_id, '_harmony_email', isset($_POST['harmony_email']) ? sanitize_email(wp_unslash((string) $_POST['harmony_email'])) : '');

    harmony_crm_bump_board_revision();
}
add_action('save_post_' . HARMONY_CRM_CONTACT_POST_TYPE, 'harmony_crm_save_contact_meta');

/**
 * Génère des contacts de test en base.
 *
 * @param int  $count   Nombre de contacts à créer.
 * @param bool $replace Supprime les contacts existants avant insertion.
 */
function harmony_crm_seed_contacts(int $count = HARMONY_CRM_SEED_CONTACT_COUNT, bool $replace = false): int
{
    if ($replace) {
        $existing = get_posts([
            'post_type'      => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        foreach ($existing as $post_id) {
            wp_delete_post((int) $post_id, true);
        }
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $first_names = ['Emma', 'Lucas', 'Léa', 'Hugo', 'Chloé', 'Nathan', 'Camille', 'Louis', 'Sarah', 'Tom', 'Inès', 'Jules', 'Manon', 'Arthur', 'Julie', 'Noah', 'Clara', 'Adam', 'Zoé', 'Paul'];
    $last_names = ['Martin', 'Bernard', 'Petit', 'Robert', 'Richard', 'Durand', 'Dubois', 'Moreau', 'Laurent', 'Simon', 'Michel', 'Lefebvre', 'Leroy', 'Roux', 'David', 'Bertrand', 'Morel', 'Fournier', 'Girard', 'Bonnet'];
    $companies = ['Nextera', 'Brightline', 'Horizon Labs', 'Atlas Group', 'Crescendo', 'Volt Services', 'Northwind', 'Studio Kline', 'Asteria', 'Moonlane', 'Flowdesk', 'Silverpine', 'Bluegate', 'Corevia', 'Westfield'];

    $created = 0;
    wp_suspend_cache_addition(true);
    wp_defer_term_counting(true);

    for ($i = 1; $i <= $count; $i++) {
        $first = $first_names[array_rand($first_names)];
        $last = $last_names[array_rand($last_names)];
        $name = $first . ' ' . $last . ' ' . $i;
        $company = $companies[array_rand($companies)] . ' ' . wp_rand(10, 99);
        $email = sanitize_title($first . '.' . $last . '.' . $i) . '@example.test';
        $stage = $stages[array_rand($stages)];

        $post_id = wp_insert_post([
            'post_type'   => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $name,
        ], true);

        if (is_wp_error($post_id)) {
            continue;
        }

        update_post_meta((int) $post_id, '_harmony_stage', $stage);
        update_post_meta((int) $post_id, '_harmony_company', $company);
        update_post_meta((int) $post_id, '_harmony_email', $email);
        $created++;
    }

    wp_defer_term_counting(false);
    wp_suspend_cache_addition(false);

    if ($created > 0) {
        harmony_crm_bump_board_revision();
    }

    return $created;
}

/**
 * Endpoint AJAX : déplacement d’un contact dans le pipeline.
 */
function harmony_crm_ajax_update_contact_stage(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    $contact_id_raw = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    $stage = isset($_POST['stage']) ? sanitize_text_field(wp_unslash((string) $_POST['stage'])) : '';
    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());

    if (!in_array($stage, $stages, true)) {
        wp_send_json_error(['message' => __('Étape invalide.', 'default')], 400);
    }

    if (harmony_crm_is_demo_contact_id($contact_id_raw)) {
        if (!harmony_crm_set_demo_contact_stage($contact_id_raw, $stage)) {
            wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
        }

        harmony_crm_bump_board_revision();

        harmony_crm_send_contacts_board_success([
            'contact_id' => $contact_id_raw,
            'stage'      => $stage,
        ]);
    }

    $contact_id = (int) $contact_id_raw;

    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    update_post_meta($contact_id, '_harmony_stage', $stage);
    wp_update_post([
        'ID'                => $contact_id,
        'post_modified'     => current_time('mysql'),
        'post_modified_gmt' => current_time('mysql', true),
    ]);

    harmony_crm_bump_board_revision();

    harmony_crm_send_contacts_board_success([
        'contact_id' => $contact_id,
        'stage'      => $stage,
    ]);
}
add_action('wp_ajax_harmony_update_contact_stage', 'harmony_crm_ajax_update_contact_stage');

/**
 * Endpoint AJAX : état du tableau contacts (synchronisation multi-utilisateurs).
 */
function harmony_crm_ajax_get_contacts_board(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !current_user_can('edit_posts')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    $client_revision = isset($_POST['revision']) ? (int) $_POST['revision'] : -1;
    $current_revision = harmony_crm_get_board_revision();

    if ($client_revision === $current_revision) {
        harmony_crm_send_contacts_board_success(['unchanged' => true]);
        return;
    }

    $payload = harmony_crm_get_contacts_board_payload();
    $payload['unchanged'] = false;
    wp_send_json_success($payload);
}
add_action('wp_ajax_harmony_get_contacts_board', 'harmony_crm_ajax_get_contacts_board');

/**
 * Endpoint AJAX : renommer une colonne du pipeline.
 */
function harmony_crm_ajax_rename_pipeline_stage(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $slug = isset($_POST['stage']) ? harmony_crm_normalize_stage_slug(wp_unslash((string) $_POST['stage'])) : '';
    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $label = trim($label);

    if ($slug === '' || $label === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $stages = harmony_crm_get_contact_pipeline_stages();
    if (!isset($stages[$slug])) {
        wp_send_json_error(['message' => __('Colonne introuvable.', 'default')], 404);
    }

    $stages[$slug] = $label;
    if (!harmony_crm_set_contact_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Enregistrement impossible.', 'default')], 500);
    }

    harmony_crm_send_contacts_board_success([
        'stage' => $slug,
        'label' => $label,
    ]);
}
add_action('wp_ajax_harmony_rename_pipeline_stage', 'harmony_crm_ajax_rename_pipeline_stage');

/**
 * Endpoint AJAX : ajouter une colonne au pipeline.
 */
function harmony_crm_ajax_add_pipeline_stage(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $label = trim($label);

    if ($label === '') {
        $label = __('Nouvelle colonne', 'default');
    }

    $stages = harmony_crm_get_contact_pipeline_stages();
    $slug = harmony_crm_make_unique_stage_slug($label, $stages);
    $stages[$slug] = $label;

    if (!harmony_crm_set_contact_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Enregistrement impossible.', 'default')], 500);
    }

    harmony_crm_send_contacts_board_success([
        'stage' => $slug,
        'label' => $label,
    ]);
}
add_action('wp_ajax_harmony_add_pipeline_stage', 'harmony_crm_ajax_add_pipeline_stage');

function harmony_crm_count_contacts_in_stage(string $stage): int
{
    $query = new WP_Query([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => false,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'   => '_harmony_stage',
                'value' => $stage,
            ],
        ],
    ]);

    return (int) $query->found_posts;
}

/**
 * Endpoint AJAX : supprimer une colonne vide du pipeline.
 */
function harmony_crm_ajax_delete_pipeline_stage(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $slug = isset($_POST['stage']) ? harmony_crm_normalize_stage_slug(wp_unslash((string) $_POST['stage'])) : '';
    if ($slug === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $stages = harmony_crm_get_contact_pipeline_stages();
    if (!isset($stages[$slug])) {
        wp_send_json_error(['message' => __('Colonne introuvable.', 'default')], 404);
    }

    if (count($stages) <= 1) {
        wp_send_json_error(['message' => __('Vous devez conserver au moins une colonne.', 'default')], 400);
    }

    if (harmony_crm_count_contacts_in_stage($slug) > 0) {
        wp_send_json_error(['message' => __('Seules les colonnes vides peuvent être supprimées.', 'default')], 400);
    }

    unset($stages[$slug]);
    if (!harmony_crm_set_contact_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Suppression impossible.', 'default')], 500);
    }

    harmony_crm_send_contacts_board_success(['stage' => $slug]);
}
add_action('wp_ajax_harmony_delete_pipeline_stage', 'harmony_crm_ajax_delete_pipeline_stage');

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    \WP_CLI::add_command('harmony seed-contacts', static function (array $args, array $assoc_args): void {
        $count = isset($assoc_args['count']) ? (int) $assoc_args['count'] : HARMONY_CRM_SEED_CONTACT_COUNT;
        $replace = !empty($assoc_args['replace']);
        $created = harmony_crm_seed_contacts($count, $replace);
        \WP_CLI::success(sprintf('%d contacts créés.', $created));
    });
}