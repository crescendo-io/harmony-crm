<?php

declare(strict_types=1);

const HARMONY_CRM_PROJECT_POST_TYPE = 'harmony_project';
const HARMONY_CRM_PROJECT_PIPELINE_OPTION = 'harmony_crm_project_pipeline_stages';
const HARMONY_CRM_PROJECT_BOARD_REVISION_OPTION = 'harmony_crm_project_board_revision';
const HARMONY_CRM_PROJECT_ARCHIVE_STAGE = 'archive';
const HARMONY_CRM_PROJECT_STAGE_BEFORE_ARCHIVE_META = '_harmony_stage_before_archive';

function harmony_crm_get_project_archive_stage_slug(): string
{
    $stages = harmony_crm_get_project_pipeline_stages();
    if (isset($stages[HARMONY_CRM_PROJECT_ARCHIVE_STAGE])) {
        return HARMONY_CRM_PROJECT_ARCHIVE_STAGE;
    }

    foreach ($stages as $slug => $label) {
        if (mb_strtolower(trim((string) $label)) === mb_strtolower(__('Archivé', 'default'))) {
            return (string) $slug;
        }
    }

    return HARMONY_CRM_PROJECT_ARCHIVE_STAGE;
}

function harmony_crm_is_project_archive_stage(string $stage): bool
{
    $resolved = harmony_crm_get_project_archive_stage_slug();

    return harmony_crm_normalize_stage_slug($stage) === harmony_crm_normalize_stage_slug($resolved);
}

/**
 * Colonne système « Archivé » du pipeline projets (slug ou libellé).
 */
function harmony_crm_project_board_is_archive_column(string $slug, string $label): bool
{
    if ($slug === harmony_crm_get_project_archive_stage_slug()) {
        return true;
    }

    $normalized_label = mb_strtolower(trim($label));
    if ($normalized_label === '') {
        return false;
    }

    $archived_label = mb_strtolower(__('Archivé', 'default'));
    if ($normalized_label === $archived_label) {
        return true;
    }

    return str_contains($normalized_label, 'archiv');
}

function harmony_crm_get_project_stage_after_unarchive(): string
{
    foreach (array_keys(harmony_crm_get_project_pipeline_stages()) as $slug) {
        if (!harmony_crm_is_project_archive_stage((string) $slug)) {
            return (string) $slug;
        }
    }

    return harmony_crm_get_first_project_pipeline_stage_slug();
}

/**
 * @return array<string, int>
 */
function harmony_crm_get_stage_project_counts(string $search = ''): array
{
    $search = harmony_crm_sanitize_board_search_query($search);
    $stages = harmony_crm_get_project_pipeline_stages();
    $counts = [];
    foreach (array_keys($stages) as $stage) {
        $counts[$stage] = 0;
    }

    $post_ids = get_posts([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if (!harmony_crm_project_visible_for_data_scope((string) $post_id)) {
            continue;
        }
        if ($search !== '') {
            $post = get_post($post_id);
            if (!$post instanceof WP_Post) {
                continue;
            }
            $mapped = harmony_crm_map_post_to_project($post);
            if (!harmony_crm_project_matches_board_search($mapped, $search)) {
                continue;
            }
        }
        $stage = (string) get_post_meta($post_id, '_harmony_stage', true);
        if (!isset($counts[$stage])) {
            $stage = harmony_crm_get_first_project_pipeline_stage_slug();
        }
        if (isset($counts[$stage])) {
            $counts[$stage]++;
        }
    }

    return $counts;
}

function harmony_crm_count_active_projects(string $search = ''): int
{
    $counts = harmony_crm_get_stage_project_counts($search);
    $archive = harmony_crm_get_project_archive_stage_slug();

    return array_sum($counts) - (int) ($counts[$archive] ?? 0);
}

function harmony_crm_set_project_pipeline_stage(int $project_id, string $stage): void
{
    $stage = sanitize_key($stage);
    $stages = array_keys(harmony_crm_get_project_pipeline_stages());
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_project_pipeline_stage_slug();
    }

    $current = (string) get_post_meta($project_id, '_harmony_stage', true);
    if (harmony_crm_is_project_archive_stage($stage)) {
        if (!harmony_crm_is_project_archive_stage($current) && $current !== '') {
            update_post_meta($project_id, HARMONY_CRM_PROJECT_STAGE_BEFORE_ARCHIVE_META, $current);
        }
    } else {
        delete_post_meta($project_id, HARMONY_CRM_PROJECT_STAGE_BEFORE_ARCHIVE_META);
    }

    update_post_meta($project_id, '_harmony_stage', $stage);
    wp_update_post([
        'ID'                => $project_id,
        'post_modified'     => current_time('mysql'),
        'post_modified_gmt' => current_time('mysql', true),
    ]);
}

/**
 * @return array{archived: bool, success: bool, message?: string}
 */
function harmony_crm_set_project_archived(int $project_id, bool $archived): array
{
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return ['archived' => false, 'success' => false, 'message' => __('Projet introuvable.', 'default')];
    }

    if ($archived) {
        harmony_crm_set_project_pipeline_stage($project_id, harmony_crm_get_project_archive_stage_slug());
    } else {
        $restore = (string) get_post_meta($project_id, HARMONY_CRM_PROJECT_STAGE_BEFORE_ARCHIVE_META, true);
        if ($restore === '' || harmony_crm_is_project_archive_stage($restore)) {
            $restore = harmony_crm_get_project_stage_after_unarchive();
        }
        harmony_crm_set_project_pipeline_stage($project_id, $restore);
    }

    harmony_crm_bump_project_board_revision();

    return ['archived' => $archived, 'success' => true];
}

/**
 * @return array<string, string>
 */
function harmony_crm_get_default_project_pipeline_stages(): array
{
    return [
        'a_qualifier'   => __('À qualifier', 'default'),
        'en_cours'      => __('En cours', 'default'),
        'en_attente'    => __('En attente client', 'default'),
        'recette'       => __('Recette', 'default'),
        'livre'         => __('Livré', 'default'),
        'archive'       => __('Archivé', 'default'),
    ];
}

/**
 * @return array<string, string>
 */
