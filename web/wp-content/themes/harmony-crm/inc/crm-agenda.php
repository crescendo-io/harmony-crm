<?php

declare(strict_types=1);

/**
 * @return array{from: string, to: string}|null
 */
function harmony_crm_parse_agenda_date_range(string $from, string $to): ?array
{
    $from = trim($from);
    $to = trim($to);
    if ($from === '' || $to === '') {
        return null;
    }

    $from_dt = date_create_from_format('Y-m-d', $from);
    $to_dt = date_create_from_format('Y-m-d', $to);
    if (!$from_dt instanceof DateTimeInterface || !$to_dt instanceof DateTimeInterface) {
        return null;
    }

    if ($from_dt > $to_dt) {
        [$from, $to] = [$to, $from];
        $from_dt = date_create_from_format('Y-m-d', $from);
        $to_dt = date_create_from_format('Y-m-d', $to);
        if (!$from_dt instanceof DateTimeInterface || !$to_dt instanceof DateTimeInterface) {
            return null;
        }
    }

    return [
        'from' => $from_dt->format('Y-m-d'),
        'to'   => $to_dt->format('Y-m-d'),
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function harmony_crm_collect_agenda_tasks(bool $mine_only = false, ?string $from = null, ?string $to = null): array
{
    if (!function_exists('harmony_crm_get_contact_tasks_for_post')) {
        return [];
    }

    $user_id = get_current_user_id();
    $range = null;
    if ($from !== null && $to !== null && $from !== '' && $to !== '') {
        $range = harmony_crm_parse_agenda_date_range($from, $to);
    }

    $post_ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    $items = [];

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            continue;
        }

        $contact_name = get_the_title($post_id);
        $company = (string) get_post_meta($post_id, '_harmony_company', true);
        $stage = (string) get_post_meta($post_id, '_harmony_stage', true);

        foreach (harmony_crm_get_contact_tasks_for_post($post_id) as $task) {
            if (!is_array($task)) {
                continue;
            }

            $due_date = trim((string) ($task['due_date'] ?? ''));
            if ($due_date === '') {
                continue;
            }

            $due_dt = date_create_from_format('Y-m-d', $due_date);
            if (!$due_dt instanceof DateTimeInterface) {
                continue;
            }

            if ($range !== null) {
                $due_ymd = $due_dt->format('Y-m-d');
                if ($due_ymd < $range['from'] || $due_ymd > $range['to']) {
                    continue;
                }
            }

            $assignee_id = (int) ($task['assignee_id'] ?? 0);
            if (!harmony_crm_task_visible_for_scope($assignee_id, $mine_only, $user_id)) {
                continue;
            }

            $stage_label = $stage;
            if (function_exists('harmony_crm_get_contact_pipeline_stages')) {
                $stages = harmony_crm_get_contact_pipeline_stages();
                $stage_label = (string) ($stages[$stage] ?? $stage);
            }

            $items[] = [
                'id'                => (string) ($task['id'] ?? ''),
                'title'             => (string) ($task['title'] ?? ''),
                'due_date'          => $due_date,
                'due_date_display'  => (string) ($task['due_date_display'] ?? ''),
                'assignee_id'       => $assignee_id,
                'assignee_name'     => (string) ($task['assignee_name'] ?? ''),
                'done'              => !empty($task['done']),
                'comment'           => (string) ($task['comment'] ?? ''),
                'contact_id'        => (string) $post_id,
                'contact_name'      => $contact_name,
                'contact_company'   => $company,
                'contact_stage'     => $stage,
                'contact_stage_label' => $stage_label,
            ];
        }
    }

    if (function_exists('harmony_crm_get_standalone_tasks_formatted')) {
        foreach (harmony_crm_get_standalone_tasks_formatted() as $task) {
            if (!is_array($task)) {
                continue;
            }

            $due_date = trim((string) ($task['due_date'] ?? ''));
            if ($due_date === '') {
                continue;
            }

            $due_dt = date_create_from_format('Y-m-d', $due_date);
            if (!$due_dt instanceof DateTimeInterface) {
                continue;
            }

            if ($range !== null) {
                $due_ymd = $due_dt->format('Y-m-d');
                if ($due_ymd < $range['from'] || $due_ymd > $range['to']) {
                    continue;
                }
            }

            $assignee_id = (int) ($task['assignee_id'] ?? 0);
            if (!harmony_crm_task_visible_for_scope($assignee_id, $mine_only, $user_id)) {
                continue;
            }

            $items[] = [
                'id'                    => (string) ($task['id'] ?? ''),
                'title'                 => (string) ($task['title'] ?? ''),
                'due_date'              => $due_date,
                'due_date_display'      => (string) ($task['due_date_display'] ?? ''),
                'assignee_id'           => $assignee_id,
                'assignee_name'         => (string) ($task['assignee_name'] ?? ''),
                'done'                  => !empty($task['done']),
                'comment'               => (string) ($task['comment'] ?? ''),
                'contact_id'            => '',
                'contact_name'          => '',
                'contact_company'       => '',
                'contact_stage'         => '',
                'contact_stage_label'   => '',
            ];
        }
    }

    usort($items, static function (array $a, array $b): int {
        $cmp = strcmp((string) ($a['due_date'] ?? ''), (string) ($b['due_date'] ?? ''));
        if ($cmp !== 0) {
            return $cmp;
        }

        return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    });

    return $items;
}

function harmony_crm_ajax_get_agenda_tasks(): void
{
    harmony_crm_assert_pipeline_ajax_request('agenda');

    $from = isset($_POST['from']) ? sanitize_text_field(wp_unslash((string) $_POST['from'])) : '';
    $to = isset($_POST['to']) ? sanitize_text_field(wp_unslash((string) $_POST['to'])) : '';
    $mine_only = isset($_POST['mine_only']) && (string) wp_unslash((string) $_POST['mine_only']) === '1';

    if ($from === '' || $to === '') {
        wp_send_json_error(['message' => __('Période invalide.', 'default')], 400);
    }

    $range = harmony_crm_parse_agenda_date_range($from, $to);
    if ($range === null) {
        wp_send_json_error(['message' => __('Période invalide.', 'default')], 400);
    }

    wp_send_json_success(array_merge([
        'tasks'             => harmony_crm_collect_agenda_tasks($mine_only, $range['from'], $range['to']),
        'assignable_users'  => function_exists('harmony_crm_get_assignable_users')
            ? harmony_crm_get_assignable_users()
            : [],
        'from'              => $range['from'],
        'to'                => $range['to'],
    ], harmony_crm_get_data_scope_payload_for_client(), harmony_crm_get_access_mode_payload_for_client()));
}
add_action('wp_ajax_harmony_get_agenda_tasks', 'harmony_crm_ajax_get_agenda_tasks');

function harmony_crm_bootstrap_agenda_page(): void
{
    if (get_option('harmony_crm_agenda_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_AGENDA')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_AGENDA);
    if ($existing_url !== '') {
        update_option('harmony_crm_agenda_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('agenda');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_AGENDA);
        update_option('harmony_crm_agenda_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Agenda', 'default'),
        'post_name'   => 'agenda',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_AGENDA,
        ],
    ]);

    update_option('harmony_crm_agenda_page_ready', 1, false);
}
add_action('init', 'harmony_crm_bootstrap_agenda_page', 20);