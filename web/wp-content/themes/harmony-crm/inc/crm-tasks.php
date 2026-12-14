<?php

declare(strict_types=1);

const HARMONY_CRM_STANDALONE_TASKS_OPTION = 'harmony_crm_standalone_tasks';

function harmony_crm_is_standalone_task_contact_id(string $contact_id_raw): bool
{
    return trim($contact_id_raw) === '';
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_get_standalone_tasks_raw(): array
{
    $stored = get_option(HARMONY_CRM_STANDALONE_TASKS_OPTION, []);
    if (is_string($stored) && $stored !== '') {
        $decoded = json_decode($stored, true);
        $stored = is_array($decoded) ? $decoded : [];
    }

    if (!is_array($stored)) {
        return [];
    }

    $out = [];
    foreach ($stored as $task) {
        if (!is_array($task)) {
            continue;
        }
        $out[] = harmony_crm_normalize_contact_task($task);
    }

    return $out;
}

/**
 * @param array<int, array<string, mixed>> $tasks
 */
function harmony_crm_save_standalone_tasks(array $tasks): void
{
    $to_store = [];
    foreach ($tasks as $task) {
        if (!is_array($task)) {
            continue;
        }
        $normalized = harmony_crm_normalize_contact_task($task);
        if ($normalized['title'] === '') {
            continue;
        }
        $to_store[] = $normalized;
    }

    update_option(HARMONY_CRM_STANDALONE_TASKS_OPTION, $to_store, false);
}

/**
 * @return array<int, array<string, mixed>>
 */
function harmony_crm_get_standalone_tasks_formatted(): array
{
    $tasks = [];
    foreach (harmony_crm_get_standalone_tasks_raw() as $task) {
        $tasks[] = harmony_crm_format_task_for_api($task);
    }

    return $tasks;
}

/**
 * @param list<array<string, mixed>> $items
 */
function harmony_crm_tasks_list_append_standalone_tasks(array &$items, bool $mine_only, int $user_id): void
{
    harmony_crm_tasks_list_append_contact_tasks(
        $items,
        '',
        '',
        '',
        '',
        harmony_crm_get_standalone_tasks_formatted(),
        $mine_only,
        $user_id
    );
}

/**
 * Ajoute les tâches d’un contact à la liste globale.
 *
 * @param list<array<string, mixed>> $items
 * @param array<int, array<string, mixed>> $tasks
 */
function harmony_crm_tasks_list_append_contact_tasks(
    array &$items,
    string $contact_id,
    string $contact_name,
    string $company,
    string $stage,
    array $tasks,
    bool $mine_only,
    int $user_id
): void {
    $stage_label = $stage;
    if (function_exists('harmony_crm_get_contact_pipeline_stages')) {
        $stages = harmony_crm_get_contact_pipeline_stages();
        $stage_label = (string) ($stages[$stage] ?? $stage);
    }

    foreach ($tasks as $task) {
        if (!is_array($task)) {
            continue;
        }

        $formatted = function_exists('harmony_crm_format_task_for_api')
            ? harmony_crm_format_task_for_api($task)
            : $task;

        $assignee_id = (int) ($formatted['assignee_id'] ?? 0);
        if ($mine_only && $user_id > 0 && $assignee_id !== $user_id) {
            continue;
        }

        $items[] = [
            'id'                  => (string) ($formatted['id'] ?? ''),
            'title'               => (string) ($formatted['title'] ?? ''),
            'due_date'            => (string) ($formatted['due_date'] ?? ''),
            'due_date_display'    => (string) ($formatted['due_date_display'] ?? ''),
            'assignee_id'         => $assignee_id,
            'assignee_name'       => (string) ($formatted['assignee_name'] ?? ''),
            'done'                => !empty($formatted['done']),
            'comment'             => (string) ($formatted['comment'] ?? ''),
            'contact_id'          => $contact_id,
            'contact_name'        => $contact_name,
            'contact_company'     => $company,
            'contact_stage'       => $stage,
            'contact_stage_label' => $stage_label,
        ];
    }
}

/**
 * @return list<array<string, mixed>>
 */
function harmony_crm_collect_tasks_list(bool $mine_only = false): array
{
    if (!function_exists('harmony_crm_get_contact_tasks_for_post')) {
        return [];
    }

    $user_id = get_current_user_id();
    $items = [];

    if (function_exists('harmony_crm_board_uses_demo_contacts') && harmony_crm_board_uses_demo_contacts()) {
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $contact_id = (string) ($contact['id'] ?? '');
            if ($contact_id === '') {
                continue;
            }

            $raw_tasks = harmony_crm_get_demo_contact_tasks_raw($contact_id);
            harmony_crm_tasks_list_append_contact_tasks(
                $items,
                $contact_id,
                (string) ($contact['name'] ?? ''),
                (string) ($contact['company'] ?? ''),
                (string) ($contact['stage'] ?? ''),
                $raw_tasks,
                $mine_only,
                $user_id
            );
        }

        harmony_crm_tasks_list_append_standalone_tasks($items, $mine_only, $user_id);
        harmony_crm_tasks_list_sort($items);

        return $items;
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

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            continue;
        }

        harmony_crm_tasks_list_append_contact_tasks(
            $items,
            (string) $post_id,
            get_the_title($post_id),
            (string) get_post_meta($post_id, '_harmony_company', true),
            (string) get_post_meta($post_id, '_harmony_stage', true),
            harmony_crm_get_contact_tasks_for_post($post_id),
            $mine_only,
            $user_id
        );
    }

    harmony_crm_tasks_list_append_standalone_tasks($items, $mine_only, $user_id);
    harmony_crm_tasks_list_sort($items);

    return $items;
}

