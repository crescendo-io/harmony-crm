<?php

declare(strict_types=1);

const HARMONY_CRM_CONTACT_POST_TYPE = 'harmony_contact';
const HARMONY_CRM_PIPELINE_OPTION = 'harmony_crm_pipeline_stages';
const HARMONY_CRM_BOARD_REVISION_OPTION = 'harmony_crm_board_revision';
const HARMONY_CRM_DEMO_STAGES_OPTION = 'harmony_crm_demo_stage_overrides';
const HARMONY_CRM_DEMO_TASKS_OPTION = 'harmony_crm_demo_contact_tasks';
const HARMONY_CRM_SEED_CONTACT_COUNT = 2000;
const HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE = 40;
const HARMONY_CRM_BOARD_LAZY_SYNC_THRESHOLD = 150;

/**
 * Marque une requête contacts pour tri pipeline : dernière activité (création ou modification) en premier.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function harmony_crm_contact_board_query_args(array $args): array
{
    $args['harmony_crm_board_activity_order'] = true;

    return $args;
}

function harmony_crm_contact_board_posts_orderby(string $orderby, WP_Query $query): string
{
    if (!$query->get('harmony_crm_board_activity_order')) {
        return $orderby;
    }

    global $wpdb;

    return "GREATEST({$wpdb->posts}.post_date_gmt, {$wpdb->posts}.post_modified_gmt) DESC, {$wpdb->posts}.ID DESC";
}
add_filter('posts_orderby', 'harmony_crm_contact_board_posts_orderby', 10, 2);

/**
 * @param array<int, array<string, mixed>> $contacts
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_sort_contacts_by_activity_desc(array $contacts): array
{
    usort($contacts, static function (array $a, array $b): int {
        $left = (string) ($a['updated_at'] ?? '');
        $right = (string) ($b['updated_at'] ?? '');
        $cmp = strcmp($right, $left);
        if ($cmp !== 0) {
            return $cmp;
        }
        $id_a = (string) ($a['id'] ?? '');
        $id_b = (string) ($b['id'] ?? '');
        if (is_numeric($id_a) && is_numeric($id_b)) {
            return (int) $id_b <=> (int) $id_a;
        }

        return strcmp($id_b, $id_a);
    });

    return $contacts;
}

function harmony_crm_contact_activity_date_ymd(WP_Post $post): string
{
    $modified = get_post_modified_time('U', true, $post);
    $created = get_post_time('U', true, $post);
    $ts = max((int) $modified, (int) $created);

    return $ts > 0 ? gmdate('Y-m-d', $ts) : '';
}

function harmony_crm_dashboard_pipeline_stage_index(string $slug, array $stages): int
{
    $index = 0;
    foreach (array_keys($stages) as $stage_slug) {
        if ((string) $stage_slug === $slug) {
            return $index;
        }
        $index++;
    }

    return 0;
}

/**
 * @param array<string, mixed> $contact
 * @param array<string, string> $stages
 * @return array<string, mixed>
 */
function harmony_crm_format_dashboard_recent_contact(array $contact, array $stages): array
{
    $board = harmony_crm_format_contact_for_board($contact);
    $activity = (string) ($contact['updated_at'] ?? '');
    $stage = (string) ($board['stage'] ?? harmony_crm_get_first_pipeline_stage_slug());

    $date_display = harmony_crm_format_date_short($activity !== '' ? $activity : 'now');
    $company = trim((string) ($board['company'] ?? ''));
    $job_title = trim((string) ($contact['job_title'] ?? ''));

    return [
        'id'              => (string) ($board['id'] ?? ''),
        'name'            => (string) ($board['name'] ?? ''),
        'company'         => $company,
        'job_title'       => $job_title,
        'subtitle'        => trim(implode(' · ', array_filter([$company, $job_title]))),
        'email'           => (string) ($board['email'] ?? ''),
        'phone'           => (string) ($board['phone'] ?? ''),
        'stage'           => $stage,
        'stage_label'     => (string) ($board['stage_label'] ?? ($stages[$stage] ?? $stage)),
        'stage_index'     => harmony_crm_dashboard_pipeline_stage_index($stage, $stages),
        'priority'        => (string) ($board['priority'] ?? 'medium'),
        'priority_label'  => (string) ($board['priority_label'] ?? ''),
        'deal_value'      => trim((string) ($contact['deal_value'] ?? '')),
        'initials'        => (string) ($board['initials'] ?? ''),
        'date_display'    => $date_display,
        'activity_ymd'    => $activity,
        'activity_label'  => sprintf(
            /* translators: %s: formatted date */
            __('Activité · %s', 'default'),
            $date_display
        ),
    ];
}

/**
 * @return array{total: int, pipeline: list<array{slug: string, label: string, count: int, index: int}>, recent_contacts: list<array<string, mixed>>}
 */
function harmony_crm_build_dashboard_commercial_payload(int $recent_limit = 6): array
{
    $stages = harmony_crm_get_contact_pipeline_stages();
    $counts = harmony_crm_get_stage_contact_counts();
    $pipeline = [];
    $index = 0;
    $total = array_sum($counts);
    foreach ($stages as $slug => $label) {
        $count = (int) ($counts[$slug] ?? 0);
        $pipeline[] = [
            'slug'    => (string) $slug,
            'label'   => (string) $label,
            'count'   => $count,
            'index'   => $index,
            'percent' => $total > 0 ? (int) round(($count / $total) * 100) : 0,
        ];
        $index++;
    }

    return [
        'total'           => $total,
        'pipeline'        => $pipeline,
        'recent_contacts' => harmony_crm_query_recent_contacts_for_dashboard($recent_limit),
    ];
}

/**
 * Derniers contacts enregistrés ou modifiés (tableau de bord).
 *
 * @return list<array{id: string, name: string, company: string, stage_label: string, date_display: string}>
 */
function harmony_crm_query_recent_contacts_for_dashboard(int $limit = 8): array
{
    $limit = max(1, min(20, $limit));
    $stages = harmony_crm_get_contact_pipeline_stages();

    if (harmony_crm_board_uses_demo_contacts()) {
        $rows = [];
        foreach (harmony_crm_sort_contacts_by_activity_desc(harmony_crm_get_demo_contacts()) as $contact) {
            if (count($rows) >= $limit) {
                break;
            }
            $contact_id = (string) ($contact['id'] ?? '');
            if ($contact_id === '' || !harmony_crm_contact_visible_for_data_scope($contact_id)) {
                continue;
            }
            $rows[] = harmony_crm_format_dashboard_recent_contact($contact, $stages);
        }

        return $rows;
    }

    $pool = max($limit * 4, 32);
    $posts = get_posts(harmony_crm_contact_board_query_args([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => $pool,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]));

    $rows = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (!harmony_crm_contact_visible_for_data_scope((string) $post->ID)) {
            continue;
        }
        $contact = harmony_crm_map_post_to_contact($post);
        $contact['updated_at'] = harmony_crm_contact_activity_date_ymd($post);
        $rows[] = harmony_crm_format_dashboard_recent_contact($contact, $stages);
        if (count($rows) >= $limit) {
            break;
        }
    }

    return $rows;
}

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
        'devis_a_relancer'   => __('À relancer', 'default'),
        'negociation'        => __('Négociation', 'default'),
        'projet_gagne'       => __('Projet gagné', 'default'),
        'facturation'        => __('Facturation', 'default'),
        'projet_perdu'       => __('Perdu', 'default'),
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
 * Tâches brutes d’un contact de démonstration (stockage ou défaut embarqué).
 *
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_get_demo_contact_tasks_raw(string $contact_id): array
{
    $base = [];
    foreach (harmony_crm_get_demo_contacts() as $contact) {
        if ((string) ($contact['id'] ?? '') !== $contact_id) {
            continue;
        }
        $tasks = $contact['tasks'] ?? [];
        $base = is_array($tasks) ? $tasks : [];
        break;
    }

    $storage = get_option(HARMONY_CRM_DEMO_TASKS_OPTION, []);
    if (!is_array($storage)) {
        return $base;
    }

    $stored = $storage[$contact_id] ?? null;
    if (!is_array($stored)) {
        return $base;
    }

    return $stored;
}

/**
 * @param array<int, array<string, mixed>> $tasks
 */
function harmony_crm_save_demo_contact_tasks(string $contact_id, array $tasks): void
{
    if (!harmony_crm_is_demo_contact_id($contact_id)) {
        return;
    }

    $storage = get_option(HARMONY_CRM_DEMO_TASKS_OPTION, []);
    if (!is_array($storage)) {
        $storage = [];
    }

    $to_store = [];
    foreach ($tasks as $task) {
        if (!is_array($task)) {
            continue;
        }
        $to_store[] = harmony_crm_normalize_contact_task($task);
    }

    $storage[$contact_id] = $to_store;
    update_option(HARMONY_CRM_DEMO_TASKS_OPTION, $storage, false);
}

/**
 * @return array{
 *     revision: int,
 *     stages: array<string, string>,
 *     contacts: array<int, array<string, string>>,
 *     total: int
 * }
 */
function harmony_crm_get_contacts_board_payload(string $search = ''): array
{
    $search = harmony_crm_sanitize_board_search_query($search);
    $stages = harmony_crm_get_contact_pipeline_stages();
    $stage_counts = harmony_crm_get_stage_contact_counts($search);
    $total = array_sum($stage_counts);
    $lazy_sync = $search === '' && $total >= HARMONY_CRM_BOARD_LAZY_SYNC_THRESHOLD;

    $payload = [
        'revision'     => harmony_crm_get_board_revision(),
        'stages'       => $stages,
        'total'        => $total,
        'stage_counts' => $stage_counts,
        'lazy_sync'    => $lazy_sync,
        'search'       => $search,
        'contacts'     => [],
    ];

    if (!$lazy_sync) {
        foreach ($stages as $stage_slug => $_label) {
            foreach (harmony_crm_query_contacts_for_stage($stage_slug, 0, 5000, $search) as $contact) {
                $contact_id = (string) ($contact['id'] ?? '');
                if ($contact_id !== '' && !harmony_crm_contact_visible_for_data_scope($contact_id)) {
                    continue;
                }
                $payload['contacts'][] = harmony_crm_format_contact_for_board($contact);
            }
        }
    }

    return $payload;
}

/**
 * @param array<string, mixed> $data
 */
function harmony_crm_send_contacts_board_success(array $data): void
{
    $data['revision'] = harmony_crm_get_board_revision();
    $data = array_merge($data, harmony_crm_get_access_mode_payload_for_client());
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

function harmony_crm_assert_pipeline_ajax_request(string $view_module = 'contacts'): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !harmony_crm_current_user_can_view($view_module)) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_assert_pipeline_write_ajax_request(string $view_module = 'contacts'): void
{
    harmony_crm_assert_pipeline_ajax_request($view_module);
    harmony_crm_assert_crm_write_ajax_request();
}