function harmony_crm_get_project_pipeline_stages(): array
{
    $raw = get_option(HARMONY_CRM_PROJECT_PIPELINE_OPTION);
    if (!is_array($raw) || $raw === []) {
        return harmony_crm_get_default_project_pipeline_stages();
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

    return $stages !== [] ? $stages : harmony_crm_get_default_project_pipeline_stages();
}

/**
 * @param array<string, string> $slug_to_label
 */
function harmony_crm_set_project_pipeline_stages(array $slug_to_label): bool
{
    $stored = [];
    foreach ($slug_to_label as $slug => $label) {
        $slug = harmony_crm_normalize_stage_slug((string) $slug);
        $label = trim(sanitize_text_field((string) $label));
        if ($slug === '' || $label === '') {
            continue;
        }
        $stored[] = ['slug' => $slug, 'label' => $label];
    }

    if ($stored === []) {
        return false;
    }

    $ok = update_option(HARMONY_CRM_PROJECT_PIPELINE_OPTION, $stored, false);
    if ($ok) {
        harmony_crm_bump_project_board_revision();
    }

    return (bool) $ok;
}

function harmony_crm_get_project_board_revision(): int
{
    return max(0, (int) get_option(HARMONY_CRM_PROJECT_BOARD_REVISION_OPTION, 0));
}

function harmony_crm_bump_project_board_revision(): void
{
    update_option(
        HARMONY_CRM_PROJECT_BOARD_REVISION_OPTION,
        harmony_crm_get_project_board_revision() + 1,
        false
    );
}

function harmony_crm_get_first_project_pipeline_stage_slug(): string
{
    $stages = harmony_crm_get_project_pipeline_stages();
    $first = array_key_first($stages);

    return $first !== null ? (string) $first : 'en_cours';
}

function harmony_crm_assert_project_pipeline_ajax_request(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!is_user_logged_in() || !harmony_crm_current_user_can_view('projects')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_assert_project_pipeline_write_ajax_request(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();
    harmony_crm_assert_crm_write_ajax_request();
}

function harmony_crm_project_visible_for_data_scope(string $project_id): bool
{
    if (harmony_crm_get_current_user_data_scope() === 'all') {
        return true;
    }

    $allowed = harmony_crm_get_data_scope_user_ids();
    if ($allowed === null) {
        return true;
    }

    $post_id = (int) $project_id;
    if ($post_id <= 0) {
        return false;
    }

    $author_id = (int) get_post_field('post_author', $post_id);

    return $author_id > 0 && in_array($author_id, $allowed, true);
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_project_contact_label(int $contact_id): string
{
    if ($contact_id <= 0) {
        return '';
    }
    if (function_exists('harmony_crm_finance_contact_label')) {
        return harmony_crm_finance_contact_label($contact_id);
    }

    return get_the_title($contact_id);
}

function harmony_crm_project_organization_label(int $organization_id): string
{
    if ($organization_id <= 0) {
        return '';
    }
    if (function_exists('harmony_crm_finance_organization_label')) {
        return harmony_crm_finance_organization_label($organization_id);
    }

    return get_the_title($organization_id);
}

function harmony_crm_project_client_display_name(int $contact_id, int $organization_id, string $fallback = ''): string
{
    if ($organization_id > 0) {
        return harmony_crm_project_organization_label($organization_id);
    }
    if ($contact_id > 0) {
        $company = trim((string) get_post_meta($contact_id, '_harmony_company', true));

        return $company !== '' ? $company : harmony_crm_project_contact_label($contact_id);
    }

    return trim($fallback);
}

function harmony_crm_project_validate_client_ids(int $contact_id, int $organization_id): bool
{
    if ($contact_id <= 0 && $organization_id <= 0) {
        return true;
    }
    if (function_exists('harmony_crm_finance_validate_contact_org')) {
        return harmony_crm_finance_validate_contact_org($contact_id, $organization_id);
    }
    if ($contact_id > 0 && get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
        return false;
    }
    if ($organization_id > 0 && get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        return false;
    }

    return true;
}

function harmony_crm_map_post_to_project(WP_Post $post, ?string $stage = null): array
{
    $stages = array_keys(harmony_crm_get_project_pipeline_stages());
    if ($stage === null || !in_array($stage, $stages, true)) {
        $stage = (string) get_post_meta($post->ID, '_harmony_stage', true);
        if (!in_array($stage, $stages, true)) {
            $stage = harmony_crm_get_first_project_pipeline_stage_slug();
        }
    }

    $priority = (string) get_post_meta($post->ID, '_harmony_priority', true);
    if ($priority === '') {
        $priority = 'medium';
    }

    $contact_id = (int) get_post_meta($post->ID, '_harmony_contact_id', true);
    $organization_id = (int) get_post_meta($post->ID, '_harmony_organization_id', true);
    $company_meta = (string) get_post_meta($post->ID, '_harmony_company', true);

    return [
        'id'              => $post->ID,
        'name'            => get_the_title($post),
        'company'         => harmony_crm_project_client_display_name($contact_id, $organization_id, $company_meta),
        'contact_id'      => $contact_id,
        'organization_id' => $organization_id,
        'notes'           => (string) get_post_meta($post->ID, '_harmony_notes', true),
        'priority'        => $priority,
        'deal_value'      => (string) get_post_meta($post->ID, '_harmony_deal_value', true),
        'stage'           => $stage,
        'updated_at'      => get_the_modified_date('Y-m-d', $post),
    ];
}

/**
 * @param array<string, mixed> $project
 * @return array<string, mixed>
 */
function harmony_crm_format_project_for_board(array $project): array
{
    $stages = harmony_crm_get_project_pipeline_stages();
    $priorities = harmony_crm_get_contact_priorities();
    $stage = (string) ($project['stage'] ?? harmony_crm_get_first_project_pipeline_stage_slug());
    $name = (string) ($project['name'] ?? '');
    $priority = (string) ($project['priority'] ?? 'medium');
    if (!isset($priorities[$priority])) {
        $priority = 'medium';
    }

    $archive_slug = harmony_crm_get_project_archive_stage_slug();

    return [
        'id'             => (string) ($project['id'] ?? ''),
        'is_archived'    => $stage === $archive_slug,
        'stage'          => $stage,
        'name'           => $name,
        'company'        => (string) ($project['company'] ?? ''),
        'email'          => '',
        'phone'          => '',
        'notes'          => (string) ($project['notes'] ?? ''),
        'updated_at'     => (string) ($project['updated_at'] ?? ''),
        'date_display'   => harmony_crm_format_date_short((string) ($project['updated_at'] ?? 'now')),
        'initials'       => harmony_crm_get_contact_initials($name),
        'stage_label'    => $stages[$stage] ?? $stage,
        'priority'       => $priority,
        'priority_label' => $priorities[$priority],
    ];
}

/**
 * @param array<string, mixed> $project
 */
function harmony_crm_render_board_project_card(array $project): void
{
    harmony_crm_render_board_contact_card($project);
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_collect_projects_for_stage(string $stage): array
{
    $stage = sanitize_key($stage);
    $stages = harmony_crm_get_project_pipeline_stages();
    if ($stage === '' || !isset($stages[$stage])) {
        return [];
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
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

    $projects = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (!harmony_crm_project_visible_for_data_scope((string) $post->ID)) {
            continue;
        }
        $projects[] = harmony_crm_map_post_to_project($post, $stage);
    }

    return $projects;
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_query_projects_for_stage(
    string $stage,
    int $offset = 0,
    int $limit = HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE,
    string $search = ''
): array
{
    $stage = sanitize_key($stage);
    $stages = harmony_crm_get_project_pipeline_stages();
    if ($stage === '' || !isset($stages[$stage])) {
        return [];
    }

    $offset = max(0, $offset);
    $limit = max(1, min(80, $limit));
    $search = harmony_crm_sanitize_board_search_query($search);

    if ($search !== '') {
        $filtered = array_values(array_filter(
            harmony_crm_collect_projects_for_stage($stage),
            static fn (array $project): bool => harmony_crm_project_matches_board_search($project, $search)
        ));

        return array_slice($filtered, $offset, $limit);
    }

    $scope_filtered = harmony_crm_get_current_user_data_scope() !== 'all';

    if ($scope_filtered) {
        $posts = get_posts([
            'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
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
            if (!$post instanceof WP_Post) {
                continue;
            }
            if (!harmony_crm_project_visible_for_data_scope((string) $post->ID)) {
                continue;
            }
            $scoped[] = harmony_crm_map_post_to_project($post, $stage);
        }

        return array_slice($scoped, $offset, $limit);
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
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

    $projects = [];
    foreach ($posts as $post) {
        if ($post instanceof WP_Post) {
            $projects[] = harmony_crm_map_post_to_project($post, $stage);
        }
    }

    return $projects;
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_format_project_detail(array $project): array
{
    $formatted = harmony_crm_format_project_for_board($project);
    $priorities = harmony_crm_get_contact_priorities();
    $priority = (string) $formatted['priority'];
    if (!isset($priorities[$priority])) {
        $priority = 'medium';
        $formatted['priority'] = $priority;
    }
    $formatted['priority_options'] = $priorities;
    $formatted['priority_label'] = $priorities[$priority] ?? $priorities['medium'];
    $formatted['deal_value'] = (string) ($project['deal_value'] ?? '');
    $contact_id = (int) ($project['contact_id'] ?? 0);
    $organization_id = (int) ($project['organization_id'] ?? 0);
    $formatted['contact_id'] = $contact_id;
    $formatted['organization_id'] = $organization_id;
    $formatted['contact_label'] = harmony_crm_project_contact_label($contact_id);
    $formatted['organization_label'] = harmony_crm_project_organization_label($organization_id);
    if ($contact_id > 0) {
        $formatted['client_kind'] = 'contact';
        $formatted['client_label'] = $formatted['contact_label'];
    } elseif ($organization_id > 0) {
        $formatted['client_kind'] = 'organization';
        $formatted['client_label'] = $formatted['organization_label'];
    } else {
        $formatted['client_kind'] = '';
        $formatted['client_label'] = '';
    }
    $formatted['client_label'] = harmony_crm_project_client_display_name(
        $contact_id,
        $organization_id,
        (string) ($project['company'] ?? ''),
    );
    $formatted['company'] = $formatted['client_label'];
    $formatted['stages'] = harmony_crm_get_project_pipeline_stages();
    $formatted['is_demo'] = false;

    if (function_exists('harmony_crm_finance_append_invoice_totals_to_entity')) {
        $formatted = harmony_crm_finance_append_invoice_totals_to_entity($formatted, 'project');
    }

    if (function_exists('harmony_crm_append_custom_fields_to_project_detail')) {
        $formatted = harmony_crm_append_custom_fields_to_project_detail($formatted, $project);
    }

    return $formatted;
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_project_detail(string $project_id): ?array
{
    $project_id = trim($project_id);
    if ($project_id === '') {
        return null;
    }

    $post_id = (int) $project_id;
    if ($post_id <= 0) {
        return null;
    }

    $post = get_post($post_id);
    if (!$post instanceof WP_Post || $post->post_type !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return null;
    }

    if (!harmony_crm_project_visible_for_data_scope($project_id)) {
        return null;
    }

    return harmony_crm_format_project_detail(harmony_crm_map_post_to_project($post));
}

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function harmony_crm_build_new_project_draft(array $overrides = []): array
{
    $base = array_merge([
        'id'              => '',
        'name'            => '',
        'company'         => '',
        'contact_id'      => 0,
        'organization_id' => 0,
        'notes'           => '',
        'priority'        => 'medium',
        'deal_value'      => '',
        'stage'           => harmony_crm_get_first_project_pipeline_stage_slug(),
        'updated_at'      => current_time('mysql'),
    ], $overrides);

    return harmony_crm_format_project_detail($base);
}

/**
 * @return array{error?: array{message: string, status: int}, fields?: array{name: string, stage: string, company: string, contact_id: int, organization_id: int, notes: string, priority: string, deal_value: string}}
 */
function harmony_crm_parse_project_write_request(): array
{
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash((string) $_POST['name'])) : '';
    $name = trim($name);
    if ($name === '') {
        return [
            'error' => [
                'message' => __('Le nom du projet est obligatoire.', 'default'),
                'status'  => 400,
            ],
        ];
    }

    $stages = array_keys(harmony_crm_get_project_pipeline_stages());
    $stage = isset($_POST['stage']) ? sanitize_text_field(wp_unslash((string) $_POST['stage'])) : harmony_crm_get_first_project_pipeline_stage_slug();
    if (!in_array($stage, $stages, true)) {
        $stage = harmony_crm_get_first_project_pipeline_stage_slug();
    }

    $priorities = array_keys(harmony_crm_get_contact_priorities());
    $priority = isset($_POST['priority']) ? sanitize_key(wp_unslash((string) $_POST['priority'])) : 'medium';
    if (!in_array($priority, $priorities, true)) {
        $priority = 'medium';
    }

    $contact_id = isset($_POST['contact_id']) ? (int) $_POST['contact_id'] : 0;
    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    if ($contact_id > 0) {
        if (get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            return [
                'error' => [
                    'message' => __('Contact invalide.', 'default'),
                    'status'  => 400,
                ],
            ];
        }
        $linked_org = (int) get_post_meta($contact_id, '_harmony_organization_id', true);
        if ($organization_id <= 0 && $linked_org > 0) {
            $organization_id = $linked_org;
        }
    }
    if ($organization_id > 0 && get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        return [
            'error' => [
                'message' => __('Entreprise invalide.', 'default'),
                'status'  => 400,
            ],
        ];
    }
    if (!harmony_crm_project_validate_client_ids($contact_id, $organization_id)) {
        return [
            'error' => [
                'message' => __('Contact ou organisation invalide.', 'default'),
                'status'  => 400,
            ],
        ];
    }

    $company_fallback = isset($_POST['company']) ? sanitize_text_field(wp_unslash((string) $_POST['company'])) : '';

    return [
        'fields' => [
            'name'            => $name,
            'stage'           => $stage,
            'company'         => harmony_crm_project_client_display_name($contact_id, $organization_id, $company_fallback),
            'contact_id'      => max(0, $contact_id),
            'organization_id' => max(0, $organization_id),
            'notes'           => isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '',
            'priority'        => $priority,
            'deal_value'      => isset($_POST['deal_value']) ? sanitize_text_field(wp_unslash((string) $_POST['deal_value'])) : '',
        ],
    ];
}

/**
 * @param array{name: string, stage: string, company: string, contact_id: int, organization_id: int, notes: string, priority: string, deal_value: string} $fields
 */
function harmony_crm_apply_project_write_fields_to_post(int $project_id, array $fields): void
{
    if ($project_id <= 0) {
        return;
    }

    wp_update_post([
        'ID'                => $project_id,
        'post_title'        => $fields['name'],
        'post_modified'     => current_time('mysql'),
        'post_modified_gmt' => current_time('mysql', true),
    ]);

    harmony_crm_set_project_pipeline_stage($project_id, $fields['stage']);
    update_post_meta($project_id, '_harmony_contact_id', $fields['contact_id']);
    update_post_meta($project_id, '_harmony_organization_id', $fields['organization_id']);
    update_post_meta($project_id, '_harmony_company', $fields['company']);
    update_post_meta($project_id, '_harmony_notes', $fields['notes']);
    update_post_meta($project_id, '_harmony_priority', $fields['priority']);
    update_post_meta($project_id, '_harmony_deal_value', $fields['deal_value']);
}

function harmony_crm_assert_can_edit_crm_project(string $project_id_raw, string $cap = 'edit'): void
{
    if ($project_id_raw === '' || !harmony_crm_project_visible_for_data_scope($project_id_raw)) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    if (harmony_crm_user_has_custom_crm_role()) {
        return;
    }

    $project_id = (int) $project_id_raw;
    if ($project_id <= 0) {
        return;
    }

    $allowed = $cap === 'delete'
        ? current_user_can('delete_post', $project_id)
        : current_user_can('edit_post', $project_id);

    if (!$allowed) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_send_projects_board_success(array $data): void
{
    $data['revision'] = harmony_crm_get_project_board_revision();
    $data = array_merge($data, harmony_crm_get_access_mode_payload_for_client());
    wp_send_json_success($data);
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_get_projects_board_payload(string $search = ''): array
{
    $search = harmony_crm_sanitize_board_search_query($search);
    $stages = harmony_crm_get_project_pipeline_stages();
    $stage_counts = harmony_crm_get_stage_project_counts($search);
    $total_all = array_sum($stage_counts);
    $total_active = harmony_crm_count_active_projects($search);
    $lazy = $search === '' && $total_all >= HARMONY_CRM_BOARD_LAZY_SYNC_THRESHOLD;

    $payload = [
        'stages'         => $stages,
        'stage_counts'   => $stage_counts,
        'total'          => $total_active,
        'total_archived' => (int) ($stage_counts[harmony_crm_get_project_archive_stage_slug()] ?? 0),
        'archive_stage'  => harmony_crm_get_project_archive_stage_slug(),
        'lazy_sync'    => $lazy,
        'search'       => $search,
        'revision'     => harmony_crm_get_project_board_revision(),
        'projects'     => [],
    ];

    if (!$lazy) {
        foreach (array_keys($stages) as $stage_slug) {
            foreach (harmony_crm_query_projects_for_stage($stage_slug, 0, 5000, $search) as $project) {
                $project_id = (string) ($project['id'] ?? '');
                if ($project_id !== '' && !harmony_crm_project_visible_for_data_scope($project_id)) {
                    continue;
                }
                $payload['projects'][] = harmony_crm_format_project_for_board($project);
            }
        }
    }

    return $payload;
}

function harmony_crm_count_projects_in_stage(string $stage): int
{
    $query = new WP_Query([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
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

function harmony_crm_register_project_post_type(): void
{
    register_post_type(HARMONY_CRM_PROJECT_POST_TYPE, [
        'labels' => [
            'name'          => __('Projets CRM', 'default'),
            'singular_name' => __('Projet', 'default'),
            'add_new_item'  => __('Ajouter un projet', 'default'),
            'edit_item'     => __('Modifier le projet', 'default'),
        ],
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => 'edit.php?post_type=' . HARMONY_CRM_CONTACT_POST_TYPE,
        'menu_icon'    => 'dashicons-portfolio',
        'supports'     => ['title'],
        'capability_type' => 'post',
    ]);
}
add_action('init', 'harmony_crm_register_project_post_type');

function harmony_crm_ajax_update_project_stage(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $project_id_raw = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : '';
    $stage = isset($_POST['stage']) ? sanitize_text_field(wp_unslash((string) $_POST['stage'])) : '';
    $stages = array_keys(harmony_crm_get_project_pipeline_stages());

    if (!in_array($stage, $stages, true)) {
        wp_send_json_error(['message' => __('Étape invalide.', 'default')], 400);
    }

    harmony_crm_assert_can_edit_crm_project($project_id_raw);

    $project_id = (int) $project_id_raw;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_set_project_pipeline_stage($project_id, $stage);
    harmony_crm_bump_project_board_revision();

    harmony_crm_send_projects_board_success([
        'project_id' => $project_id,
        'stage'      => $stage,
    ]);
}
add_action('wp_ajax_harmony_update_project_stage', 'harmony_crm_ajax_update_project_stage');

function harmony_crm_ajax_archive_project(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $project_id_raw = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : '';
    $archive = isset($_POST['archive']) && (string) wp_unslash((string) $_POST['archive']) === '1';

    harmony_crm_assert_can_edit_crm_project($project_id_raw);

    $project_id = (int) $project_id_raw;
    $result = harmony_crm_set_project_archived($project_id, $archive);
    if (!$result['success']) {
        wp_send_json_error(['message' => (string) ($result['message'] ?? __('Action impossible.', 'default'))], 404);
    }

    $project = harmony_crm_get_project_detail((string) $project_id);
    if ($project === null) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    $stage_counts = harmony_crm_get_stage_project_counts();

    harmony_crm_send_projects_board_success([
        'project'        => $project,
        'total'          => harmony_crm_count_active_projects(),
        'total_archived' => (int) ($stage_counts[harmony_crm_get_project_archive_stage_slug()] ?? 0),
        'message'        => $archive
            ? __('Projet archivé.', 'default')
            : __('Projet restauré.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_archive_project', 'harmony_crm_ajax_archive_project');

function harmony_crm_ajax_get_projects_board(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();

    $search = harmony_crm_board_search_from_request();
    $client_revision = isset($_POST['revision']) ? (int) $_POST['revision'] : -1;
    if ($search === '' && $client_revision === harmony_crm_get_project_board_revision()) {
        harmony_crm_send_projects_board_success(['unchanged' => true]);

        return;
    }

    $payload = harmony_crm_get_projects_board_payload($search);
    $payload['unchanged'] = false;
    wp_send_json_success($payload);
}
add_action('wp_ajax_harmony_get_projects_board', 'harmony_crm_ajax_get_projects_board');

function harmony_crm_ajax_get_projects_column_chunk(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();

    $stage = isset($_POST['stage']) ? sanitize_key(wp_unslash((string) $_POST['stage'])) : '';
    $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : HARMONY_CRM_BOARD_COLUMN_PAGE_SIZE;
    $stages = harmony_crm_get_project_pipeline_stages();

    if ($stage === '' || !isset($stages[$stage])) {
        wp_send_json_error(['message' => __('Colonne invalide.', 'default')], 400);
    }

    $limit = max(1, min(80, $limit));
    $search = harmony_crm_board_search_from_request();
    $rows = harmony_crm_query_projects_for_stage($stage, $offset, $limit, $search);
    $projects = [];
    foreach ($rows as $row) {
        $project_id = (string) ($row['id'] ?? '');
        if ($project_id !== '' && !harmony_crm_project_visible_for_data_scope($project_id)) {
            continue;
        }
        $projects[] = harmony_crm_format_project_for_board($row);
    }

    $stage_counts = harmony_crm_get_stage_project_counts($search);
    $stage_total = (int) ($stage_counts[$stage] ?? 0);
    $next_offset = $offset + count($projects);

    harmony_crm_send_projects_board_success([
        'stage'       => $stage,
        'offset'      => $offset,
        'next_offset' => $next_offset,
        'stage_total' => $stage_total,
        'has_more'    => $next_offset < $stage_total,
        'projects'    => $projects,
    ]);
}
add_action('wp_ajax_harmony_get_projects_column_chunk', 'harmony_crm_ajax_get_projects_column_chunk');

function harmony_crm_ajax_get_project(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();

    $project_id = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : '';

    if ($project_id === 'new') {
        harmony_crm_assert_project_pipeline_write_ajax_request();
        harmony_crm_send_projects_board_success(['project' => harmony_crm_build_new_project_draft()]);

        return;
    }

    $project = harmony_crm_get_project_detail($project_id);
    if ($project === null) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_send_projects_board_success(['project' => $project]);
}
add_action('wp_ajax_harmony_get_project', 'harmony_crm_ajax_get_project');

function harmony_crm_ajax_create_project(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $parsed = harmony_crm_parse_project_write_request();
    if (isset($parsed['error'])) {
        wp_send_json_error(['message' => $parsed['error']['message']], (int) $parsed['error']['status']);
    }

  /** @var array{name: string, stage: string, company: string, notes: string, priority: string, deal_value: string} $fields */
    $fields = $parsed['fields'];

    $user_id = get_current_user_id();
    $post_id = wp_insert_post([
        'post_type'   => HARMONY_CRM_PROJECT_POST_TYPE,
        'post_status' => 'publish',
        'post_title'  => $fields['name'],
        'post_author' => $user_id > 0 ? $user_id : 0,
    ], true);

    if (is_wp_error($post_id)) {
        wp_send_json_error(['message' => __('Impossible de créer le projet.', 'default')], 500);
    }

    $post_id = (int) $post_id;
    harmony_crm_apply_project_write_fields_to_post($post_id, $fields);
    harmony_crm_persist_project_custom_fields_from_request((string) $post_id);
    harmony_crm_bump_project_board_revision();

    $project = harmony_crm_get_project_detail((string) $post_id);
    if ($project === null) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_send_projects_board_success([
        'project' => $project,
        'message' => __('Projet créé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_create_project', 'harmony_crm_ajax_create_project');

function harmony_crm_ajax_update_project(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $project_id_raw = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : '';
    $project_id = (int) $project_id_raw;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_assert_can_edit_crm_project($project_id_raw);

    $parsed = harmony_crm_parse_project_write_request();
    if (isset($parsed['error'])) {
        wp_send_json_error(['message' => $parsed['error']['message']], (int) $parsed['error']['status']);
    }

    /** @var array{name: string, stage: string, company: string, notes: string, priority: string, deal_value: string} $fields */
    $fields = $parsed['fields'];

    harmony_crm_apply_project_write_fields_to_post($project_id, $fields);
    harmony_crm_persist_project_custom_fields_from_request($project_id_raw);
    harmony_crm_bump_project_board_revision();

    $project = harmony_crm_get_project_detail((string) $project_id);
    if ($project === null) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_send_projects_board_success(['project' => $project]);
}
add_action('wp_ajax_harmony_update_project', 'harmony_crm_ajax_update_project');

function harmony_crm_ajax_delete_project(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $project_id_raw = isset($_POST['project_id']) ? sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : '';
    $project_id = (int) $project_id_raw;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    harmony_crm_assert_can_edit_crm_project($project_id_raw, 'delete');

    wp_delete_post($project_id, true);
    harmony_crm_bump_project_board_revision();

    wp_send_json_success([
        'deleted'    => true,
        'project_id' => (string) $project_id,
        'message'    => __('Projet supprimé.', 'default'),
    ]);
}
add_action('wp_ajax_harmony_delete_project', 'harmony_crm_ajax_delete_project');

function harmony_crm_ajax_rename_project_pipeline_stage(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $slug = isset($_POST['stage']) ? harmony_crm_normalize_stage_slug(wp_unslash((string) $_POST['stage'])) : '';
    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $label = trim($label);

    if ($slug === '' || $label === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $stages = harmony_crm_get_project_pipeline_stages();
    if (!isset($stages[$slug])) {
        wp_send_json_error(['message' => __('Colonne introuvable.', 'default')], 404);
    }

    $stages[$slug] = $label;
    if (!harmony_crm_set_project_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Enregistrement impossible.', 'default')], 500);
    }

    harmony_crm_send_projects_board_success([
        'stage' => $slug,
        'label' => $label,
    ]);
}
add_action('wp_ajax_harmony_rename_project_pipeline_stage', 'harmony_crm_ajax_rename_project_pipeline_stage');

function harmony_crm_ajax_add_project_pipeline_stage(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $label = trim($label);
    if ($label === '') {
        $label = __('Nouvelle colonne', 'default');
    }

    $stages = harmony_crm_get_project_pipeline_stages();
    $slug = harmony_crm_make_unique_stage_slug($label, $stages);
    $stages[$slug] = $label;

    if (!harmony_crm_set_project_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Enregistrement impossible.', 'default')], 500);
    }

    harmony_crm_send_projects_board_success([
        'stage' => $slug,
        'label' => $label,
    ]);
}
add_action('wp_ajax_harmony_add_project_pipeline_stage', 'harmony_crm_ajax_add_project_pipeline_stage');

function harmony_crm_ajax_delete_project_pipeline_stage(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();

    $slug = isset($_POST['stage']) ? harmony_crm_normalize_stage_slug(wp_unslash((string) $_POST['stage'])) : '';
    if ($slug === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $stages = harmony_crm_get_project_pipeline_stages();
    if (!isset($stages[$slug])) {
        wp_send_json_error(['message' => __('Colonne introuvable.', 'default')], 404);
    }

    if (count($stages) <= 1) {
        wp_send_json_error(['message' => __('Vous devez conserver au moins une colonne.', 'default')], 400);
    }

    if (harmony_crm_is_project_archive_stage($slug)) {
        wp_send_json_error(['message' => __('La colonne Archivé ne peut pas être supprimée.', 'default')], 400);
    }

    if (harmony_crm_count_projects_in_stage($slug) > 0) {
        wp_send_json_error(['message' => __('Seules les colonnes vides peuvent être supprimées.', 'default')], 400);
    }

    unset($stages[$slug]);
    if (!harmony_crm_set_project_pipeline_stages($stages)) {
        wp_send_json_error(['message' => __('Suppression impossible.', 'default')], 500);
    }

    harmony_crm_send_projects_board_success(['stage' => $slug]);
}
add_action('wp_ajax_harmony_delete_project_pipeline_stage', 'harmony_crm_ajax_delete_project_pipeline_stage');

function harmony_crm_project_picker_contact_row(array $row): array
{
    $contact_id = (int) ($row['id'] ?? 0);
    $name = (string) ($row['name'] ?? '');
    $company = (string) ($row['company'] ?? '');
    $organization_id = 0;
    $organization_label = '';

    if ($contact_id > 0 && get_post_type($contact_id) === HARMONY_CRM_CONTACT_POST_TYPE) {
        $organization_id = (int) get_post_meta($contact_id, '_harmony_organization_id', true);
        if ($organization_id > 0) {
            $organization_label = harmony_crm_project_organization_label($organization_id);
            if ($company === '') {
                $company = $organization_label;
            }
        }
    }

    $search_label = $company !== '' ? $name . ' — ' . $company : $name;

    return [
        'id'                  => (string) ($row['id'] ?? ''),
        'label'               => $name,
        'search_label'        => $search_label,
        'organization_id'     => $organization_id,
        'organization_label'  => $organization_label,
    ];
}

function harmony_crm_ajax_search_project_picker_clients(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();

    $query = isset($_POST['q']) ? (string) wp_unslash((string) $_POST['q']) : '';
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 10;
    $limit = max(1, min(20, $limit));
    $kind = isset($_POST['kind']) ? sanitize_key(wp_unslash((string) $_POST['kind'])) : 'contact';
    $filter_organization_id = isset($_POST['filter_organization_id']) ? (int) $_POST['filter_organization_id'] : 0;

    if ($kind === 'organization') {
        $rows = [];
        if (function_exists('harmony_crm_query_organizations')) {
            $result = harmony_crm_query_organizations(sanitize_text_field($query), 1, $limit, false);
            foreach (($result['items'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rows[] = [
                    'id'    => (int) ($row['id'] ?? 0),
                    'label' => (string) ($row['name'] ?? ''),
                ];
            }
        }
        wp_send_json_success(['organizations' => $rows]);

        return;
    }

    if ($kind === 'client') {
        $clients = [];
        $org_limit = (int) ceil($limit / 2);
        $contact_limit = max(1, $limit - $org_limit);

        if (function_exists('harmony_crm_query_organizations')) {
            $result = harmony_crm_query_organizations(sanitize_text_field($query), 1, $org_limit, false);
            foreach (($result['items'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $label = (string) ($row['name'] ?? '');
                if ($label === '') {
                    continue;
                }
                $clients[] = [
                    'kind'              => 'organization',
                    'contact_id'        => 0,
                    'organization_id'   => (int) ($row['id'] ?? 0),
                    'label'             => $label,
                    'search_label'      => sprintf('%s · %s', __('Entreprise', 'default'), $label),
                    'organization_label'=> $label,
                ];
            }
        }

        if (function_exists('harmony_crm_search_task_picker_contacts')) {
            foreach (harmony_crm_search_task_picker_contacts($query, $contact_limit * 3) as $row) {
                $mapped = harmony_crm_project_picker_contact_row($row);
                $contact_id = (int) ($mapped['id'] ?? 0);
                if ($contact_id <= 0) {
                    continue;
                }
                $clients[] = [
                    'kind'              => 'contact',
                    'contact_id'        => $contact_id,
                    'organization_id'   => (int) ($mapped['organization_id'] ?? 0),
                    'label'             => (string) ($mapped['label'] ?? ''),
                    'search_label'      => (string) ($mapped['search_label'] ?? ''),
                    'organization_label'=> (string) ($mapped['organization_label'] ?? ''),
                ];
                if (count(array_filter($clients, static fn(array $c): bool => ($c['kind'] ?? '') === 'contact')) >= $contact_limit) {
                    break;
                }
            }
        }

        usort(
            $clients,
            static fn(array $a, array $b): int => strcasecmp(
                (string) ($a['search_label'] ?? ''),
                (string) ($b['search_label'] ?? '')
            )
        );

        wp_send_json_success(['clients' => array_slice($clients, 0, $limit)]);

        return;
    }

    $contacts = [];
    if (function_exists('harmony_crm_search_task_picker_contacts')) {
        foreach (harmony_crm_search_task_picker_contacts($query, $limit * 3) as $row) {
            $mapped = harmony_crm_project_picker_contact_row($row);
            if ($filter_organization_id > 0) {
                $contact_id = (int) ($mapped['id'] ?? 0);
                $contact_org = $contact_id > 0
                    ? (int) get_post_meta($contact_id, '_harmony_organization_id', true)
                    : 0;
                if ($contact_org !== $filter_organization_id) {
                    continue;
                }
            }
            $contacts[] = $mapped;
            if (count($contacts) >= $limit) {
                break;
            }
        }
    }
    wp_send_json_success(['contacts' => $contacts]);
}
add_action('wp_ajax_harmony_search_project_picker_clients', 'harmony_crm_ajax_search_project_picker_clients');

function harmony_crm_get_projects_page_url(): string
{
    if (!defined('HARMONY_CRM_TEMPLATE_PROJECTS')) {
        return '';
    }

    $url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_PROJECTS);
    if ($url !== '') {
        return $url;
    }

    $page = get_page_by_path('projets');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return (string) get_permalink($page);
    }

    return home_url('/projets/');
}

function harmony_crm_bootstrap_projects_page(): void
{
    if (get_option('harmony_crm_projects_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_PROJECTS')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_PROJECTS);
    if ($existing_url !== '') {
        update_option('harmony_crm_projects_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('projets');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_PROJECTS);
        update_option('harmony_crm_projects_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Projets', 'default'),
        'post_name'   => 'projets',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_PROJECTS,
        ],
    ]);

    update_option('harmony_crm_projects_page_ready', 1, false);
}

function harmony_crm_migrate_projects_permission_for_existing_roles(): void
{
    if (get_option('harmony_crm_projects_permission_migrated')) {
        return;
    }

    $stored = get_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, []);
    if (!is_array($stored) || $stored === []) {
        update_option('harmony_crm_projects_permission_migrated', 1, false);

        return;
    }

    $changed = false;
    foreach ($stored as &$row) {
        if (!is_array($row)) {
            continue;
        }
        $slug = (string) ($row['slug'] ?? '');
        if (!in_array($slug, [HARMONY_CRM_ROLE_PREFIX . 'full', HARMONY_CRM_ROLE_PREFIX . 'sales'], true)) {
            continue;
        }
        if (!is_array($row['permissions'] ?? null)) {
            $row['permissions'] = [];
        }
        if (!empty($row['permissions']['projects'])) {
            continue;
        }
        $row['permissions']['projects'] = true;
        $changed = true;
    }
    unset($row);

    if ($changed) {
        update_option(HARMONY_CRM_OPTION_CUSTOM_ROLES, $stored, false);
        if (function_exists('harmony_crm_sync_custom_roles_to_wp')) {
            harmony_crm_sync_custom_roles_to_wp();
        }
    }

    update_option('harmony_crm_projects_permission_migrated', 1, false);
}

/**
 * @return array<int, string>
 */
function harmony_crm_seed_project_title_pool(): array
{
    return [
        'Refonte site vitrine',
        'Migration ERP',
        'Application mobile client',
        'Audit SEO et contenus',
        'Campagne e-mailing B2B',
        'Intégration CRM Salesforce',
        'Plateforme e-learning',
        'Portail extranet partenaires',
        'Charte graphique et identité',
        'Maintenance évolutive annuelle',
        'Data warehouse analytics',
        'Automatisation facturation',
        'Site e-commerce catalogue',
        'Accompagnement RGPD',
        'Helpdesk niveau 2',
        'API inter-systèmes',
        'Refonte intranet RH',
        'Application de réservation',
        'Stratégie contenu LinkedIn',
        'Monitoring infrastructure',
        'POC intelligence artificielle',
        'Signature électronique',
        'Tunnel de vente landing pages',
        'Formation équipes commerciales',
        'Déploiement Microsoft 365',
        'Backup et PRA cloud',
        'Application terrain techniciens',
        'Optimisation performances web',
        'Programme fidélité clients',
        'Pilote Chatbot support',
    ];
}

/**
 * @param array<string, mixed> $def
 */
function harmony_crm_seed_project_custom_field_sample_value(array $def, int $project_index): string
{
    $type = (string) ($def['type'] ?? 'text');
    $label = (string) ($def['label'] ?? '');
    $field_id = (string) ($def['id'] ?? '');
    $seed = $project_index + (abs(crc32($field_id)) % 997);

    switch ($type) {
        case 'number':
            if (str_contains(mb_strtolower($label), 'avancement')) {
                return (string) (5 + ($seed % 96));
            }
            if (str_contains(mb_strtolower($label), 'jour')) {
                return (string) (5 + ($seed % 120));
            }
            if (str_contains(mb_strtolower($label), 'paiement')) {
                return (string) (15 + ($seed % 75));
            }

            return (string) round(1000 + ($seed % 50000) + ($seed % 100) / 10, 2);
        case 'date':
            $year = 2024 + ($project_index % 3);
            $month = 1 + ($seed % 12);
            $day = 1 + ($seed % 28);

            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        case 'url':
            return sprintf('https://demo.harmony-crm.test/dossiers/projet-%d', $project_index + 1);
        case 'textarea':
            return sprintf(
                "Contexte seed pour le projet #%d.\n%s : informations complétées automatiquement.",
                $project_index + 1,
                $label !== '' ? $label : 'Champ'
            );
        case 'select':
            $options = $def['options'] ?? [];
            if (!is_array($options) || $options === []) {
                return '';
            }
            $pick = $options[$seed % count($options)];
            if (!is_array($pick)) {
                return '';
            }

            return (string) ($pick['value'] ?? '');
        case 'document':
            return '';
        default:
            if ($label !== '') {
                return sprintf('%s — P%02d', $label, $project_index + 1);
            }

            return sprintf('Valeur seed P%02d', $project_index + 1);
    }
}

/**
 * @return array<string, string>
 */
function harmony_crm_seed_project_custom_field_values_for_index(int $project_index): array
{
    if (!function_exists('harmony_crm_get_project_custom_field_defs')) {
        return [];
    }

    $values = [];
    foreach (harmony_crm_get_project_custom_field_defs() as $def) {
        $field_id = (string) ($def['id'] ?? '');
        if ($field_id === '') {
            continue;
        }
        $values[$field_id] = harmony_crm_seed_project_custom_field_sample_value($def, $project_index);
    }

    return $values;
}

/**
 * @return array<int, int>
 */
function harmony_crm_seed_projects_pick_contact_and_organization_ids(int $project_index): array
{
    $contact_ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 80,
        'fields'                 => 'ids',
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ]);

    $organization_ids = get_posts([
        'post_type'              => HARMONY_CRM_ORGANIZATION_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 80,
        'fields'                 => 'ids',
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ]);

    $contact_id = 0;
    $organization_id = 0;

    if ($contact_ids !== []) {
        $contact_id = (int) $contact_ids[$project_index % count($contact_ids)];
    }
    if ($organization_ids !== []) {
        $organization_id = (int) $organization_ids[$project_index % count($organization_ids)];
    }

    return [$contact_id, $organization_id];
}

/**
 * Crée des projets publiés avec champs personnalisés renseignés.
 *
 * @return int Nombre de projets créés
 */
function harmony_crm_seed_projects(int $count = 30): int
{
    $count = max(0, $count);
    if ($count === 0) {
        return 0;
    }

    $titles = harmony_crm_seed_project_title_pool();
    $stages = array_values(array_filter(
        array_keys(harmony_crm_get_project_pipeline_stages()),
        static fn(string $slug): bool => !harmony_crm_is_project_archive_stage($slug)
    ));
    if ($stages === []) {
        $stages = [harmony_crm_get_first_project_pipeline_stage_slug()];
    }

    $priorities = array_keys(harmony_crm_get_contact_priorities());
    if ($priorities === []) {
        $priorities = ['medium'];
    }

    $author = get_current_user_id();
    if ($author <= 0) {
        $admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        $author = $admins !== [] ? (int) $admins[0] : 1;
    }

    $created = 0;
    for ($index = 0; $index < $count; $index++) {
        $title = $titles[$index] ?? sprintf(__('Projet seed %d', 'default'), $index + 1);
        [$contact_id, $organization_id] = harmony_crm_seed_projects_pick_contact_and_organization_ids($index);

        $post_id = wp_insert_post([
            'post_type'   => HARMONY_CRM_PROJECT_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $title,
            'post_author' => $author,
        ], true);

        if (is_wp_error($post_id)) {
            continue;
        }

        $post_id = (int) $post_id;
        $stage = $stages[$index % count($stages)];
        $priority = $priorities[$index % count($priorities)];
        $deal_value = number_format(8000 + ($index * 1375) + ($index % 7) * 250, 0, ',', ' ') . ' €';

        harmony_crm_apply_project_write_fields_to_post($post_id, [
            'name'            => $title,
            'stage'           => $stage,
            'company'         => '',
            'contact_id'      => $contact_id,
            'organization_id' => $organization_id,
            'notes'           => sprintf(
                __('Projet généré pour tests (%d). Notes internes et suivi à compléter.', 'default'),
                $index + 1
            ),
            'priority'        => $priority,
            'deal_value'      => $deal_value,
        ]);

        if (function_exists('harmony_crm_write_project_post_custom_field_values')) {
            harmony_crm_write_project_post_custom_field_values(
                $post_id,
                harmony_crm_seed_project_custom_field_values_for_index($index)
            );
        }

        $created++;
    }

    if ($created > 0) {
        harmony_crm_bump_project_board_revision();
    }

    return $created;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    \WP_CLI::add_command('harmony seed-projects', static function (array $args, array $assoc_args): void {
        $count = isset($assoc_args['count']) ? max(0, (int) $assoc_args['count']) : 30;
        $created = harmony_crm_seed_projects($count);
        \WP_CLI::success(sprintf('%d projet(s) créé(s) avec champs personnalisés renseignés.', $created));
    });
}

function harmony_crm_bootstrap_projects_module(): void
{
    harmony_crm_bootstrap_projects_page();
    harmony_crm_migrate_projects_permission_for_existing_roles();
}
add_action('init', 'harmony_crm_bootstrap_projects_module', 20);