/**
 * @param list<array<string, mixed>> $items
 */
function harmony_crm_tasks_list_sort(array &$items): void
{
    usort($items, static function (array $a, array $b): int {
        $done_a = !empty($a['done']);
        $done_b = !empty($b['done']);
        if ($done_a !== $done_b) {
            return $done_a <=> $done_b;
        }

        $due_a = (string) ($a['due_date'] ?? '');
        $due_b = (string) ($b['due_date'] ?? '');
        if ($due_a === '' && $due_b !== '') {
            return 1;
        }
        if ($due_b === '' && $due_a !== '') {
            return -1;
        }
        $cmp = strcmp($due_a, $due_b);
        if ($cmp !== 0) {
            return $cmp;
        }

        return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    });
}

function harmony_crm_ajax_get_tasks_list(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $mine_only = isset($_POST['mine_only']) && (string) wp_unslash((string) $_POST['mine_only']) === '1';

    wp_send_json_success([
        'tasks'            => harmony_crm_collect_tasks_list($mine_only),
        'assignable_users' => harmony_crm_get_assignable_users(),
    ]);
}

/**
 * Contacts éligibles pour rattacher une nouvelle tâche (sélecteur de la modale).
 *
 * @return list<array{id: string, name: string, company: string}>
 */
function harmony_crm_collect_task_picker_contacts(): array
{
    $items = [];

    if (function_exists('harmony_crm_board_uses_demo_contacts') && harmony_crm_board_uses_demo_contacts()) {
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $id = (string) ($contact['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $items[] = [
                'id'      => $id,
                'name'    => (string) ($contact['name'] ?? ''),
                'company' => (string) ($contact['company'] ?? ''),
            ];
        }
    } else {
        $post_ids = get_posts([
            'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status'            => ['publish', 'draft', 'private'],
            'posts_per_page'         => -1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        foreach ($post_ids as $post_id) {
            $post_id = (int) $post_id;
            if ($post_id <= 0 || !current_user_can('edit_post', $post_id)) {
                continue;
            }

            $items[] = [
                'id'      => (string) $post_id,
                'name'    => get_the_title($post_id),
                'company' => (string) get_post_meta($post_id, '_harmony_company', true),
            ];
        }
    }

    usort($items, static function (array $a, array $b): int {
        return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    });

    return $items;
}

/**
 * @return list<array{id: string, name: string, company: string}>
 */
function harmony_crm_search_task_picker_contacts(string $query, int $limit = 15): array
{
    $limit = max(1, min(30, $limit));
    $query = trim($query);
    $all = harmony_crm_collect_task_picker_contacts();

    if ($query === '') {
        return array_slice($all, 0, $limit);
    }

    $needle = function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query);
    $matches = [];

    foreach ($all as $contact) {
        $name = (string) ($contact['name'] ?? '');
        $company = (string) ($contact['company'] ?? '');
        $label = $company !== '' ? $name . ' — ' . $company : $name;
        $found = false;

        foreach ([$label, $name, $company] as $haystack) {
            $hay = function_exists('mb_strtolower') ? mb_strtolower($haystack) : strtolower($haystack);
            if (str_contains($hay, $needle)) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            continue;
        }

        $matches[] = $contact;
        if (count($matches) >= $limit) {
            break;
        }
    }

    return $matches;
}

function harmony_crm_ajax_search_task_picker_contacts(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $query = isset($_POST['q']) ? (string) wp_unslash((string) $_POST['q']) : '';
    $limit = isset($_POST['limit']) ? (int) wp_unslash((string) $_POST['limit']) : 15;
    $limit = max(1, min(30, $limit));

    wp_send_json_success([
        'contacts' => harmony_crm_search_task_picker_contacts($query, $limit),
    ]);
}

/**
 * Met à jour une tâche sur un contact (réelle ou démo).
 *
 * @param array<string, mixed> $patch
 * @return array<string, mixed>|null
 */
function harmony_crm_patch_contact_task(string $contact_id_raw, array $patch): ?array
{
    $task_id = sanitize_text_field((string) ($patch['id'] ?? ''));
    $contact_id_raw = trim($contact_id_raw);
    if ($task_id === '') {
        return null;
    }

    if (harmony_crm_is_standalone_task_contact_id($contact_id_raw)) {
        if (!current_user_can('edit_posts')) {
            return null;
        }

        $tasks = harmony_crm_get_standalone_tasks_formatted();
        $found_index = null;
        foreach ($tasks as $index => $task) {
            if ((string) ($task['id'] ?? '') === $task_id) {
                $found_index = $index;
                break;
            }
        }

        if ($found_index === null) {
            return null;
        }

        if (isset($patch['title'])) {
            $title = trim(sanitize_text_field((string) $patch['title']));
            if ($title === '') {
                return null;
            }
            $patch['title'] = $title;
        }

        $allowed = ['title', 'due_date', 'assignee_id', 'done', 'comment'];
        $merged = $tasks[$found_index];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $patch)) {
                continue;
            }
            $merged[$key] = $patch[$key];
        }

        $formatted = harmony_crm_format_task_for_api(harmony_crm_normalize_contact_task($merged));
        $tasks[$found_index] = $formatted;
        harmony_crm_save_standalone_tasks($tasks);
        harmony_crm_bump_board_revision();

        $items = [];
        harmony_crm_tasks_list_append_contact_tasks(
            $items,
            '',
            '',
            '',
            '',
            [$formatted],
            false,
            0
        );

        return $items[0] ?? null;
    }

    if (isset($patch['title'])) {
        $title = trim(sanitize_text_field((string) $patch['title']));
        if ($title === '') {
            return null;
        }
        $patch['title'] = $title;
    }

    $is_demo = harmony_crm_is_demo_contact_id($contact_id_raw);
    $contact_name = '';
    $company = '';
    $stage = '';
    $tasks = [];

    if ($is_demo) {
        if (!harmony_crm_board_uses_demo_contacts()) {
            return null;
        }

        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if ((string) ($contact['id'] ?? '') !== $contact_id_raw) {
                continue;
            }
            $contact_name = (string) ($contact['name'] ?? '');
            $company = (string) ($contact['company'] ?? '');
            $stage = (string) ($contact['stage'] ?? '');
            break;
        }

        foreach (harmony_crm_get_demo_contact_tasks_raw($contact_id_raw) as $raw_task) {
            if (!is_array($raw_task)) {
                continue;
            }
            $tasks[] = harmony_crm_format_task_for_api($raw_task);
        }
    } else {
        $contact_id = (int) $contact_id_raw;
        if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            return null;
        }

        if (!current_user_can('edit_post', $contact_id)) {
            return null;
        }

        $contact_name = get_the_title($contact_id);
        $company = (string) get_post_meta($contact_id, '_harmony_company', true);
        $stage = (string) get_post_meta($contact_id, '_harmony_stage', true);
        $tasks = harmony_crm_get_contact_tasks_for_post($contact_id);
    }

    $found_index = null;
    foreach ($tasks as $index => $task) {
        if ((string) ($task['id'] ?? '') === $task_id) {
            $found_index = $index;
            break;
        }
    }

    if ($found_index === null) {
        return null;
    }

    $allowed = ['title', 'due_date', 'assignee_id', 'done', 'comment'];
    $merged = $tasks[$found_index];
    foreach ($allowed as $key) {
        if (!array_key_exists($key, $patch)) {
            continue;
        }
        $merged[$key] = $patch[$key];
    }

    $formatted = harmony_crm_format_task_for_api(harmony_crm_normalize_contact_task($merged));
    $tasks[$found_index] = $formatted;

    if ($is_demo) {
        $to_store = [];
        foreach ($tasks as $task) {
            $to_store[] = harmony_crm_normalize_contact_task($task);
        }
        harmony_crm_save_demo_contact_tasks($contact_id_raw, $to_store);
    } else {
        harmony_crm_save_contact_tasks($contact_id, $tasks);
    }

    harmony_crm_bump_board_revision();

    $items = [];
    harmony_crm_tasks_list_append_contact_tasks(
        $items,
        $contact_id_raw,
        $contact_name,
        $company,
        $stage,
        [$formatted],
        false,
        0
    );

    return $items[0] ?? null;
}