function harmony_crm_assert_can_edit_crm_contact(string $contact_id_raw, string $cap = 'edit'): void
{
    if ($contact_id_raw === '' || !harmony_crm_contact_visible_for_data_scope($contact_id_raw)) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    if (harmony_crm_user_has_custom_crm_role()) {
        return;
    }

    $contact_id = (int) $contact_id_raw;
    if ($contact_id <= 0) {
        return;
    }

    $allowed = $cap === 'delete'
        ? current_user_can('delete_post', $contact_id)
        : current_user_can('edit_post', $contact_id);

    if (!$allowed) {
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
function harmony_crm_board_uses_demo_contacts(): bool
{
    $ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);

    return $ids === [];
}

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

            $contacts[] = harmony_crm_map_post_to_contact($post, $stage);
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
        [
            'id' => 'demo-1', 'name' => 'Emma Collins', 'company' => 'Nextera Solutions', 'email' => 'emma@nextera.io',
            'phone' => '+33 1 84 80 12 00', 'mobile' => '+33 6 12 34 56 78', 'job_title' => 'Directrice marketing',
            'linkedin' => 'https://www.linkedin.com/in/emma-collins', 'website' => 'https://nextera.io',
            'address_line' => '12 rue de la Paix', 'postal_code' => '75002', 'city' => 'Paris', 'country' => 'France',
            'industry' => 'SaaS B2B', 'source' => 'salon', 'priority' => 'high', 'deal_value' => '24 000 €',
            'notes' => "Intéressée par notre offre annuelle.\nBudget validé côté direction.", 'stage' => 'nouvelle_demande', 'updated_at' => '2026-03-12',
            'tasks' => [
                [
                    'id'           => 'demo-task-1',
                    'title'        => 'Envoyer proposition commerciale',
                    'due_date'     => '2026-03-18',
                    'assignee_id'  => 0,
                    'done'         => false,
                    'comment'      => 'Valider les options annuelles avec l’équipe produit.',
                ],
            ],
        ],
        ['id' => 'demo-2', 'name' => 'Amelia Evans', 'company' => 'Brightline', 'email' => 'amelia@brightline.fr', 'phone' => '', 'notes' => '', 'stage' => 'nouvelle_demande', 'updated_at' => '2026-03-11'],
        ['id' => 'demo-3', 'name' => 'Lucas Martin', 'company' => 'Horizon Labs', 'email' => 'lucas@horizonlabs.com', 'phone' => '', 'notes' => '', 'stage' => 'echange_en_cours', 'updated_at' => '2026-03-10'],
        ['id' => 'demo-4', 'name' => 'Sarah Chen', 'company' => 'Atlas Group', 'email' => 'sarah@atlasgroup.co', 'phone' => '', 'notes' => '', 'stage' => 'echange_en_cours', 'updated_at' => '2026-03-09'],
        ['id' => 'demo-5', 'name' => 'Noah Dubois', 'company' => 'Crescendo Studio', 'email' => 'noah@crescendo.io', 'phone' => '', 'notes' => '', 'stage' => 'creation_devis', 'updated_at' => '2026-03-08'],
        ['id' => 'demo-6', 'name' => 'Léa Petit', 'company' => 'Volt Services', 'email' => 'lea@volt.fr', 'phone' => '', 'notes' => '', 'stage' => 'devis_a_relancer', 'updated_at' => '2026-03-07'],
        ['id' => 'demo-7', 'name' => 'James Wilson', 'company' => 'Northwind', 'email' => 'james@northwind.com', 'phone' => '', 'notes' => '', 'stage' => 'negociation', 'updated_at' => '2026-03-06'],
        ['id' => 'demo-8', 'name' => 'Inès Moreau', 'company' => 'Studio Kline', 'email' => 'ines@studiokline.fr', 'phone' => '', 'notes' => '', 'stage' => 'facturation', 'updated_at' => '2026-03-05'],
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
 * Nombre de contacts par colonne (sans charger toutes les fiches).
 *
 * @return array<string, int>
 */
function harmony_crm_get_stage_contact_counts(string $search = ''): array
{
    $search = harmony_crm_sanitize_board_search_query($search);
    $stages = harmony_crm_get_contact_pipeline_stages();
    $counts = [];
    foreach (array_keys($stages) as $stage) {
        $counts[$stage] = 0;
    }

    if (harmony_crm_board_uses_demo_contacts()) {
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            $contact_id = (string) ($contact['id'] ?? '');
            if ($contact_id === '' || !harmony_crm_contact_visible_for_data_scope($contact_id)) {
                continue;
            }
            if ($search !== '' && !harmony_crm_contact_matches_board_search($contact, $search)) {
                continue;
            }
            $stage = (string) ($contact['stage'] ?? harmony_crm_get_first_pipeline_stage_slug());
            if (!isset($counts[$stage])) {
                $stage = harmony_crm_get_first_pipeline_stage_slug();
            }
            if (isset($counts[$stage])) {
                $counts[$stage]++;
            }
        }

        return $counts;
    }

    $post_ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if (!harmony_crm_contact_visible_for_data_scope((string) $post_id)) {
            continue;
        }
        if ($search !== '') {
            $post = get_post($post_id);
            if (!$post instanceof WP_Post) {
                continue;
            }
            $mapped = harmony_crm_map_post_to_contact($post);
            if (!harmony_crm_contact_matches_board_search($mapped, $search)) {
                continue;
            }
        }
        $stage = (string) get_post_meta($post_id, '_harmony_stage', true);
        if (!isset($counts[$stage])) {
            $stage = harmony_crm_get_first_pipeline_stage_slug();
        }
        if (isset($counts[$stage])) {
            $counts[$stage]++;
        }
    }

    return $counts;
}

/**
 * Tous les contacts d’une colonne (visibilité incluse), sans pagination.
 *
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_collect_contacts_for_stage(string $stage): array
{
    $stage = sanitize_key($stage);
    $stages = harmony_crm_get_contact_pipeline_stages();
    if ($stage === '' || !isset($stages[$stage])) {
        return [];
    }

    if (harmony_crm_board_uses_demo_contacts()) {
        $filtered = [];
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if (($contact['stage'] ?? '') !== $stage) {
                continue;
            }
            $contact_id = (string) ($contact['id'] ?? '');
            if ($contact_id === '' || !harmony_crm_contact_visible_for_data_scope($contact_id)) {
                continue;
            }
            $filtered[] = $contact;
        }

        return $filtered;
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'meta_query'             => [
            [
                'key'   => '_harmony_stage',
                'value' => $stage,
            ],
        ],
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    $contacts = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (!harmony_crm_contact_visible_for_data_scope((string) $post->ID)) {
            continue;
        }
        $contacts[] = harmony_crm_map_post_to_contact($post, $stage);
    }

    return $contacts;
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_query_contacts_for_stage(
    string $stage,
    int $offset = 0,
    int $limit = HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE,
    string $search = ''
): array
{
    $stage = sanitize_key($stage);
    $stages = harmony_crm_get_contact_pipeline_stages();
    if ($stage === '' || !isset($stages[$stage])) {
        return [];
    }

    $offset = max(0, $offset);
    $limit = max(1, min(80, $limit));
    $search = harmony_crm_sanitize_board_search_query($search);

    if ($search !== '') {
        $filtered = array_values(array_filter(
            harmony_crm_collect_contacts_for_stage($stage),
            static fn (array $contact): bool => harmony_crm_contact_matches_board_search($contact, $search)
        ));

        return array_slice($filtered, $offset, $limit);
    }

    $scope_filtered = harmony_crm_get_current_user_data_scope() !== 'all';

    if (harmony_crm_board_uses_demo_contacts()) {
        $filtered = [];
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if (($contact['stage'] ?? '') !== $stage) {
                continue;
            }
            $contact_id = (string) ($contact['id'] ?? '');
            if ($scope_filtered && ($contact_id === '' || !harmony_crm_contact_visible_for_data_scope($contact_id))) {
                continue;
            }
            $filtered[] = $contact;
        }

        return array_slice($filtered, $offset, $limit);
    }

    if ($scope_filtered) {
        $posts = get_posts([
            'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status'            => 'publish',
            'posts_per_page'         => -1,
            'orderby'                => 'modified',
            'order'                  => 'DESC',
            'meta_query'             => [
                [
                    'key'   => '_harmony_stage',
                    'value' => $stage,
                ],
            ],
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        ]);

        $scoped = [];
        foreach ($posts as $post) {
            if (!harmony_crm_contact_visible_for_data_scope((string) $post->ID)) {
                continue;
            }
            $scoped[] = harmony_crm_map_post_to_contact($post, $stage);
        }

        return array_slice($scoped, $offset, $limit);
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => $limit,
        'offset'                 => $offset,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'meta_query'             => [
            [
                'key'   => '_harmony_stage',
                'value' => $stage,
            ],
        ],
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    $contacts = [];
    foreach ($posts as $post) {
        $contacts[] = harmony_crm_map_post_to_contact($post, $stage);
    }

    return $contacts;
}

/**
 * @param array<string, mixed> $contact
 */