/**
 * Crée une tâche sur un contact (réel ou démo).
 *
 * @param array<string, mixed> $data
 * @return array<string, mixed>|null
 */
function harmony_crm_create_contact_task(string $contact_id_raw, array $data): ?array
{
    $contact_id_raw = trim($contact_id_raw);

    $task_id = isset($data['id']) ? sanitize_text_field((string) $data['id']) : '';
    if ($task_id === '') {
        $task_id = harmony_crm_generate_task_id();
    }

    $formatted = harmony_crm_format_task_for_api(harmony_crm_normalize_contact_task([
        'id'          => $task_id,
        'title'       => $data['title'] ?? '',
        'due_date'    => $data['due_date'] ?? '',
        'assignee_id' => $data['assignee_id'] ?? 0,
        'done'        => $data['done'] ?? false,
        'comment'     => $data['comment'] ?? '',
    ]));

    if ($formatted['title'] === '') {
        return null;
    }

    if (harmony_crm_is_standalone_task_contact_id($contact_id_raw)) {
        if (!current_user_can('edit_posts')) {
            return null;
        }

        $tasks = harmony_crm_get_standalone_tasks_formatted();
        $tasks[] = $formatted;
        harmony_crm_save_standalone_tasks($tasks);
        harmony_crm_bump_board_revision();

        $items = [];
        harmony_crm_tasks_list_append_contact_tasks(
            $items,
            '',
            '',
            '',
            '',
            [$formatted],
            false,
            0
        );

        return $items[0] ?? null;
    }

    $is_demo = harmony_crm_is_demo_contact_id($contact_id_raw);
    $contact_name = '';
    $company = '';
    $stage = '';
    $tasks = [];

    if ($is_demo) {
        if (!harmony_crm_board_uses_demo_contacts()) {
            return null;
        }

        $demo_found = false;
        foreach (harmony_crm_get_demo_contacts() as $contact) {
            if ((string) ($contact['id'] ?? '') !== $contact_id_raw) {
                continue;
            }
            $demo_found = true;
            $contact_name = (string) ($contact['name'] ?? '');
            $company = (string) ($contact['company'] ?? '');
            $stage = (string) ($contact['stage'] ?? '');
            break;
        }

        if (!$demo_found) {
            return null;
        }

        foreach (harmony_crm_get_demo_contact_tasks_raw($contact_id_raw) as $raw_task) {
            if (!is_array($raw_task)) {
                continue;
            }
            $tasks[] = harmony_crm_format_task_for_api($raw_task);
        }
    } else {
        $contact_id = (int) $contact_id_raw;
        if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            return null;
        }

        if (!current_user_can('edit_post', $contact_id)) {
            return null;
        }

        $contact_name = get_the_title($contact_id);
        $company = (string) get_post_meta($contact_id, '_harmony_company', true);
        $stage = (string) get_post_meta($contact_id, '_harmony_stage', true);
        $tasks = harmony_crm_get_contact_tasks_for_post($contact_id);
        foreach ($tasks as $index => $task) {
            if (!is_array($task)) {
                continue;
            }
            $tasks[$index] = harmony_crm_format_task_for_api($task);
        }
    }

    $tasks[] = $formatted;

    if ($is_demo) {
        $to_store = [];
        foreach ($tasks as $task) {
            $to_store[] = harmony_crm_normalize_contact_task($task);
        }
        harmony_crm_save_demo_contact_tasks($contact_id_raw, $to_store);
    } else {
        harmony_crm_save_contact_tasks($contact_id, $tasks);
    }

    harmony_crm_bump_board_revision();

    $items = [];
    harmony_crm_tasks_list_append_contact_tasks(
        $items,
        $contact_id_raw,
        $contact_name,
        $company,
        $stage,
        [$formatted],
        false,
        0
    );

    return $items[0] ?? null;
}

/**
 * Supprime une tâche (contact, démo ou autonome).
 */
function harmony_crm_delete_contact_task(string $contact_id_raw, string $task_id): bool
{
    $task_id = sanitize_text_field($task_id);
    $contact_id_raw = trim($contact_id_raw);
    if ($task_id === '') {
        return false;
    }

    if (harmony_crm_is_standalone_task_contact_id($contact_id_raw)) {
        if (!current_user_can('edit_posts')) {
            return false;
        }

        $tasks = harmony_crm_get_standalone_tasks_formatted();
        $next = array_values(array_filter(
            $tasks,
            static fn(array $task): bool => (string) ($task['id'] ?? '') !== $task_id
        ));

        if (count($next) === count($tasks)) {
            return false;
        }

        harmony_crm_save_standalone_tasks($next);
        harmony_crm_bump_board_revision();

        return true;
    }

    $is_demo = harmony_crm_is_demo_contact_id($contact_id_raw);
    $tasks = [];

    if ($is_demo) {
        if (!harmony_crm_board_uses_demo_contacts()) {
            return false;
        }

        foreach (harmony_crm_get_demo_contact_tasks_raw($contact_id_raw) as $raw_task) {
            if (!is_array($raw_task)) {
                continue;
            }
            $tasks[] = harmony_crm_format_task_for_api($raw_task);
        }
    } else {
        $contact_id = (int) $contact_id_raw;
        if ($contact_id <= 0 || get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            return false;
        }

        if (!current_user_can('edit_post', $contact_id)) {
            return false;
        }

        $tasks = harmony_crm_get_contact_tasks_for_post($contact_id);
    }

    $next = array_values(array_filter(
        $tasks,
        static fn(array $task): bool => (string) ($task['id'] ?? '') !== $task_id
    ));

    if (count($next) === count($tasks)) {
        return false;
    }

    if ($is_demo) {
        $to_store = [];
        foreach ($next as $task) {
            $to_store[] = harmony_crm_normalize_contact_task($task);
        }
        harmony_crm_save_demo_contact_tasks($contact_id_raw, $to_store);
    } else {
        harmony_crm_save_contact_tasks((int) $contact_id_raw, $next);
    }

    harmony_crm_bump_board_revision();

    return true;
}