function harmony_crm_render_board_contact_card(array $contact): void
{
    $board_contact = harmony_crm_format_contact_for_board($contact);
    ?>
    <li
        class="contacts-board__card"
        data-contact-id="<?php echo esc_attr($board_contact['id']); ?>"
        data-stage="<?php echo esc_attr($board_contact['stage']); ?>"
        tabindex="0"
        role="button"
        aria-label="<?php echo esc_attr(sprintf(__('Ouvrir la fiche de %s', 'default'), $board_contact['name'])); ?>"
    >
        <article class="contact-card">
            <div class="contact-card__top">
                <div class="contact-card__avatar" aria-hidden="true">
                    <?php echo esc_html($board_contact['initials']); ?>
                </div>
                <div class="contact-card__meta">
                    <div class="contact-card__name-row">
                        <h3 class="contact-card__name"><?php echo esc_html($board_contact['name']); ?></h3>
                        <span
                            class="contact-card__priority"
                            data-priority="<?php echo esc_attr($board_contact['priority']); ?>"
                            title="<?php echo esc_attr(sprintf(__('Priorité : %s', 'default'), $board_contact['priority_label'])); ?>"
                        ><?php echo esc_html($board_contact['priority_label']); ?></span>
                    </div>
                    <?php if ($board_contact['company'] !== '') : ?>
                        <p class="contact-card__company"><?php echo esc_html($board_contact['company']); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($board_contact['email'] !== '') : ?>
                <p class="contact-card__email"><?php echo esc_html($board_contact['email']); ?></p>
            <?php endif; ?>
            <p class="contact-card__date">
                <?php
                printf(
                    esc_html__('Mis à jour le %s', 'default'),
                    esc_html($board_contact['date_display'])
                );
                ?>
            </p>
        </article>
    </li>
    <?php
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

/**
 * Champs CRM étendus (fiche contact).
 *
 * @return array<string, string>
 */
function harmony_crm_contact_profile_defaults(): array
{
    return [
        'job_title'         => '',
        'mobile'            => '',
        'linkedin'          => '',
        'website'           => '',
        'address_line'      => '',
        'postal_code'       => '',
        'city'              => '',
        'country'           => '',
        'industry'          => '',
        'source'            => '',
        'priority'          => 'medium',
        'deal_value'        => '',
        'next_action'       => '',
        'next_action_date'  => '',
    ];
}

/**
 * @return array<string, string>
 */
function harmony_crm_get_contact_sources(): array
{
    return [
        'site_web'      => __('Site web', 'default'),
        'recommandation' => __('Recommandation', 'default'),
        'salon'         => __('Salon / événement', 'default'),
        'linkedin'      => __('LinkedIn', 'default'),
        'appel_entrant' => __('Appel entrant', 'default'),
        'email_entrant' => __('E-mail entrant', 'default'),
        'import_gmail'  => __('Import Gmail', 'default'),
        'autre'         => __('Autre', 'default'),
    ];
}

/**
 * @return array<string, string>
 */
function harmony_crm_get_contact_priorities(): array
{
    return [
        'low'    => __('Basse', 'default'),
        'medium' => __('Normale', 'default'),
        'high'   => __('Haute', 'default'),
    ];
}

/**
 * @return array<int, array{id: string, name: string}>
 */
function harmony_crm_get_assignable_users(): array
{
    $users = [
        [
            'id'   => '0',
            'name' => __('Non assigné', 'default'),
        ],
    ];

    $wp_users = get_users([
        'orderby' => 'display_name',
        'order'   => 'ASC',
        'fields'  => ['ID', 'display_name'],
    ]);

    $scope_ids = harmony_crm_get_data_scope_user_ids();

    foreach ($wp_users as $user) {
        $uid = (int) $user->ID;
        if (!harmony_crm_user_can_be_task_assignee($uid)) {
            continue;
        }
        if ($scope_ids !== null && !in_array($uid, $scope_ids, true)) {
            continue;
        }

        $users[] = [
            'id'   => (string) $uid,
            'name' => (string) $user->display_name,
        ];
    }

    return $users;
}

function harmony_crm_generate_task_id(): string
{
    if (function_exists('wp_generate_uuid4')) {
        return 'task_' . wp_generate_uuid4();
    }

    return 'task_' . uniqid('', true);
}

/**
 * @param array<string, mixed> $task
 * @return array{
 *     id: string,
 *     title: string,
 *     due_date: string,
 *     assignee_id: int,
 *     done: bool,
 *     comment: string
 * }
 */
function harmony_crm_repair_unicode_escape_text(string $text): string
{
    if ($text === '' || !preg_match('/u[0-9a-fA-F]{4}/', $text)) {
        return $text;
    }

    return (string) preg_replace_callback(
        '/(?<!\\\\)u([0-9a-fA-F]{4})/',
        static function (array $matches): string {
            $code = hexdec($matches[1]);
            if ($code <= 0) {
                return $matches[0];
            }

            if (function_exists('mb_chr')) {
                $chr = mb_chr($code, 'UTF-8');
                if (is_string($chr) && $chr !== '') {
                    return $chr;
                }
            }

            $entity = html_entity_decode(sprintf('&#x%s;', $matches[1]), ENT_QUOTES, 'UTF-8');

            return is_string($entity) ? $entity : $matches[0];
        },
        $text
    );
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_decode_contact_tasks_request(): array
{
    if (!isset($_POST['tasks'])) {
        return [];
    }

    $raw = $_POST['tasks'];
    if (is_array($raw)) {
        return harmony_crm_sanitize_contact_tasks_from_request($raw);
    }

    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $raw = wp_unslash($raw);
    $decoded = json_decode($raw, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

    if (!is_array($decoded)) {
        return [];
    }

    return harmony_crm_sanitize_contact_tasks_from_request($decoded);
}

function harmony_crm_normalize_contact_task(array $task): array
{
    $id = isset($task['id']) ? sanitize_text_field((string) $task['id']) : '';
    if ($id === '') {
        $id = harmony_crm_generate_task_id();
    }

    $assignee_id = isset($task['assignee_id']) ? (int) $task['assignee_id'] : 0;
    if ($assignee_id > 0) {
        $assignee = get_userdata($assignee_id);
        if (!$assignee instanceof WP_User || !harmony_crm_user_can_be_task_assignee($assignee)) {
            $assignee_id = 0;
        }
    }

    $due_date = isset($task['due_date']) ? sanitize_text_field((string) $task['due_date']) : '';
    $due_date = trim($due_date);
    if ($due_date !== '') {
        $dt = date_create_from_format('Y-m-d', $due_date);
        $due_date = $dt instanceof DateTimeInterface ? $dt->format('Y-m-d') : '';
    }

    $title = harmony_crm_repair_unicode_escape_text(
        sanitize_text_field(trim((string) ($task['title'] ?? '')))
    );
    $comment = harmony_crm_repair_unicode_escape_text(
        sanitize_textarea_field((string) ($task['comment'] ?? ''))
    );

    return [
        'id'           => $id,
        'title'        => $title,
        'due_date'     => $due_date,
        'assignee_id'  => $assignee_id,
        'done'         => !empty($task['done']),
        'comment'      => $comment,
    ];
}

/**
 * @param array<string, mixed> $task
 * @return array<string, mixed>
 */
function harmony_crm_format_task_for_api(array $task): array
{
    $normalized = harmony_crm_normalize_contact_task($task);
    $assignee_id = $normalized['assignee_id'];
    $assignee_name = '';

    if ($assignee_id > 0) {
        $user = get_userdata($assignee_id);
        $assignee_name = $user instanceof WP_User ? $user->display_name : '';
    }

    $due_date = $normalized['due_date'];

    $title = $normalized['title'];
    if (function_exists('harmony_crm_sanitize_mail_derived_label')) {
        $title = harmony_crm_sanitize_mail_derived_label($title);
    }

    return [
        'id'                => $normalized['id'],
        'title'             => $title,
        'due_date'          => $due_date,
        'due_date_display'  => harmony_crm_format_date_short($due_date),
        'assignee_id'       => $assignee_id,
        'assignee_name'     => $assignee_name,
        'done'              => $normalized['done'],
        'comment'           => $normalized['comment'],
    ];
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_get_contact_tasks_for_post(int $post_id): array
{
    $stored = get_post_meta($post_id, '_harmony_tasks', true);
    if (is_string($stored) && $stored !== '') {
        $decoded = json_decode($stored, true);
        $stored = is_array($decoded) ? $decoded : [];
    }

    if (!is_array($stored)) {
        $stored = [];
    }

    if ($stored === []) {
        $legacy_title = trim((string) get_post_meta($post_id, '_harmony_next_action', true));
        $legacy_date = trim((string) get_post_meta($post_id, '_harmony_next_action_date', true));
        if ($legacy_title !== '') {
            $stored[] = [
                'id'           => harmony_crm_generate_task_id(),
                'title'        => $legacy_title,
                'due_date'     => $legacy_date,
                'assignee_id'  => 0,
                'done'         => false,
                'comment'      => '',
            ];
        }
    }

    $tasks = [];
    foreach ($stored as $task) {
        if (!is_array($task)) {
            continue;
        }
        $tasks[] = harmony_crm_format_task_for_api($task);
    }

    return $tasks;
}

/**
 * Tâches brutes d’un contact (démo ou publication).
 *
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_get_contact_tasks_raw_for_scope_check(string $contact_id): array
{
    $contact_id = trim($contact_id);
    if ($contact_id === '') {
        return [];
    }

    if (harmony_crm_is_demo_contact_id($contact_id)) {
        return harmony_crm_get_demo_contact_tasks_raw($contact_id);
    }

    $post_id = (int) $contact_id;
    if ($post_id <= 0) {
        return [];
    }

    return harmony_crm_get_contact_tasks_for_post($post_id);
}

function harmony_crm_contact_has_task_assigned_to_users(string $contact_id, array $user_ids): bool
{
    if ($user_ids === []) {
        return false;
    }

    foreach (harmony_crm_get_contact_tasks_raw_for_scope_check($contact_id) as $task) {
        if (!is_array($task)) {
            continue;
        }
        $assignee_id = (int) ($task['assignee_id'] ?? 0);
        if ($assignee_id > 0 && in_array($assignee_id, $user_ids, true)) {
            return true;
        }
    }

    return false;
}

function harmony_crm_contact_visible_for_data_scope(string $contact_id): bool
{
    if (harmony_crm_get_current_user_data_scope() === 'all') {
        return true;
    }

    $allowed = harmony_crm_get_data_scope_user_ids();
    if ($allowed === null) {
        return true;
    }

    return harmony_crm_contact_has_task_assigned_to_users($contact_id, $allowed);
}

/**
 * @param array<int, array<string, mixed>> $tasks
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_sanitize_contact_tasks_from_request(array $tasks): array
{
    $out = [];

    foreach ($tasks as $task) {
        if (!is_array($task)) {
            continue;
        }

        $normalized = harmony_crm_normalize_contact_task($task);
        if ($normalized['title'] === '') {
            continue;
        }

        $out[] = harmony_crm_format_task_for_api($normalized);
    }

    return $out;
}

/**
 * @param array<int, array<string, mixed>> $tasks
 */
function harmony_crm_save_contact_tasks(int $post_id, array $tasks): void
{
    $to_store = [];
    foreach ($tasks as $task) {
        $normalized = harmony_crm_normalize_contact_task($task);
        if ($normalized['title'] === '') {
            continue;
        }
        $to_store[] = $normalized;
    }

    update_post_meta($post_id, '_harmony_tasks', wp_json_encode($to_store));
    harmony_crm_sync_legacy_next_action_meta($post_id, $to_store);
}

/**
 * @param array<int, array{id: string, title: string, due_date: string, assignee_id: int, done: bool, comment: string}> $tasks
 */
function harmony_crm_sync_legacy_next_action_meta(int $post_id, array $tasks): void
{
    $open = array_values(array_filter($tasks, static fn(array $task): bool => !$task['done']));

    usort($open, static function (array $a, array $b): int {
        $a_date = $a['due_date'] !== '' ? $a['due_date'] : '9999-12-31';
        $b_date = $b['due_date'] !== '' ? $b['due_date'] : '9999-12-31';
        if ($a_date === $b_date) {
            return strcmp($a['title'], $b['title']);
        }

        return strcmp($a_date, $b_date);
    });

    $next = $open[0] ?? null;
    if ($next === null) {
        update_post_meta($post_id, '_harmony_next_action', '');
        update_post_meta($post_id, '_harmony_next_action_date', '');
        return;
    }

    update_post_meta($post_id, '_harmony_next_action', $next['title']);
    update_post_meta($post_id, '_harmony_next_action_date', $next['due_date']);
}

/**
 * @param array<int, array<string, mixed>> $tasks
 * @return array{open_count: int, next_title: string, next_due_display: string, next_assignee: string}
 */
function harmony_crm_build_tasks_summary(array $tasks): array
{
    $open = array_values(array_filter($tasks, static fn(array $task): bool => empty($task['done'])));

    usort($open, static function (array $a, array $b): int {
        $a_date = !empty($a['due_date']) ? (string) $a['due_date'] : '9999-12-31';
        $b_date = !empty($b['due_date']) ? (string) $b['due_date'] : '9999-12-31';
        if ($a_date === $b_date) {
            return strcmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        }

        return strcmp($a_date, $b_date);
    });

    $next = $open[0] ?? null;

    return [
        'open_count'       => count($open),
        'next_title'       => $next ? (string) ($next['title'] ?? '') : '',
        'next_due_display' => $next ? (string) ($next['due_date_display'] ?? '') : '',
        'next_assignee'    => $next ? (string) ($next['assignee_name'] ?? '') : '',
    ];
}

/**
 * @param array<string, mixed> $formatted
 * @param array<int, array<string, mixed>> $raw_tasks
 * @return array<string, mixed>
 */
function harmony_crm_append_contact_tasks_to_detail(array $formatted, array $raw_tasks): array
{
    $tasks = [];
    foreach ($raw_tasks as $task) {
        if (!is_array($task)) {
            continue;
        }
        $tasks[] = harmony_crm_format_task_for_api($task);
    }

    $formatted['tasks'] = $tasks;
    $formatted['assignable_users'] = harmony_crm_get_assignable_users();
    $summary = harmony_crm_build_tasks_summary($tasks);
    $formatted['tasks_summary'] = $summary;
    $formatted['next_action'] = $summary['next_title'];
    $formatted['next_action_date_display'] = $summary['next_due_display'];

    return $formatted;
}

function harmony_crm_sanitize_contact_profile_field(string $key, string $value): string
{
    switch ($key) {
        case 'linkedin':
        case 'website':
            $url = esc_url_raw(trim($value));
            return $url !== false ? $url : '';
        case 'next_action_date':
            $value = trim(sanitize_text_field($value));
            if ($value === '') {
                return '';
            }
            $dt = date_create_from_format('Y-m-d', $value);
            return $dt instanceof DateTimeInterface ? $dt->format('Y-m-d') : '';
        case 'source':
            $allowed = array_keys(harmony_crm_get_contact_sources());
            return in_array($value, $allowed, true) ? $value : '';
        case 'priority':
            $allowed = array_keys(harmony_crm_get_contact_priorities());
            return in_array($value, $allowed, true) ? $value : 'medium';
        case 'deal_value':
            return sanitize_text_field(trim($value));
        case 'next_action':
            return sanitize_textarea_field($value);
        default:
            return sanitize_text_field(trim($value));
    }
}

/**
 * @param array<string, mixed> $contact
 * @return array<string, mixed>
 */
function harmony_crm_apply_contact_profile_defaults(array $contact): array
{
    return array_merge(harmony_crm_contact_profile_defaults(), $contact);
}

/**
 * @return array<string, string>
 */
function harmony_crm_read_contact_profile_meta(int $post_id): array
{
    $profile = [];
    foreach (array_keys(harmony_crm_contact_profile_defaults()) as $key) {
        $profile[$key] = (string) get_post_meta($post_id, '_harmony_' . $key, true);
    }

    if ($profile['priority'] === '') {
        $profile['priority'] = 'medium';
    }

    return $profile;
}

/**
 * @param array<string, mixed> $contact
 */
function harmony_crm_save_contact_profile_meta(int $post_id, array $contact): void
{
    foreach (array_keys(harmony_crm_contact_profile_defaults()) as $key) {
        $raw = isset($contact[$key]) ? (string) $contact[$key] : '';
        update_post_meta($post_id, '_harmony_' . $key, harmony_crm_sanitize_contact_profile_field($key, $raw));
    }
}

/**
 * @param array<string, mixed> $contact
 * @return array<string, mixed>
 */
function harmony_crm_format_contact_detail(array $contact): array
{
    $contact = harmony_crm_apply_contact_profile_defaults($contact);
    $formatted = harmony_crm_format_contact_for_board($contact);

    foreach (array_keys(harmony_crm_contact_profile_defaults()) as $key) {
        $formatted[$key] = (string) ($contact[$key] ?? '');
    }

    $sources = harmony_crm_get_contact_sources();
    $priorities = harmony_crm_get_contact_priorities();
    $source = (string) $formatted['source'];
    $priority = (string) $formatted['priority'];

    if ($priority === '' || !isset($priorities[$priority])) {
        $priority = 'medium';
        $formatted['priority'] = $priority;
    }

    $formatted['source_options'] = $sources;
    $formatted['priority_options'] = $priorities;
    $formatted['source_label'] = $source !== '' ? ($sources[$source] ?? $source) : '—';
    $formatted['priority_label'] = $priorities[$priority] ?? $priorities['medium'];

    $nextDate = (string) $formatted['next_action_date'];
    $formatted['next_action_date_display'] = $nextDate !== ''
        ? harmony_crm_format_date_short($nextDate)
        : '';

    $addressParts = array_filter([
        (string) $formatted['address_line'],
        trim(((string) $formatted['postal_code']) . ' ' . ((string) $formatted['city'])),
        (string) $formatted['country'],
    ]);
    $formatted['address_display'] = implode(', ', $addressParts);

    $formatted = harmony_crm_append_custom_fields_to_contact_detail($formatted, $contact);

    if (function_exists('harmony_crm_finance_append_invoice_totals_to_entity')) {
        $formatted = harmony_crm_finance_append_invoice_totals_to_entity($formatted, 'contact');
    }

    return $formatted;
}

/**
 * @return array{
 *     id: int|string,
 *     name: string,
 *     company: string,
 *     email: string,
 *     phone: string,
 *     notes: string,
 *     stage: string,
 *     updated_at: string
 * }
 */
function harmony_crm_map_post_to_contact(WP_Post $post, ?string $stage = null): array
{
    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    if ($stage === null || !in_array($stage, $stages, true)) {
        $stage = (string) get_post_meta($post->ID, '_harmony_stage', true);
        if (!in_array($stage, $stages, true)) {
            $stage = harmony_crm_get_first_pipeline_stage_slug();
        }
    }

    return harmony_crm_apply_contact_profile_defaults(array_merge([
        'id'         => $post->ID,
        'name'       => get_the_title($post),
        'company'    => (string) get_post_meta($post->ID, '_harmony_company', true),
        'email'      => (string) get_post_meta($post->ID, '_harmony_email', true),
        'phone'      => (string) get_post_meta($post->ID, '_harmony_phone', true),
        'notes'      => (string) get_post_meta($post->ID, '_harmony_notes', true),
        'stage'      => $stage,
        'updated_at' => get_the_modified_date('Y-m-d', $post),
    ], harmony_crm_read_contact_profile_meta($post->ID)));
}

/**
 * @param array<string, mixed> $contact
 * @return array<string, mixed>
 */
function harmony_crm_format_contact_for_board(array $contact): array
{
    $contact = harmony_crm_apply_contact_profile_defaults($contact);
    $stages = harmony_crm_get_contact_pipeline_stages();
    $priorities = harmony_crm_get_contact_priorities();
    $stage = (string) ($contact['stage'] ?? harmony_crm_get_first_pipeline_stage_slug());
    $name = (string) ($contact['name'] ?? '');
    $priority = (string) ($contact['priority'] ?? 'medium');
    if (!isset($priorities[$priority])) {
        $priority = 'medium';
    }

    return [
        'id'              => (string) ($contact['id'] ?? ''),
        'stage'           => $stage,
        'name'            => $name,
        'company'         => (string) ($contact['company'] ?? ''),
        'email'           => (string) ($contact['email'] ?? ''),
        'phone'           => (string) ($contact['phone'] ?? ''),
        'notes'           => (string) ($contact['notes'] ?? ''),
        'updated_at'      => (string) ($contact['updated_at'] ?? ''),
        'date_display'    => harmony_crm_format_date_short((string) ($contact['updated_at'] ?? 'now')),
        'initials'        => harmony_crm_get_contact_initials($name),
        'stage_label'     => $stages[$stage] ?? $stage,
        'priority'        => $priority,
        'priority_label'  => $priorities[$priority],
    ];
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_contact_detail(string $contact_id): ?array
{
    $contact_id = trim($contact_id);
    if ($contact_id === '') {
        return null;
    }

    if (harmony_crm_is_demo_contact_id($contact_id)) {
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if ((string) $contact['id'] === $contact_id) {
                $formatted = harmony_crm_format_contact_detail($contact);
                $demo_tasks = harmony_crm_get_demo_contact_tasks_raw($contact_id);
                $formatted = harmony_crm_append_contact_tasks_to_detail($formatted, $demo_tasks);
                $formatted['is_demo'] = true;
                $formatted['stages'] = harmony_crm_get_contact_pipeline_stages();

                if (!harmony_crm_contact_visible_for_data_scope($contact_id)) {
                    return null;
                }

                return $formatted;
            }
        }

        return null;
    }

    $post_id = (int) $contact_id;
    if ($post_id <= 0) {
        return null;
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return null;
    }

    if (function_exists('harmony_crm_enrich_contact_identity_from_email')) {
        harmony_crm_enrich_contact_identity_from_email($post_id);
    }

    $formatted = harmony_crm_format_contact_detail(harmony_crm_map_post_to_contact($post));
    $formatted = harmony_crm_append_contact_tasks_to_detail(
        $formatted,
        harmony_crm_get_contact_tasks_for_post($post_id)
    );
    $formatted['is_demo'] = false;
    $formatted['stages'] = harmony_crm_get_contact_pipeline_stages();

    if (!harmony_crm_contact_visible_for_data_scope($contact_id)) {
        return null;
    }

    return $formatted;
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
    $phone = (string) get_post_meta($post->ID, '_harmony_phone', true);
    $notes = (string) get_post_meta($post->ID, '_harmony_notes', true);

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
    <p>
        <label for="harmony_phone"><strong><?php esc_html_e('Téléphone', 'default'); ?></strong></label><br>
        <input type="text" class="widefat" name="harmony_phone" id="harmony_phone" value="<?php echo esc_attr($phone); ?>">
    </p>
    <p>
        <label for="harmony_notes"><strong><?php esc_html_e('Notes', 'default'); ?></strong></label><br>
        <textarea class="widefat" name="harmony_notes" id="harmony_notes" rows="4"><?php echo esc_textarea($notes); ?></textarea>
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
    update_post_meta($post_id, '_harmony_phone', isset($_POST['harmony_phone']) ? sanitize_text_field(wp_unslash((string) $_POST['harmony_phone'])) : '');
    update_post_meta($post_id, '_harmony_notes', isset($_POST['harmony_notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['harmony_notes'])) : '');

    harmony_crm_bump_board_revision();
}
add_action('save_post_' . HARMONY_CRM_CONTACT_POST_TYPE, 'harmony_crm_save_contact_meta');

/**
 * Génère des contacts de test en base.
 *
 * @param int  $count   Nombre de contacts à créer.
 * @param bool $replace Supprime les contacts existants avant insertion.
 */
function harmony_crm_count_published_contacts(): int
{
    $query = new WP_Query([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => false,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);

    return (int) $query->found_posts;
}

/**
 * Crée des contacts jusqu’à atteindre l’objectif (sans supprimer l’existant).
 */
function harmony_crm_seed_contacts_until(int $target_count): int
{
    $target_count = max(0, $target_count);
    $current = harmony_crm_count_published_contacts();
    if ($current >= $target_count) {
        return 0;
    }

    return harmony_crm_seed_contacts($target_count - $current, false);
}

/**
 * @return array<string, true>
 */
function harmony_crm_seed_contacts_collect_emails(): array
{
    $emails = [];
    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'any',
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
    ]);
    foreach ($posts as $post_id) {
        $email = strtolower(trim((string) get_post_meta((int) $post_id, '_harmony_email', true)));
        if ($email !== '') {
            $emails[$email] = true;
        }
    }

    return $emails;
}

/**
 * @param array<string, mixed> $persona
 * @param array<string, true> $used_emails
 */
function harmony_crm_seed_contacts_unique_email(array $persona, array $used_emails): string
{
    $base = sanitize_title((string) ($persona['email_local'] ?? 'contact'));
    $domain = (string) ($persona['email_domain'] ?? 'exemple.fr');
    $email = strtolower($base . '@' . $domain);
    $suffix = 2;
    while (isset($used_emails[$email])) {
        $email = strtolower($base . '.' . $suffix . '@' . $domain);
        $suffix++;
    }

    return sanitize_email($email);
}

/**
 * Entreprises avec plusieurs contacts (même société, e-mails sur le même domaine).
 *
 * @return list<array{
 *     company: string,
 *     city: string,
 *     postal_code: string,
 *     industry: string,
 *     email_domain: string,
 *     people: list<array{name: string, job_title: string, email_local: string, deal_value?: string, notes?: string}>
 * }>
 */
function harmony_crm_seed_contacts_company_groups(): array
{
    return [
        [
            'company' => 'Meunier Software', 'city' => 'Lyon', 'postal_code' => '69003', 'industry' => 'SaaS', 'email_domain' => 'meunier-software.fr',
            'people' => [
                ['name' => 'Raphaël Meunier', 'job_title' => 'Fondateur & CEO', 'email_local' => 'raphael.meunier', 'deal_value' => '24 900 €'],
                ['name' => 'Laura Vidal', 'job_title' => 'Directrice commerciale', 'email_local' => 'laura.vidal', 'deal_value' => '24 900 €', 'notes' => 'Interlocutrice principale sur le contrat SaaS.'],
                ['name' => 'Kevin Tran', 'job_title' => 'Lead développeur', 'email_local' => 'k.tran', 'deal_value' => '24 900 €'],
            ],
        ],
        [
            'company' => 'Marchand Logistique', 'city' => 'Le Havre', 'postal_code' => '76600', 'industry' => 'Logistique', 'email_domain' => 'marchand-logistique.fr',
            'people' => [
                ['name' => 'Lucas Marchand', 'job_title' => 'Directeur général', 'email_local' => 'l.marchand', 'deal_value' => '28 000 €'],
                ['name' => 'Émilie Girard', 'job_title' => 'Responsable exploitation', 'email_local' => 'e.girard', 'deal_value' => '28 000 €'],
                ['name' => 'Samir Bouhafs', 'job_title' => 'Responsable achats transport', 'email_local' => 's.bouhafs', 'deal_value' => '28 000 €'],
            ],
        ],
        [
            'company' => 'Henry Diagnostics', 'city' => 'Nancy', 'postal_code' => '54000', 'industry' => 'Laboratoire', 'email_domain' => 'henry-diagnostics.fr',
            'people' => [
                ['name' => 'Jérôme Henry', 'job_title' => 'Directeur qualité', 'email_local' => 'jerome.henry', 'deal_value' => '23 700 €'],
                ['name' => 'Dr. Amélie Coste', 'job_title' => 'Biologiste médicale', 'email_local' => 'a.coste', 'deal_value' => '23 700 €'],
            ],
        ],
        [
            'company' => 'Lambert BTP', 'city' => 'Clermont-Ferrand', 'postal_code' => '63000', 'industry' => 'BTP', 'email_domain' => 'lambert-btp.fr',
            'people' => [
                ['name' => 'Benoît Lambert', 'job_title' => 'Conducteur de travaux', 'email_local' => 'benoit', 'deal_value' => '32 500 €'],
                ['name' => 'Nora El Amrani', 'job_title' => 'Cheffe de chantier', 'email_local' => 'n.elamrani', 'deal_value' => '32 500 €'],
                ['name' => 'Florian Petit', 'job_title' => 'Chargé d’affaires', 'email_local' => 'f.petit', 'deal_value' => '32 500 €'],
            ],
        ],
        [
            'company' => 'Roux Cybersécurité', 'city' => 'Paris', 'postal_code' => '75017', 'industry' => 'Cybersécurité', 'email_domain' => 'roux-cyber.fr',
            'people' => [
                ['name' => 'Damien Roux', 'job_title' => 'Consultant RSSI', 'email_local' => 'damien.roux', 'deal_value' => '27 800 €'],
                ['name' => 'Salomé Blanc', 'job_title' => 'Analyste SOC', 'email_local' => 's.blanc', 'deal_value' => '27 800 €'],
            ],
        ],
        [
            'company' => 'Atelier Mercier Architecture', 'city' => 'Lyon', 'postal_code' => '69002', 'industry' => 'Architecture', 'email_domain' => 'atelier-mercier.fr',
            'people' => [
                ['name' => 'Sophie Mercier', 'job_title' => 'Directrice de projet', 'email_local' => 's.mercier', 'deal_value' => '18 500 €', 'notes' => 'Extension de bureaux — relance après visite.'],
                ['name' => 'Thomas Mercier', 'job_title' => 'Architecte DPLG', 'email_local' => 'thomas.mercier', 'deal_value' => '18 500 €'],
            ],
        ],
        [
            'company' => 'Cabinet Faure Avocats', 'city' => 'Montpellier', 'postal_code' => '34000', 'industry' => 'Juridique', 'email_domain' => 'faure-avocats.fr',
            'people' => [
                ['name' => 'Isabelle Faure', 'job_title' => 'Associée', 'email_local' => 'i.faure', 'deal_value' => '19 900 €'],
                ['name' => 'Marc-Olivier Faure', 'job_title' => 'Avocat droit des affaires', 'email_local' => 'm.faure', 'deal_value' => '19 900 €'],
                ['name' => 'Juliette Sornin', 'job_title' => 'Collaboratrice', 'email_local' => 'j.sornin', 'deal_value' => '19 900 €'],
            ],
        ],
        [
            'company' => 'Ouali Digital', 'city' => 'Paris', 'postal_code' => '75010', 'industry' => 'Marketing digital', 'email_domain' => 'ouali-digital.fr',
            'people' => [
                ['name' => 'Karim Ouali', 'job_title' => 'CEO', 'email_local' => 'karim', 'deal_value' => '15 600 €'],
                ['name' => 'Léa Hamdi', 'job_title' => 'Traffic manager', 'email_local' => 'l.hamdi', 'deal_value' => '15 600 €'],
            ],
        ],
    ];
}

/**
 * @param list<array{name: string, job_title: string, email_local: string, deal_value?: string, notes?: string}> $people
 * @return list<array<string, string>>
 */
function harmony_crm_seed_contacts_flatten_company_group(array $group): array
{
    $company = (string) ($group['company'] ?? '');
    if ($company === '') {
        return [];
    }

    $rows = [];
    foreach ($group['people'] ?? [] as $person) {
        if (!is_array($person)) {
            continue;
        }
        $name = trim((string) ($person['name'] ?? ''));
        if ($name === '') {
            continue;
        }
        $rows[] = [
            'name'         => $name,
            'company'      => $company,
            'city'         => (string) ($group['city'] ?? ''),
            'postal_code'  => (string) ($group['postal_code'] ?? ''),
            'industry'     => (string) ($group['industry'] ?? ''),
            'deal_value'   => (string) ($person['deal_value'] ?? ''),
            'email_local'  => (string) ($person['email_local'] ?? sanitize_title($name)),
            'email_domain' => (string) ($group['email_domain'] ?? 'exemple.fr'),
            'job_title'    => (string) ($person['job_title'] ?? ''),
            'notes'        => (string) ($person['notes'] ?? 'Plusieurs contacts sur ce compte entreprise.'),
        ];
    }

    return $rows;
}

/**
 * @param array<string, list<int>> $contacts_by_company
 */
function harmony_crm_seed_contacts_attach_organizations(array $contacts_by_company): void
{
    if (!function_exists('harmony_crm_find_organization_id_by_domain')) {
        require_once get_template_directory() . '/inc/crm-organization-sync.php';
    }

    foreach ($contacts_by_company as $company_name => $contact_ids) {
        $contact_ids = array_values(array_filter(array_map('intval', $contact_ids)));
        if (count($contact_ids) < 2) {
            continue;
        }

        $domain = '';
        foreach ($contact_ids as $contact_id) {
            $email = strtolower(trim((string) get_post_meta($contact_id, '_harmony_email', true)));
            if ($email !== '' && str_contains($email, '@')) {
                $domain = substr($email, (int) strrpos($email, '@') + 1);
                break;
            }
        }
        if ($domain === '') {
            continue;
        }

        $org_id = harmony_crm_find_organization_id_by_domain($domain);
        if ($org_id <= 0 && function_exists('harmony_crm_create_organization_from_domain')) {
            $org_id = harmony_crm_create_organization_from_domain($domain, ['name' => $company_name]);
        }
        if ($org_id <= 0) {
            continue;
        }

        foreach ($contact_ids as $contact_id) {
            update_post_meta($contact_id, '_harmony_organization_id', $org_id);
            update_post_meta($contact_id, '_harmony_company', sanitize_text_field($company_name));
        }
    }
}

/**
 * @return list<array<string, string>>
 */
function harmony_crm_seed_contacts_build_personas(int $count): array
{
    $count = max(0, $count);
    $from_groups = [];
    $group_company_names = [];
    foreach (harmony_crm_seed_contacts_company_groups() as $group) {
        $group_company_names[(string) ($group['company'] ?? '')] = true;
        $from_groups = array_merge($from_groups, harmony_crm_seed_contacts_flatten_company_group($group));
    }

    $catalog = [
        ['name' => 'Thomas Giraud', 'company' => 'Giraud & Fils Menuiserie', 'city' => 'Bordeaux', 'postal_code' => '33000', 'job_title' => 'Gérant', 'industry' => 'Artisanat', 'deal_value' => '6 200 €', 'email_local' => 'thomas', 'email_domain' => 'giraud-menuiserie.fr'],
        ['name' => 'Nadia Benali', 'company' => 'Harmonie RH Conseil', 'city' => 'Paris', 'postal_code' => '75011', 'job_title' => 'Consultante senior', 'industry' => 'Conseil RH', 'deal_value' => '9 800 €', 'email_local' => 'n.benali', 'email_domain' => 'harmonie-rh.com'],
        ['name' => 'Julien Rousseau', 'company' => 'Rousseau Électricité', 'city' => 'Nantes', 'postal_code' => '44000', 'job_title' => 'Responsable commercial', 'industry' => 'BTP', 'deal_value' => '14 000 €', 'email_local' => 'j.rousseau', 'email_domain' => 'rousseau-elec.fr'],
        ['name' => 'Camille Fontaine', 'company' => 'La Petite Brasserie du Port', 'city' => 'La Rochelle', 'postal_code' => '17000', 'job_title' => 'Fondatrice', 'industry' => 'Restauration', 'deal_value' => '4 500 €', 'email_local' => 'camille', 'email_domain' => 'brasserie-du-port.fr'],
        ['name' => 'Marc Delattre', 'company' => 'Delattre Audiovisuel', 'city' => 'Lille', 'postal_code' => '59000', 'job_title' => 'Directeur technique', 'industry' => 'Événementiel', 'deal_value' => '22 300 €', 'email_local' => 'marc.delattre', 'email_domain' => 'delattre-av.fr'],
        ['name' => 'Élise Perrin', 'company' => 'Perrin Immobilier', 'city' => 'Grenoble', 'postal_code' => '38000', 'job_title' => 'Négociatrice', 'industry' => 'Immobilier', 'deal_value' => '7 900 €', 'email_local' => 'e.perrin', 'email_domain' => 'perrin-immo.fr'],
        ['name' => 'Yann Leclerc', 'company' => 'Leclerc Paysages', 'city' => 'Rennes', 'postal_code' => '35000', 'job_title' => 'Chef d’entreprise', 'industry' => 'Paysage', 'deal_value' => '11 200 €', 'email_local' => 'yann', 'email_domain' => 'leclerc-paysages.fr'],
        ['name' => 'Amina Khelifi', 'company' => 'Khelifi Design Studio', 'city' => 'Marseille', 'postal_code' => '13008', 'job_title' => 'Directrice artistique', 'industry' => 'Design', 'deal_value' => '8 400 €', 'email_local' => 'amina', 'email_domain' => 'khelifi-design.fr'],
        ['name' => 'Pierre Lemoine', 'company' => 'Lemoine Comptabilité', 'city' => 'Toulouse', 'postal_code' => '31000', 'job_title' => 'Expert-comptable', 'industry' => 'Comptabilité', 'deal_value' => '5 600 €', 'email_local' => 'pierre.lemoine', 'email_domain' => 'lemoine-expert.fr'],
        ['name' => 'Claire Vasseur', 'company' => 'Vasseur Communication', 'city' => 'Strasbourg', 'postal_code' => '67000', 'job_title' => 'Directrice', 'industry' => 'Communication', 'deal_value' => '12 750 €', 'email_local' => 'claire', 'email_domain' => 'vasseur-com.fr'],
        ['name' => 'Hugo Barbier', 'company' => 'Barbier Automobiles', 'city' => 'Dijon', 'postal_code' => '21000', 'job_title' => 'Responsable après-vente', 'industry' => 'Automobile', 'deal_value' => '16 400 €', 'email_local' => 'h.barbier', 'email_domain' => 'barbier-auto.fr'],
        ['name' => 'Rémi Cauchy', 'company' => 'Cauchy Informatique', 'city' => 'Tours', 'postal_code' => '37000', 'job_title' => 'Dirigeant', 'industry' => 'Informatique', 'deal_value' => '13 600 €', 'email_local' => 'remi', 'email_domain' => 'cauchy-it.fr'],
        ['name' => 'Fatou Diallo', 'company' => 'Diallo Traduction', 'city' => 'Paris', 'postal_code' => '75015', 'job_title' => 'Fondatrice', 'industry' => 'Services', 'deal_value' => '3 800 €', 'email_local' => 'contact', 'email_domain' => 'diallo-traduction.fr'],
        ['name' => 'Valérie Roche', 'company' => 'Roche Esthétique', 'city' => 'Nice', 'postal_code' => '06000', 'job_title' => 'Gérante', 'industry' => 'Bien-être', 'deal_value' => '6 900 €', 'email_local' => 'valerie', 'email_domain' => 'roche-esthetique.fr'],
        ['name' => 'Antoine Dupuis', 'company' => 'Dupuis Chauffage', 'city' => 'Reims', 'postal_code' => '51100', 'job_title' => 'Commercial', 'industry' => 'Énergie', 'deal_value' => '10 500 €', 'email_local' => 'a.dupuis', 'email_domain' => 'dupuis-chauffage.fr'],
        ['name' => 'Mélanie Caron', 'company' => 'Caron Optique', 'city' => 'Angers', 'postal_code' => '49000', 'job_title' => 'Directrice de magasin', 'industry' => 'Santé', 'deal_value' => '5 100 €', 'email_local' => 'melanie', 'email_domain' => 'caron-optique.fr'],
        ['name' => 'Sandrine Millet', 'company' => 'Millet Fleurs', 'city' => 'Aix-en-Provence', 'postal_code' => '13100', 'job_title' => 'Responsable boutique', 'industry' => 'Commerce', 'deal_value' => '2 900 €', 'email_local' => 'sandrine', 'email_domain' => 'millet-fleurs.fr'],
        ['name' => 'Hélène Joly', 'company' => 'Joly Formation', 'city' => 'Orléans', 'postal_code' => '45000', 'job_title' => 'Responsable pédagogique', 'industry' => 'Formation', 'deal_value' => '8 900 €', 'email_local' => 'helene.joly', 'email_domain' => 'joly-formation.fr'],
        ['name' => 'Maxime Garnier', 'company' => 'Garnier Piscines', 'city' => 'Perpignan', 'postal_code' => '66000', 'job_title' => 'Gérant', 'industry' => 'Piscines', 'deal_value' => '21 000 €', 'email_local' => 'maxime', 'email_domain' => 'garnier-piscines.fr'],
        ['name' => 'Céline Aubert', 'company' => 'Aubert Photographie', 'city' => 'Annecy', 'postal_code' => '74000', 'job_title' => 'Photographe', 'industry' => 'Média', 'deal_value' => '4 200 €', 'email_local' => 'celine', 'email_domain' => 'aubert-photo.fr'],
        ['name' => 'Stéphane Blanchard', 'company' => 'Blanchard Sécurité', 'city' => 'Metz', 'postal_code' => '57000', 'job_title' => 'Directeur', 'industry' => 'Sécurité', 'deal_value' => '17 800 €', 'email_local' => 'stephane', 'email_domain' => 'blanchard-securite.fr'],
        ['name' => 'Laure Duval', 'company' => 'Duval Nutrition', 'city' => 'Brest', 'postal_code' => '29200', 'job_title' => 'Diététicienne', 'industry' => 'Santé', 'deal_value' => '3 400 €', 'email_local' => 'laure', 'email_domain' => 'duval-nutrition.fr'],
        ['name' => 'Nicolas Poirier', 'company' => 'Poirier Énergies', 'city' => 'Nîmes', 'postal_code' => '30000', 'job_title' => 'Ingénieur', 'industry' => 'Énergies renouvelables', 'deal_value' => '26 400 €', 'email_local' => 'n.poirier', 'email_domain' => 'poirier-energies.fr'],
        ['name' => 'Charlotte Renard', 'company' => 'Renard Patrimoine', 'city' => 'Paris', 'postal_code' => '75008', 'job_title' => 'Gestionnaire de patrimoine', 'industry' => 'Finance', 'deal_value' => '13 200 €', 'email_local' => 'c.renard', 'email_domain' => 'renard-patrimoine.fr'],
        ['name' => 'David Nguyen', 'company' => 'Nguyen Sushi', 'city' => 'Toulon', 'postal_code' => '83000', 'job_title' => 'Gérant', 'industry' => 'Restauration', 'deal_value' => '7 300 €', 'email_local' => 'david', 'email_domain' => 'nguyen-sushi.fr'],
        ['name' => 'Virginie Collin', 'company' => 'Collin Architecture d’intérieur', 'city' => 'Rouen', 'postal_code' => '76000', 'job_title' => 'Architecte d’intérieur', 'industry' => 'Décoration', 'deal_value' => '9 500 €', 'email_local' => 'virginie', 'email_domain' => 'collin-interieur.fr'],
        ['name' => 'Olivier Masson', 'company' => 'Masson Transport', 'city' => 'Besançon', 'postal_code' => '25000', 'job_title' => 'Directeur logistique', 'industry' => 'Transport', 'deal_value' => '19 400 €', 'email_local' => 'o.masson', 'email_domain' => 'masson-transport.fr'],
        ['name' => 'Jessica Robin', 'company' => 'Robin Coaching', 'city' => 'Poitiers', 'postal_code' => '86000', 'job_title' => 'Coach professionnelle', 'industry' => 'Coaching', 'deal_value' => '5 800 €', 'email_local' => 'jessica', 'email_domain' => 'robin-coaching.fr'],
        ['name' => 'Guillaume Roy', 'company' => 'Roy Marquage', 'city' => 'Saint-Étienne', 'postal_code' => '42000', 'job_title' => 'Responsable atelier', 'industry' => 'Signalétique', 'deal_value' => '8 100 €', 'email_local' => 'guillaume', 'email_domain' => 'roy-marquage.fr'],
        ['name' => 'Adèle Simon', 'company' => 'Simon Éditions', 'city' => 'Paris', 'postal_code' => '75005', 'job_title' => 'Directrice éditoriale', 'industry' => 'Édition', 'deal_value' => '11 700 €', 'email_local' => 'adele', 'email_domain' => 'simon-editions.fr'],
        ['name' => 'Fabien Lacroix', 'company' => 'Lacroix Plomberie', 'city' => 'Avignon', 'postal_code' => '84000', 'job_title' => 'Artisan', 'industry' => 'Artisanat', 'deal_value' => '6 600 €', 'email_local' => 'fabien', 'email_domain' => 'lacroix-plomberie.fr'],
        ['name' => 'Chloé Guérin', 'company' => 'Guérin Crêperie', 'city' => 'Vannes', 'postal_code' => '56000', 'job_title' => 'Gérante', 'industry' => 'Restauration', 'deal_value' => '4 800 €', 'email_local' => 'chloe', 'email_domain' => 'guerin-creperie.fr'],
        ['name' => 'Mathieu Bonnet', 'company' => 'Bonnet Assurances', 'city' => 'Caen', 'postal_code' => '14000', 'job_title' => 'Courtier', 'industry' => 'Assurance', 'deal_value' => '7 400 €', 'email_local' => 'mathieu', 'email_domain' => 'bonnet-assurances.fr'],
        ['name' => 'Sonia Boucher', 'company' => 'Boucher Textile', 'city' => 'Roubaix', 'postal_code' => '59100', 'job_title' => 'Acheteuse', 'industry' => 'Textile', 'deal_value' => '20 600 €', 'email_local' => 'sonia', 'email_domain' => 'boucher-textile.fr'],
        ['name' => 'Arnaud Pelletier', 'company' => 'Pelletier Cuisine Pro', 'city' => 'Limoges', 'postal_code' => '87000', 'job_title' => 'Responsable SAV', 'industry' => 'Équipement pro', 'deal_value' => '14 800 €', 'email_local' => 'arnaud', 'email_domain' => 'pelletier-cuisine.fr'],
        ['name' => 'Inès Morel', 'company' => 'Morel Enfance', 'city' => 'Amiens', 'postal_code' => '80000', 'job_title' => 'Directrice', 'industry' => 'Petite enfance', 'deal_value' => '9 200 €', 'email_local' => 'ines', 'email_domain' => 'morel-enfance.fr'],
        ['name' => 'Pauline Gauthier', 'company' => 'Gauthier Vins', 'city' => 'Béziers', 'postal_code' => '34500', 'job_title' => 'œnologue', 'industry' => 'Viticulture', 'deal_value' => '12 300 €', 'email_local' => 'pauline', 'email_domain' => 'gauthier-vins.fr'],
        ['name' => 'Loïc Fernandez', 'company' => 'Fernandez Nettoyage', 'city' => 'Pau', 'postal_code' => '64000', 'job_title' => 'Gérant', 'industry' => 'Propreté', 'deal_value' => '8 700 €', 'email_local' => 'loic', 'email_domain' => 'fernandez-nettoyage.fr'],
        ['name' => 'Manon Petit', 'company' => 'Petit Yoga Studio', 'city' => 'Bayonne', 'postal_code' => '64100', 'job_title' => 'Professeure', 'industry' => 'Sport', 'deal_value' => '3 100 €', 'email_local' => 'manon', 'email_domain' => 'petit-yoga.fr'],
        ['name' => 'Vincent Lefèvre', 'company' => 'Lefèvre Industrie', 'city' => 'Valence', 'postal_code' => '26000', 'job_title' => 'Directeur achats', 'industry' => 'Industrie', 'deal_value' => '35 000 €', 'email_local' => 'v.lefevre', 'email_domain' => 'lefevre-industrie.fr'],
        ['name' => 'Émilie Dufour', 'company' => 'Dufour Social', 'city' => 'Troyes', 'postal_code' => '10000', 'job_title' => 'Community manager', 'industry' => 'Social media', 'deal_value' => '5 500 €', 'email_local' => 'emilie', 'email_domain' => 'dufour-social.fr'],
        ['name' => 'Christophe Andre', 'company' => 'Andre Menuiserie Aluminium', 'city' => 'Colmar', 'postal_code' => '68000', 'job_title' => 'Chef d’atelier', 'industry' => 'Menuiserie', 'deal_value' => '17 100 €', 'email_local' => 'christophe', 'email_domain' => 'andre-alu.fr'],
        ['name' => 'Anaïs Bertrand', 'company' => 'Bertrand Orthodontie', 'city' => 'Chambéry', 'postal_code' => '73000', 'job_title' => 'Orthodontiste', 'industry' => 'Santé', 'deal_value' => '10 900 €', 'email_local' => 'anais', 'email_domain' => 'bertrand-ortho.fr'],
        ['name' => 'Théo Martinez', 'company' => 'Martinez Esport', 'city' => 'Lyon', 'postal_code' => '69007', 'job_title' => 'Fondateur', 'industry' => 'Esport', 'deal_value' => '14 500 €', 'email_local' => 'theo', 'email_domain' => 'martinez-esport.fr'],
        ['name' => 'Coralie Hubert', 'company' => 'Hubert Agencement', 'city' => 'Angoulême', 'postal_code' => '16000', 'job_title' => 'Chef de projet', 'industry' => 'Agencement', 'deal_value' => '19 600 €', 'email_local' => 'coralie', 'email_domain' => 'hubert-agencement.fr'],
        ['name' => 'Léa Serra', 'company' => 'Serra Bijoux', 'city' => 'Cannes', 'postal_code' => '06400', 'job_title' => 'Créatrice', 'industry' => 'Bijouterie', 'deal_value' => '6 300 €', 'email_local' => 'lea', 'email_domain' => 'serra-bijoux.fr'],
        ['name' => 'Philippe Noël', 'company' => 'Noël Charpente', 'city' => 'Quimper', 'postal_code' => '29000', 'job_title' => 'Charpentier', 'industry' => 'BTP', 'deal_value' => '16 900 €', 'email_local' => 'philippe', 'email_domain' => 'noel-charpente.fr'],
        ['name' => 'Maëlys Trentin', 'company' => 'Trentin Web', 'city' => 'Bourges', 'postal_code' => '18000', 'job_title' => 'Développeuse', 'industry' => 'Web', 'deal_value' => '7 800 €', 'email_local' => 'maelys', 'email_domain' => 'trentin-web.fr'],
        ['name' => 'Sébastien Morin', 'company' => 'Morin Élevage', 'city' => 'Vichy', 'postal_code' => '03200', 'job_title' => 'Éleveur', 'industry' => 'Agriculture', 'deal_value' => '12 100 €', 'email_local' => 'sebastien', 'email_domain' => 'morin-elevage.fr'],
        ['name' => 'Audrey Lacombe', 'company' => 'Lacombe Wedding', 'city' => 'Toulouse', 'postal_code' => '31200', 'job_title' => 'Organisatrice', 'industry' => 'Événementiel', 'deal_value' => '4 600 €', 'email_local' => 'audrey', 'email_domain' => 'lacombe-wedding.fr'],
    ];

    $solos = array_values(array_filter($catalog, static function (array $row) use ($group_company_names): bool {
        $company = (string) ($row['company'] ?? '');

        return $company === '' || !isset($group_company_names[$company]);
    }));
    shuffle($solos);

    $personas = $from_groups;
    foreach ($solos as $row) {
        if (count($personas) >= $count) {
            break;
        }
        $personas[] = $row;
    }
    $personas = array_slice($personas, 0, $count);
    $phones = ['01', '02', '03', '04', '05', '06', '07'];
    foreach ($personas as $index => &$row) {
        $prefix = $phones[$index % count($phones)];
        if ($prefix === '06' || $prefix === '07') {
            $row['mobile'] = sprintf('%s %02d %02d %02d %02d', $prefix, wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99));
            $row['phone'] = sprintf('01 %02d %02d %02d %02d', wp_rand(30, 89), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99));
        } else {
            $row['phone'] = sprintf('%s %02d %02d %02d %02d', $prefix, wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99));
            $row['mobile'] = sprintf('06 %02d %02d %02d %02d', wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99));
        }
        $row['notes'] ??= 'Contact créé pour la démonstration CRM.';
    }
    unset($row);

    while (count($personas) < $count) {
        $i = count($personas) + 1;
        $personas[] = [
            'name'        => 'Contact démo ' . $i,
            'company'     => 'Entreprise démo ' . $i,
            'city'        => 'Paris',
            'postal_code' => '75001',
            'job_title'   => 'Responsable',
            'industry'    => 'Services',
            'deal_value'  => (string) (wp_rand(3, 25) * 1000) . ' €',
            'email_local' => 'demo' . $i,
            'email_domain'=> 'exemple.fr',
            'phone'       => sprintf('01 %02d %02d %02d %02d', wp_rand(40, 78), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99)),
            'mobile'      => sprintf('06 %02d %02d %02d %02d', wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99), wp_rand(10, 99)),
            'notes'       => 'Contact créé pour la démonstration CRM.',
        ];
    }

    return $personas;
}

function harmony_crm_seed_contacts(int $count = HARMONY_CRM_SEED_CONTACT_COUNT, bool $replace = false): int
{
    if (function_exists('set_time_limit')) {
        set_time_limit(0);
    }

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
    $personas = harmony_crm_seed_contacts_build_personas($count);
    $used_emails = harmony_crm_seed_contacts_collect_emails();
    $sources = array_keys(harmony_crm_get_contact_sources());
    $priorities = array_keys(harmony_crm_get_contact_priorities());
    $priority_by_stage = [
        'nouvelle_demande' => 'high',
        'echange_en_cours' => 'medium',
        'creation_devis'   => 'high',
        'devis_a_relancer' => 'high',
        'negociation'      => 'high',
        'projet_gagne'     => 'medium',
        'facturation'      => 'medium',
        'projet_perdu'     => 'low',
    ];

    $created = 0;
    /** @var array<string, list<int>> $contacts_by_company */
    $contacts_by_company = [];
    wp_suspend_cache_addition(true);
    wp_defer_term_counting(true);

    foreach ($personas as $index => $persona) {
        $stage = $stages[$index % count($stages)];
        $name = (string) ($persona['name'] ?? '');
        if ($name === '') {
            continue;
        }

        $email = harmony_crm_seed_contacts_unique_email($persona, $used_emails);
        $used_emails[$email] = true;
        $priority = $priority_by_stage[$stage] ?? $priorities[$index % count($priorities)];
        $source = $sources[$index % count($sources)];

        $post_id = wp_insert_post([
            'post_type'   => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $name,
        ], true);

        if (is_wp_error($post_id) || (int) $post_id <= 0) {
            continue;
        }

        $post_id = (int) $post_id;
        update_post_meta($post_id, '_harmony_stage', $stage);
        update_post_meta($post_id, '_harmony_company', (string) ($persona['company'] ?? ''));
        update_post_meta($post_id, '_harmony_email', $email);
        update_post_meta($post_id, '_harmony_phone', (string) ($persona['phone'] ?? ''));
        update_post_meta($post_id, '_harmony_notes', (string) ($persona['notes'] ?? ''));

        harmony_crm_save_contact_profile_meta($post_id, harmony_crm_apply_contact_profile_defaults([
            'job_title'  => (string) ($persona['job_title'] ?? ''),
            'mobile'     => (string) ($persona['mobile'] ?? ''),
            'city'       => (string) ($persona['city'] ?? ''),
            'postal_code'=> (string) ($persona['postal_code'] ?? ''),
            'country'    => 'France',
            'industry'   => (string) ($persona['industry'] ?? ''),
            'source'     => $source,
            'priority'   => $priority,
            'deal_value' => (string) ($persona['deal_value'] ?? ''),
        ]));
        $company_name = trim((string) ($persona['company'] ?? ''));
        if ($company_name !== '') {
            $contacts_by_company[$company_name] ??= [];
            $contacts_by_company[$company_name][] = $post_id;
        }
        $created++;
    }

    harmony_crm_seed_contacts_attach_organizations($contacts_by_company);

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
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

    $contact_id_raw = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    $stage = isset($_POST['stage']) ? sanitize_text_field(wp_unslash((string) $_POST['stage'])) : '';
    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());

    if (!in_array($stage, $stages, true)) {
        wp_send_json_error(['message' => __('Étape invalide.', 'default')], 400);
    }

    harmony_crm_assert_can_edit_crm_contact($contact_id_raw);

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
    harmony_crm_assert_pipeline_ajax_request('contacts');

    $search = harmony_crm_board_search_from_request();
    $client_revision = isset($_POST['revision']) ? (int) $_POST['revision'] : -1;
    $current_revision = harmony_crm_get_board_revision();

    if ($search === '' && $client_revision === $current_revision) {
        harmony_crm_send_contacts_board_success(['unchanged' => true]);
        return;
    }

    $payload = harmony_crm_get_contacts_board_payload($search);
    $payload['unchanged'] = false;
    wp_send_json_success($payload);
}
add_action('wp_ajax_harmony_get_contacts_board', 'harmony_crm_ajax_get_contacts_board');