function harmony_crm_ajax_delete_contact_task(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $contact_id = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash((string) $_POST['task_id'])) : '';

    if (!harmony_crm_delete_contact_task($contact_id, $task_id)) {
        wp_send_json_error(['message' => __('Impossible de supprimer la tâche.', 'default')], 400);
    }

    wp_send_json_success([]);
}

function harmony_crm_ajax_save_contact_task(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $contact_id = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';
    $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash((string) $_POST['task_id'])) : '';

    $patch = ['id' => $task_id];

    if (isset($_POST['title'])) {
        $patch['title'] = sanitize_text_field(wp_unslash((string) $_POST['title']));
    }
    if (isset($_POST['due_date'])) {
        $patch['due_date'] = sanitize_text_field(wp_unslash((string) $_POST['due_date']));
    }
    if (isset($_POST['assignee_id'])) {
        $patch['assignee_id'] = (int) wp_unslash((string) $_POST['assignee_id']);
    }
    if (isset($_POST['done'])) {
        $patch['done'] = (string) wp_unslash((string) $_POST['done']) === '1';
    }
    if (isset($_POST['comment'])) {
        $patch['comment'] = sanitize_textarea_field(wp_unslash((string) $_POST['comment']));
    }

    $task = harmony_crm_patch_contact_task($contact_id, $patch);
    if ($task === null) {
        wp_send_json_error(['message' => __('Impossible d’enregistrer la tâche.', 'default')], 400);
    }

    wp_send_json_success(['task' => $task]);
}