/**
 * Endpoint AJAX : page de contacts d’une colonne (lazy load).
 */
function harmony_crm_ajax_get_contacts_column_chunk(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $stage = isset($_POST['stage']) ? sanitize_key(wp_unslash((string) $_POST['stage'])) : '';
    $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE;
    $stages = harmony_crm_get_contact_pipeline_stages();

    if ($stage === '' || !isset($stages[$stage])) {
        wp_send_json_error(['message' => __('Colonne invalide.', 'default')], 400);
    }

    $limit = max(1, min(80, $limit));
    $search = harmony_crm_board_search_from_request();
    $rows = harmony_crm_query_contacts_for_stage($stage, $offset, $limit, $search);
    $contacts = [];
    foreach ($rows as $row) {
        $contact_id = (string) ($row['id'] ?? '');
        if ($contact_id !== '' && !harmony_crm_contact_visible_for_data_scope($contact_id)) {
            continue;
        }
        $contacts[] = harmony_crm_format_contact_for_board($row);
    }

    $stage_counts = harmony_crm_get_stage_contact_counts($search);
    $stage_total = (int) ($stage_counts[$stage] ?? 0);
    $next_offset = $offset + count($contacts);

    harmony_crm_send_contacts_board_success([
        'stage'       => $stage,
        'offset'      => $offset,
        'next_offset' => $next_offset,
        'stage_total' => $stage_total,
        'has_more'    => $next_offset < $stage_total,
        'contacts'    => $contacts,
    ]);
}
add_action('wp_ajax_harmony_get_contacts_column_chunk', 'harmony_crm_ajax_get_contacts_column_chunk');

/**
 * Brouillon de fiche pour création manuelle (modale contact).
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function harmony_crm_build_new_contact_draft(array $overrides = []): array
{
    $stage = harmony_crm_get_first_pipeline_stage_slug();
    $base = harmony_crm_apply_contact_profile_defaults(array_merge([
        'id'         => '',
        'name'       => '',
        'company'    => '',
        'email'      => '',
        'phone'      => '',
        'notes'      => '',
        'stage'      => $stage,
        'updated_at' => current_time('mysql'),
    ], $overrides));

    $formatted = harmony_crm_format_contact_detail($base);
    $formatted = harmony_crm_append_contact_tasks_to_detail($formatted, []);
    $formatted['is_demo'] = false;
    $formatted['stages'] = harmony_crm_get_contact_pipeline_stages();

    return $formatted;
}

/**
 * @return array{error?: array{message: string, status: int}, fields?: array{name: string, stage: string, company: string, email: string, phone: string, notes: string, profile: array<string, string>}}
 */
function harmony_crm_parse_contact_write_request(): array
{
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';
    $name = trim($name);
    if ($name === '') {
        return [
            'error' => [
                'message' => __('Le nom est obligatoire.', 'default'),
                'status'  => 400,
            ],
        ];
    }

    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $stage = isset($_POST['stage']) ? sanitize_text_field(wp_unslash((string) $_POST['stage'])) : harmony_crm_get_first_pipeline_stage_slug();
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_pipeline_stage_slug();
    }

    $profile = [];
    foreach (array_keys(harmony_crm_contact_profile_defaults()) as $key) {
        if ($key === 'next_action' || $key === 'next_action_date') {
            continue;
        }
        $profile[$key] = isset($_POST[$key]) ? (string) wp_unslash((string) $_POST[$key]) : '';
    }

    return [
        'fields' => [
            'name'    => $name,
            'stage'   => $stage,
            'company' => isset($_POST['company']) ? sanitize_text_field(wp_unslash((string) $_POST['company'])) : '',
            'email'   => isset($_POST['email']) ? sanitize_email(wp_unslash((string) $_POST['email'])) : '',
            'phone'   => isset($_POST['phone']) ? sanitize_text_field(wp_unslash((string) $_POST['phone'])) : '',
            'notes'   => isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '',
            'profile' => $profile,
        ],
    ];
}