function harmony_crm_ajax_create_contact_task(): void
{
    harmony_crm_assert_pipeline_ajax_request();

    $contact_id = isset($_POST['contact_id']) ? sanitize_text_field(wp_unslash((string) $_POST['contact_id'])) : '';

    $data = [];
    if (isset($_POST['task_id'])) {
        $data['id'] = sanitize_text_field(wp_unslash((string) $_POST['task_id']));
    }
    if (isset($_POST['title'])) {
        $data['title'] = sanitize_text_field(wp_unslash((string) $_POST['title']));
    }
    if (isset($_POST['due_date'])) {
        $data['due_date'] = sanitize_text_field(wp_unslash((string) $_POST['due_date']));
    }
    if (isset($_POST['assignee_id'])) {
        $data['assignee_id'] = (int) wp_unslash((string) $_POST['assignee_id']);
    }
    if (isset($_POST['done'])) {
        $data['done'] = (string) wp_unslash((string) $_POST['done']) === '1';
    }
    if (isset($_POST['comment'])) {
        $data['comment'] = sanitize_textarea_field(wp_unslash((string) $_POST['comment']));
    }

    $task = harmony_crm_create_contact_task($contact_id, $data);
    if ($task === null) {
        wp_send_json_error(['message' => __('Impossible de créer la tâche.', 'default')], 400);
    }

    wp_send_json_success(['task' => $task]);
}

add_action('wp_ajax_harmony_get_tasks_list', 'harmony_crm_ajax_get_tasks_list');
add_action('wp_ajax_harmony_search_task_picker_contacts', 'harmony_crm_ajax_search_task_picker_contacts');
add_action('wp_ajax_harmony_save_contact_task', 'harmony_crm_ajax_save_contact_task');
add_action('wp_ajax_harmony_delete_contact_task', 'harmony_crm_ajax_delete_contact_task');
add_action('wp_ajax_harmony_create_contact_task', 'harmony_crm_ajax_create_contact_task');

function harmony_crm_bootstrap_tasks_page(): void
{
    if (get_option('harmony_crm_tasks_page_ready')) {
        return;
    }

    if (!defined('HARMONY_CRM_TEMPLATE_TASKS')) {
        return;
    }

    $existing_url = harmony_crm_get_page_url_by_template(HARMONY_CRM_TEMPLATE_TASKS);
    if ($existing_url !== '') {
        update_option('harmony_crm_tasks_page_ready', 1, false);

        return;
    }

    $page = get_page_by_path('taches');
    if ($page instanceof WP_Post) {
        update_post_meta($page->ID, '_wp_page_template', HARMONY_CRM_TEMPLATE_TASKS);
        update_option('harmony_crm_tasks_page_ready', 1, false);

        return;
    }

    wp_insert_post([
        'post_title'  => __('Tâches', 'default'),
        'post_name'   => 'taches',
        'post_status' => 'publish',
        'post_type'   => 'page',
        'meta_input'  => [
            '_wp_page_template' => HARMONY_CRM_TEMPLATE_TASKS,
        ],
    ]);

    update_option('harmony_crm_tasks_page_ready', 1, false);
}
add_action('init', 'harmony_crm_bootstrap_tasks_page', 20);