/**
 * @param array{name: string, stage: string, company: string, email: string, phone: string, notes: string, profile: array<string, string>} $fields
 */
function harmony_crm_apply_contact_write_fields_to_post(int $contact_id, array $fields): void
{
    if ($contact_id <= 0) {
        return;
    }

    wp_update_post([
        'ID'                => $contact_id,
        'post_title'        => $fields['name'],
        'post_modified'     => current_time('mysql'),
        'post_modified_gmt' => current_time('mysql', true),
    ]);

    update_post_meta($contact_id, '_harmony_stage', $fields['stage']);
    update_post_meta($contact_id, '_harmony_company', $fields['company']);
    update_post_meta($contact_id, '_harmony_email', $fields['email']);
    update_post_meta($contact_id, '_harmony_phone', $fields['phone']);
    update_post_meta($contact_id, '_harmony_notes', $fields['notes']);
    harmony_crm_save_contact_profile_meta($contact_id, $fields['profile']);
}

function harmony_crm_assert_create_contact_ajax_request(int $organization_id): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    harmony_crm_assert_crm_write_ajax_request();

    if ($organization_id > 0) {
        if (!harmony_crm_current_user_can_view('organisations')) {
            wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
        }

        return;
    }

    if (!harmony_crm_current_user_can_view('contacts')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

/**
 * Endpoint AJAX : fiche contact (modale).
 */
function harmony_crm_ajax_get_contact(): void
{
    harmony_crm_assert_pipeline_ajax_request('contacts');

    $contact_id = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';

    if ($contact_id === 'new') {
        harmony_crm_assert_pipeline_write_ajax_request('contacts');
        harmony_crm_send_contacts_board_success(['contact' => harmony_crm_build_new_contact_draft()]);

        return;
    }

    $contact = harmony_crm_get_contact_detail($contact_id);

    if ($contact === null) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    harmony_crm_send_contacts_board_success(['contact' => $contact]);
}
add_action('wp_ajax_harmony_get_contact', 'harmony_crm_ajax_get_contact');

/**
 * Endpoint AJAX : création d’un contact (modale contact ou organisation).
 */
function harmony_crm_ajax_create_contact(): void
{
    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    harmony_crm_assert_create_contact_ajax_request($organization_id);

    if ($organization_id > 0) {
        if (get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
            wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
        }
        if (
            !harmony_crm_user_has_custom_crm_role()
            && !current_user_can('edit_post', $organization_id)
        ) {
            wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
        }
    }

    $parsed = harmony_crm_parse_contact_write_request();
    if (isset($parsed['error'])) {
        wp_send_json_error(['message' => $parsed['error']['message']], (int) $parsed['error']['status']);
    }

    /** @var array{name: string, stage: string, company: string, email: string, phone: string, notes: string, profile: array<string, string>} $fields */
    $fields = $parsed['fields'];

    $post_id = wp_insert_post([
        'post_type'   => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $fields['name'],
    ], true);

    if (is_wp_error($post_id)) {
        wp_send_json_error(['message' => __('Impossible de créer le contact.', 'default')], 500);
    }

    $post_id = (int) $post_id;
    harmony_crm_apply_contact_write_fields_to_post($post_id, $fields);

    if (isset($_POST['tasks'])) {
        harmony_crm_save_contact_tasks($post_id, harmony_crm_decode_contact_tasks_request());
    }

    harmony_crm_persist_contact_custom_fields_from_request((string) $post_id);

    if ($organization_id > 0 && function_exists('harmony_crm_link_contacts_to_organization')) {
        harmony_crm_link_contacts_to_organization(
            [$post_id],
            $organization_id,
            get_the_title($organization_id)
        );
    }

    harmony_crm_bump_board_revision();

    $contact = harmony_crm_get_contact_detail((string) $post_id);
    if ($contact === null) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    harmony_crm_send_contacts_board_success([
        'contact' => $contact,
        'message' => __('Contact créé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_create_contact', 'harmony_crm_ajax_create_contact');

/**
 * Endpoint AJAX : mise à jour fiche contact.
 */
function harmony_crm_ajax_update_contact(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

    $contact_id_raw = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';

    if (harmony_crm_is_demo_contact_id($contact_id_raw)) {
        harmony_crm_persist_contact_custom_fields_from_request($contact_id_raw);
        harmony_crm_bump_board_revision();
        $contact = harmony_crm_get_contact_detail($contact_id_raw);
        if ($contact === null) {
            wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
        }

        harmony_crm_send_contacts_board_success([
            'contact' => $contact,
            'message' => __('Champs personnalisés enregistrés (contact de démonstration).', 'default'),
        ]);

        return;
    }

    $contact_id = (int) $contact_id_raw;
    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    harmony_crm_assert_can_edit_crm_contact($contact_id_raw);

    $parsed = harmony_crm_parse_contact_write_request();
    if (isset($parsed['error'])) {
        wp_send_json_error(['message' => $parsed['error']['message']], (int) $parsed['error']['status']);
    }

    /** @var array{name: string, stage: string, company: string, email: string, phone: string, notes: string, profile: array<string, string>} $fields */
    $fields = $parsed['fields'];

    harmony_crm_apply_contact_write_fields_to_post($contact_id, $fields);

    if (isset($_POST['tasks'])) {
        harmony_crm_save_contact_tasks($contact_id, harmony_crm_decode_contact_tasks_request());
    }

    harmony_crm_persist_contact_custom_fields_from_request($contact_id_raw);

    harmony_crm_bump_board_revision();

    $contact = harmony_crm_get_contact_detail((string) $contact_id);
    if ($contact === null) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    harmony_crm_send_contacts_board_success(['contact' => $contact]);
}
add_action('wp_ajax_harmony_update_contact', 'harmony_crm_ajax_update_contact');

function harmony_crm_ajax_delete_contact(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

    $contact_id_raw = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    if ($contact_id_raw === '' || harmony_crm_is_demo_contact_id($contact_id_raw)) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    $contact_id = (int) $contact_id_raw;
    if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }

    harmony_crm_assert_can_edit_crm_contact($contact_id_raw, 'delete');

    wp_delete_post($contact_id, true);
    harmony_crm_bump_board_revision();

    wp_send_json_success([
        'deleted'    => true,
        'contact_id' => (string) $contact_id,
        'message'    => __('Contact supprimé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_delete_contact', 'harmony_crm_ajax_delete_contact');

/**
 * Endpoint AJAX : renommer une colonne du pipeline.
 */
function harmony_crm_ajax_rename_pipeline_stage(): void
{
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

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
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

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
    harmony_crm_assert_pipeline_write_ajax_request('contacts');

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