<?php

declare(strict_types=1);

const HARMONY_CRM_ASSISTANT_MODEL_OPTION = 'harmony_crm_assistant_model';
const HARMONY_CRM_ASSISTANT_CONTEXT_MAX_CHARS = 56000;
const HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX = 150;

function harmony_crm_assistant_model(): string
{
    $model = (string) get_option(HARMONY_CRM_ASSISTANT_MODEL_OPTION, 'gpt-4o-mini');
    $model = sanitize_text_field($model);

    return $model !== '' ? $model : 'gpt-4o-mini';
}

function harmony_crm_assistant_is_available(): bool
{
    return is_user_logged_in()
        && function_exists('harmony_crm_current_user_can_use_app')
        && harmony_crm_current_user_can_use_app()
        && harmony_crm_openai_api_key() !== '';
}

function harmony_crm_assert_assistant_ajax_request(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');

    if (!harmony_crm_assistant_is_available()) {
        wp_send_json_error(['message' => __('Assistant indisponible.', 'default')], 403);
    }
}

/**
 * @return array<int, array{role: string, content: string}>
 */
function harmony_crm_assistant_decode_history_from_request(): array
{
    if (!isset($_POST['history'])) {
        return [];
    }

    $raw = wp_unslash((string) $_POST['history']);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $out = [];
    foreach ($decoded as $item) {
        if (!is_array($item)) {
            continue;
        }
        $role = isset($item['role']) ? sanitize_key((string) $item['role']) : '';
        if (!in_array($role, ['user', 'assistant'], true)) {
            continue;
        }
        $content = isset($item['content']) ? sanitize_textarea_field((string) $item['content']) : '';
        $content = trim($content);
        if ($content === '') {
            continue;
        }
        if (strlen($content) > 4000) {
            $content = substr($content, 0, 4000);
        }
        $out[] = ['role' => $role, 'content' => $content];
        if (count($out) >= 12) {
            break;
        }
    }

    return $out;
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_stopwords(): array
{
    return [
        'a', 'à', 'au', 'aux', 'avec', 'ce', 'ces', 'cette', 'dans', 'de', 'des', 'du', 'elle', 'en', 'est',
        'et', 'eux', 'il', 'je', 'la', 'le', 'les', 'leur', 'lui', 'ma', 'mais', 'me', 'mes', 'moi', 'mon',
        'ne', 'nos', 'notre', 'nous', 'on', 'ou', 'par', 'pas', 'pour', 'qu', 'que', 'qui', 'sa', 'se', 'ses',
        'son', 'sur', 'ta', 'te', 'tes', 'toi', 'ton', 'tu', 'un', 'une', 'vos', 'votre', 'vous', 'y',
        'the', 'and', 'or', 'how', 'what', 'which', 'when', 'where', 'why', 'about', 'all', 'any', 'can',
        'combien', 'comment', 'quel', 'quels', 'quelle', 'quelles', 'donne', 'donner', 'montre', 'liste',
        'voir', 'mes', 'moi', 'mes', 'crm', 'harmony', 'assistant', 'bonjour', 'salut', 'merci',
        'contact', 'contacts', 'projet', 'projets', 'tache', 'tâche', 'taches', 'tâches', 'facture',
        'factures', 'devis', 'client', 'clients', 'fiche', 'informations', 'info', 'détail', 'detail',
        'utilisateur', 'utilisateurs', 'utilisatrice', 'venir', 'futures', 'future', 'prochaine', 'prochains',
    ];
}

/**
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     finance_month: string,
 *     source: string
 * }
 */
function harmony_crm_assistant_empty_plan(): array
{
    return [
        'domains'          => [],
        'contact_ids'      => [],
        'project_ids'      => [],
        'contact_search'   => [],
        'project_search'   => [],
        'finance_mode'     => 'none',
        'task_mode'        => 'none',
        'recent_contacts'  => 0,
        'recent_projects'  => 0,
        'finance_month'         => '',
        'assignee_user_ids'     => [],
        'finance_contact_scoped'    => false,
        'project_catalog_limit'     => 0,
        'project_catalog_contact_ids' => [],
        'source'                    => 'empty',
    ];
}

/**
 * Ajoute les domaines CRM que l'utilisateur a le droit de voir (couverture maximale).
 *
 * @param array<string, mixed> $plan
 *
 * @return array<string, mixed>
 */
function harmony_crm_assistant_merge_permitted_domains(array $plan): array
{
    $map = [
        'contacts' => 'contacts',
        'projects' => 'projects',
        'tasks'    => 'tasks',
        'finances' => 'finances',
    ];

    foreach ($map as $domain => $permission) {
        if (!function_exists('harmony_crm_current_user_can_view') || !harmony_crm_current_user_can_view($permission)) {
            continue;
        }
        if (!in_array($domain, $plan['domains'], true)) {
            $plan['domains'][] = $domain;
        }
    }

    $plan['domains'] = array_values(array_unique($plan['domains']));

    return $plan;
}

/**
 * @param array<string, mixed> $plan
 *
 * @return array<string, mixed>
 */
function harmony_crm_assistant_finalize_assistant_plan(array $plan): array
{
    $plan = harmony_crm_assistant_merge_permitted_domains($plan);

    if (in_array('finances', $plan['domains'], true) && (string) ($plan['finance_mode'] ?? 'none') === 'none') {
        $plan['finance_mode'] = 'summary';
    }

    if (in_array('tasks', $plan['domains'], true) && (string) ($plan['task_mode'] ?? 'none') === 'none') {
        $plan['task_mode'] = 'open';
    }

    $contact_ids = is_array($plan['contact_ids'] ?? null) ? $plan['contact_ids'] : [];
    if ($contact_ids === []) {
        if (in_array('contacts', $plan['domains'], true)) {
            $plan['recent_contacts'] = max((int) ($plan['recent_contacts'] ?? 0), 18);
        }
        if (in_array('projects', $plan['domains'], true)) {
            $plan['recent_projects'] = max((int) ($plan['recent_projects'] ?? 0), 14);
        }
    }

    if (in_array('projects', $plan['domains'], true)) {
        $plan['project_catalog_limit'] = max(
            (int) ($plan['project_catalog_limit'] ?? 0),
            HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX
        );
    }

    return $plan;
}

/**
 * Vue d’ensemble (même logique que le tableau de bord CRM).
 *
 * @return list<string>
 */
function harmony_crm_assistant_build_overview_lines(): array
{
    if (!function_exists('harmony_crm_build_dashboard_payload')) {
        return [];
    }

    $dash = harmony_crm_build_dashboard_payload();
    $lines = [
        '## Vue d’ensemble CRM (tableau de bord)',
        '- Date du jour : ' . (string) ($dash['today'] ?? wp_date('Y-m-d')),
    ];

    if (!empty($dash['can_view_contacts'])) {
        $lines[] = '- Contacts (total visible) : ' . (int) ($dash['contacts_total'] ?? 0);
        $pipeline = is_array($dash['pipeline'] ?? null) ? $dash['pipeline'] : [];
        if ($pipeline !== []) {
            $lines[] = '- Pipeline contacts (répartition) :';
            foreach (array_slice($pipeline, 0, 12) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $lines[] = '  - ' . (string) ($row['label'] ?? '—')
                    . ' : ' . (int) ($row['count'] ?? 0);
            }
        }
    }

    if (!empty($dash['can_view_tasks'])) {
        $actions = is_array($dash['actions'] ?? null) ? $dash['actions'] : [];
        $lines[] = '- Tâches dues aujourd’hui : ' . (int) ($actions['tasks_due_today'] ?? 0);
        $lines[] = '- Tâches en retard : ' . (int) ($actions['tasks_overdue'] ?? 0);
        $urgent = is_array($dash['tasks_urgent'] ?? null) ? $dash['tasks_urgent'] : [];
        if ($urgent !== []) {
            $lines[] = '- Tâches urgentes (extrait) :';
            foreach (array_slice($urgent, 0, 8) as $task) {
                if (!is_array($task)) {
                    continue;
                }
                $lines[] = sprintf(
                    '  - %s | échéance=%s | contact=%s',
                    (string) ($task['title'] ?? '—'),
                    (string) ($task['due_date_display'] ?? $task['due_date'] ?? '—'),
                    (string) ($task['contact_name'] ?? '—')
                );
            }
        }
    }

    if (!empty($dash['can_view_finances'])) {
        $actions = is_array($dash['actions'] ?? null) ? $dash['actions'] : [];
        $lines[] = '- Devis en attente (envoyés) : ' . (int) ($actions['quotes_pending'] ?? 0);
        $lines[] = '- Factures en retard : ' . (int) ($actions['invoices_overdue'] ?? 0);
        $fin = is_array($dash['finances'] ?? null) ? $dash['finances'] : [];
        $kpi = is_array($fin['kpi'] ?? null) ? $fin['kpi'] : [];
        if ($kpi !== []) {
            $lines[] = '- Trésorerie (' . (string) ($fin['period_label'] ?? 'période courante') . ') :';
            $lines[] = '  - Facturé HT : ' . (string) ($kpi['invoiced_ht_label'] ?? '—');
            $lines[] = '  - Encaissé TTC : ' . (string) ($kpi['collected_ttc_label'] ?? '—');
            $lines[] = '  - Reste à encaisser TTC : ' . (string) ($kpi['balance_ttc_label'] ?? '—');
            $lines[] = '  - En retard TTC : ' . (string) ($kpi['overdue_ttc_label'] ?? '—');
        }
        $overdue = is_array($dash['invoices_overdue'] ?? null) ? $dash['invoices_overdue'] : [];
        if ($overdue !== []) {
            $lines[] = '- Factures en retard (extrait) :';
            foreach (array_slice($overdue, 0, 8) as $inv) {
                if (!is_array($inv)) {
                    continue;
                }
                $lines[] = sprintf(
                    '  - %s | %s | solde=%s | échéance=%s',
                    (string) ($inv['reference'] ?? '—'),
                    (string) ($inv['client_label'] ?? '—'),
                    (string) ($inv['balance_label'] ?? '—'),
                    (string) ($inv['due_date_display'] ?? $inv['due_date'] ?? '—')
                );
            }
        }
    }

    if (function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('projects')
        && function_exists('harmony_crm_get_stage_project_counts')) {
        $counts = harmony_crm_get_stage_project_counts();
        $total = array_sum($counts);
        $active = function_exists('harmony_crm_count_active_projects')
            ? harmony_crm_count_active_projects()
            : $total;
        $lines[] = '- Projets (total visible) : ' . $total . ' (hors archive : ' . $active . ')';
        $stages = function_exists('harmony_crm_get_project_pipeline_stages')
            ? harmony_crm_get_project_pipeline_stages()
            : [];
        if ($counts !== [] && $stages !== []) {
            $lines[] = '- Pipeline projets (répartition) :';
            foreach ($stages as $slug => $label) {
                $lines[] = '  - ' . (string) $label . ' : ' . (int) ($counts[$slug] ?? 0);
            }
        }
    }

    $lines[] = '';

    return $lines;
}

function harmony_crm_assistant_normalize_match_string(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    if (function_exists('remove_accents')) {
        $text = remove_accents($text);
    }
    $text = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

    return trim($text);
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_extract_person_name_candidates(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }

    $candidates = [];

    $patterns = [
        '/\b(?:les\s+)?tâches?\s+(?:de|pour|du|de la|d[\'’])\s*(.+?)(?:\s*\(|,\s*qui\s+est|\s+à\s+venir|\s+a\s+venir|$)/ui',
        '/\b(?:les\s+)?taches?\s+(?:de|pour|du|de la|d[\'’])\s*(.+?)(?:\s*\(|,\s*qui\s+est|\s+à\s+venir|\s+a\s+venir|$)/ui',
        '/\bassigné(?:e)?\s+(?:à|a)\s+(.+?)(?:\s*\(|,|$)/ui',
        '/\butilisateur(?:e)?\s+(?:du\s+crm\s+)?[:—-]?\s*(.+?)(?:\s*\(|$)/ui',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $text, $matches)) {
            $name = trim((string) ($matches[1] ?? ''));
            $name = preg_replace('/\s+(à venir|a venir)$/ui', '', $name) ?? $name;
            if ($name !== '') {
                $candidates[] = $name;
            }
        }
    }

    if (preg_match(
        '/\b([A-ZÀ-ÖØ-Þ][\p{L}\'-]+(?:\s+[A-ZÀ-ÖØ-Þ][\p{L}\'-]+)+)\b/u',
        $text,
        $matches
    )) {
        $candidates[] = trim((string) $matches[1]);
    }

    $out = [];
    foreach ($candidates as $candidate) {
        $candidate = trim($candidate, " \t\n\r\0\x0B,;.");
        if ($candidate === '' || mb_strlen($candidate) < 4) {
            continue;
        }
        $out[] = $candidate;
    }

    return array_values(array_unique($out));
}

/**
 * @return list<int>
 */
function harmony_crm_assistant_match_assignable_user_ids(string $text, int $limit = 2): array
{
    if (!function_exists('harmony_crm_get_assignable_users')) {
        return [];
    }

    $haystacks = harmony_crm_assistant_extract_person_name_candidates($text);
    $terms = harmony_crm_assistant_extract_search_terms($text);
    if (count($terms) >= 2) {
        $haystacks[] = implode(' ', array_slice($terms, 0, 4));
    } elseif (count($terms) === 1 && mb_strlen($terms[0]) >= 4) {
        $haystacks[] = $terms[0];
    }

    $users = harmony_crm_get_assignable_users();
    $ids = [];

    foreach ($haystacks as $needle) {
        $norm_needle = harmony_crm_assistant_normalize_match_string($needle);
        if ($norm_needle === '') {
            continue;
        }
        foreach ($users as $row) {
            $uid = (int) ($row['id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $norm_name = harmony_crm_assistant_normalize_match_string((string) ($row['name'] ?? ''));
            if ($norm_name === '') {
                continue;
            }
            if ($norm_name === $norm_needle || str_contains($norm_name, $norm_needle) || str_contains($norm_needle, $norm_name)) {
                $ids[] = $uid;
            }
        }
    }

    $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

    return array_slice($ids, 0, $limit);
}

/**
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return array<string, mixed>
 */
function harmony_crm_assistant_apply_task_assignee_to_plan(array $plan, string $message, array $history): array
{
    if (!in_array('tasks', $plan['domains'], true) && !preg_match('/\b(tache|tâche|taches|tâches)\b/ui', $message)) {
        return $plan;
    }

    $corpus = $message;
    foreach (array_slice($history, -6) as $item) {
        $corpus .= ' ' . (string) ($item['content'] ?? '');
    }

    $lower = harmony_crm_assistant_normalize_match_string($corpus);
    $assignee_focus = (bool) preg_match(
        '/\b(utilisateur|utilisatrice|collaborateur|collaboratrice|membre|équipe|equipe|assigné|assignée|assigne)\b/u',
        $corpus
    );

    $user_ids = harmony_crm_assistant_match_assignable_user_ids($corpus, 2);
    if ($user_ids !== []) {
        $plan['assignee_user_ids'] = $user_ids;
        $assignee_focus = true;
    }

    if (!in_array('tasks', $plan['domains'], true) && ($assignee_focus || $user_ids !== [])) {
        $plan['domains'][] = 'tasks';
    }

    if (preg_match('/\b(à venir|a venir|prochaine?s?|futures?)\b/u', $corpus)) {
        $plan['task_mode'] = 'upcoming';
    } elseif ($plan['task_mode'] === 'none' && in_array('tasks', $plan['domains'], true)) {
        $plan['task_mode'] = 'open';
    }

    if ($assignee_focus && $plan['assignee_user_ids'] !== [] && !preg_match(
        '/\b(contact|client|prospect|fiche)\b/u',
        $lower
    )) {
        $plan['contact_ids'] = [];
        if (!in_array('contacts', $plan['domains'], true)) {
            $plan['contact_search'] = [];
        }
    }

    $plan['domains'] = array_values(array_unique($plan['domains']));

    return $plan;
}

/**
 * Mois au format YYYY-MM extrait d'une question (ex. « juin », « juin 2024 », « 06/2025 »).
 */
function harmony_crm_assistant_parse_finance_month_from_text(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if (preg_match('/\b(20\d{2})[-\/.](\d{1,2})\b/', $text, $matches)) {
        $year = (int) $matches[1];
        $month = (int) $matches[2];
        if ($month >= 1 && $month <= 12) {
            return sprintf('%04d-%02d', $year, $month);
        }
    }

    if (preg_match('/\b(\d{1,2})[-\/](20\d{2})\b/', $text, $matches)) {
        $month = (int) $matches[1];
        $year = (int) $matches[2];
        if ($month >= 1 && $month <= 12) {
            return sprintf('%04d-%02d', $year, $month);
        }
    }

    $year = (int) wp_date('Y');
    if (preg_match('/\b(20\d{2})\b/', $text, $year_match)) {
        $year = (int) $year_match[1];
    }

    $lower = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
    $month_by_name = [];

    if (function_exists('harmony_crm_month_names_fr')) {
        foreach (harmony_crm_month_names_fr() as $num => $name) {
            $variants = [$name];
            if (function_exists('remove_accents')) {
                $variants[] = remove_accents($name);
            }
            foreach ($variants as $variant) {
                $key = function_exists('mb_strtolower') ? mb_strtolower($variant) : strtolower($variant);
                $month_by_name[$key] = (int) $num;
            }
        }
    }

    uksort($month_by_name, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

    foreach ($month_by_name as $name => $num) {
        if (!preg_match('/\b' . preg_quote($name, '/') . '\b/u', $lower)) {
            continue;
        }

        return sprintf('%04d-%02d', $year, $num);
    }

    return '';
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_extract_search_terms(string $text): array
{
    $text = preg_replace('/[^\p{L}\p{N}\s@.-]/u', ' ', $text) ?? $text;
    $parts = preg_split('/\s+/u', trim($text)) ?: [];
    $stop = array_flip(harmony_crm_assistant_stopwords());
    $terms = [];

    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '' || isset($stop[mb_strtolower($part)])) {
            continue;
        }
        if (is_numeric($part)) {
            continue;
        }
        if (mb_strlen($part) < 2) {
            continue;
        }
        if (str_contains($part, '@') && strlen($part) > 4) {
            $terms[] = $part;

            continue;
        }
        if (mb_strlen($part) >= 3) {
            $terms[] = $part;
        }
    }

    return array_values(array_unique($terms));
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_extract_email_addresses(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }

    if (!preg_match_all('/[a-z0-9._%+\'-]+@[a-z0-9.-]+\.[a-z]{2,}/iu', $text, $matches)) {
        return [];
    }

    $out = [];
    foreach ($matches[0] as $raw) {
        $email = strtolower(trim((string) $raw));
        if ($email === '') {
            continue;
        }
        if (function_exists('harmony_crm_normalize_import_email')) {
            $normalized = harmony_crm_normalize_import_email($email);
            if ($normalized !== '') {
                $email = $normalized;
            }
        }
        $out[] = $email;
    }

    return array_values(array_unique($out));
}

/**
 * @return list<int>
 */
function harmony_crm_assistant_lookup_contact_ids_by_email(string $email, int $limit = 3): array
{
    $email = trim($email);
    if ($email === '') {
        return [];
    }

    if (function_exists('harmony_crm_normalize_import_email')) {
        $email = harmony_crm_normalize_import_email($email);
    }

    if ($email === '') {
        return [];
    }

    $ids = [];

    if (function_exists('harmony_crm_find_contact_id_by_email')) {
        $exact = harmony_crm_find_contact_id_by_email($email);
        if ($exact > 0) {
            $ids[] = $exact;
        }
    }

    if (count($ids) >= $limit) {
        return harmony_crm_assistant_filter_visible_contact_ids($ids, $limit);
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => $limit,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'     => '_harmony_email',
                'value'   => $email,
                'compare' => 'LIKE',
            ],
        ],
    ]);

    foreach ($posts as $post_id) {
        $ids[] = (int) $post_id;
    }

    return harmony_crm_assistant_filter_visible_contact_ids($ids, $limit);
}

/**
 * @param list<int> $ids
 *
 * @return list<int>
 */
function harmony_crm_assistant_filter_visible_contact_ids(array $ids, int $limit): array
{
    $out = [];
    foreach (array_unique(array_map('intval', $ids)) as $id) {
        if ($id <= 0) {
            continue;
        }
        if (!harmony_crm_contact_visible_for_data_scope((string) $id)) {
            continue;
        }
        $out[] = $id;
        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * @return list<int>
 */
function harmony_crm_assistant_search_contact_ids_by_title(string $query, int $limit = 6): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => min(20, $limit + 5),
        's'                      => $query,
        'orderby'                => 'relevance',
        'fields'                 => 'ids',
        'no_found_rows'          => true,
    ]);

    return harmony_crm_assistant_filter_visible_contact_ids(
        array_map('intval', is_array($posts) ? $posts : []),
        $limit
    );
}

/**
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * }
 */
function harmony_crm_assistant_plan_request_heuristic(string $message, array $history): array
{
    $plan = harmony_crm_assistant_empty_plan();
    $plan['source'] = 'heuristic';

    $corpus = $message;
    foreach (array_slice($history, -4) as $item) {
        if (($item['role'] ?? '') === 'user') {
            $corpus .= ' ' . (string) ($item['content'] ?? '');
        }
    }

    $lower = function_exists('mb_strtolower') ? mb_strtolower($corpus) : strtolower($corpus);

    if (preg_match_all('/\b(?:contact|client|fiche)\s*#?\s*(\d{1,9})\b/ui', $corpus, $m)) {
        foreach ($m[1] as $id) {
            $plan['contact_ids'][] = (int) $id;
        }
    }
    if (preg_match_all('/\b(?:projet|project)\s*#?\s*(\d{1,9})\b/ui', $corpus, $m)) {
        foreach ($m[1] as $id) {
            $plan['project_ids'][] = (int) $id;
        }
    }
    if (preg_match_all('/\bid\s*[=:]?\s*(\d{1,9})\b/ui', $corpus, $m)) {
        foreach ($m[1] as $id) {
            $plan['contact_ids'][] = (int) $id;
            $plan['project_ids'][] = (int) $id;
        }
    }

    $plan['contact_ids'] = array_values(array_unique(array_filter($plan['contact_ids'], static fn (int $id): bool => $id > 0)));
    $plan['project_ids'] = array_values(array_unique(array_filter($plan['project_ids'], static fn (int $id): bool => $id > 0)));

    $domains = [];

    if (preg_match('/\b(contact|client|prospect|fiche|email|e-mail|mail|adresse\s+mail|coordonnées|coordonnees|téléphone|telephone|entreprise)\b/u', $lower)) {
        $domains[] = 'contacts';
    }

    foreach (harmony_crm_assistant_extract_email_addresses($corpus) as $email) {
        foreach (harmony_crm_assistant_lookup_contact_ids_by_email($email, 2) as $contact_id) {
            $plan['contact_ids'][] = $contact_id;
        }
    }
    $plan['contact_ids'] = array_values(array_unique($plan['contact_ids']));
    if (preg_match('/\b(projet|project|budget|mission|livrable)\b/u', $lower)) {
        $domains[] = 'projects';
    }
    if (preg_match('/\b(projets?|projects?)\b/u', $lower)
        && preg_match('/\b(tous|toutes|liste|combien|nombre|inventaire|portefeuille|mes)\b/u', $lower)) {
        $plan['project_catalog_limit'] = HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX;
    }
    if (preg_match('/\b(tache|tâche|taches|tâches|échéance|echeance|assigné|assigne|assignée|todo|à venir|a venir)\b/u', $lower)) {
        $domains[] = 'tasks';
    }
    if (preg_match('/\b(utilisateur|utilisatrice|collaborateur|collaboratrice)\b/u', $lower)
        && preg_match('/\b(tache|tâche|taches|tâches)\b/u', $lower)) {
        $domains[] = 'tasks';
    }
    if (preg_match(
        '/\b(facturé|facturée|facturer|facture|factures|devis|trésorerie|tresorerie|treasury|paiement|impayé|impaye|encaissement|encaissé|encaisse|reliquat|ca|chiffre|facturation|montant|ttc|ht)\b/u',
        $lower
    )) {
        $domains[] = 'finances';
    }

    if ($domains === [] && ($plan['contact_ids'] !== [] || $plan['project_ids'] !== [])) {
        $domains = ['contacts', 'projects'];
    }

    $plan['domains'] = array_values(array_unique($domains));

    $plan = harmony_crm_assistant_apply_task_assignee_to_plan($plan, $message, $history);

    if (preg_match('/\b(impayé|impayes|impayée|impayées|à payer|a payer|reliquat|solde)\b/u', $lower)) {
        $plan['finance_mode'] = 'unpaid';
        $plan['domains'][] = 'finances';
    } elseif (preg_match('/\b(retard|en retard|dépassé|depasse|overdue|échéance dépassée)\b/u', $lower)) {
        $plan['finance_mode'] = 'overdue';
        $plan['domains'][] = 'finances';
        $plan['task_mode'] = 'overdue';
        $plan['domains'][] = 'tasks';
    } elseif (preg_match('/\bdevis\b/u', $lower) && !preg_match('/\bfacture/u', $lower)) {
        $plan['finance_mode'] = 'quotes';
        $plan['domains'][] = 'finances';
    } elseif (preg_match('/\bfacture/u', $lower)) {
        $plan['finance_mode'] = 'invoices';
        $plan['domains'][] = 'finances';
    }

    if (preg_match('/\b(à venir|a venir|prochaine?s?|futures?)\b/u', $lower)) {
        $plan['task_mode'] = 'upcoming';
    } elseif ($plan['task_mode'] === 'none' && preg_match('/\b(tache|tâche)\b/u', $lower)) {
        $plan['task_mode'] = 'open';
    }

    $terms = harmony_crm_assistant_extract_search_terms($message);
    if ($terms !== []) {
        $plan['contact_search'] = array_slice($terms, 0, 4);
        $plan['project_search'] = array_slice($terms, 0, 4);
    }

    if (preg_match('/\b(récent|recent|dernier|derniers|dernières|liste|tous|overview|synthèse|synthese|global)\b/u', $lower)) {
        $plan['recent_contacts'] = 12;
        $plan['recent_projects'] = 10;
        if ($plan['domains'] === []) {
            $plan['domains'] = ['contacts', 'projects', 'tasks', 'finances'];
        }
    }

    if ($plan['domains'] === [] && preg_match('/\b(combien|nombre|total|répartition)\b/u', $lower)) {
        $plan['domains'] = ['contacts', 'projects', 'finances', 'tasks'];
        $plan['recent_contacts'] = 8;
        $plan['recent_projects'] = 8;
        if ($plan['finance_mode'] === 'none') {
            $plan['finance_mode'] = 'summary';
        }
        $plan['task_mode'] = 'open';
    }

    $finance_month = harmony_crm_assistant_parse_finance_month_from_text($corpus);
    if ($finance_month !== '') {
        $plan['finance_month'] = $finance_month;
        $plan['domains'][] = 'finances';
        if (preg_match('/\b(facturé|facture|facturation|facturée)\b/u', $lower)) {
            $plan['finance_mode'] = 'invoices';
        }
    }

    if (preg_match('/\b(mois|mensuel|mensuelle|trimestre)\b/u', $lower)) {
        $plan['domains'][] = 'finances';
    }

    $plan['domains'] = array_values(array_unique($plan['domains']));

    return $plan;
}

/**
 * @param array<string, mixed> $overrides
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * }
 */
function harmony_crm_assistant_merge_plan(array $plan, array $overrides): array
{
    foreach (['contact_ids', 'project_ids', 'contact_search', 'project_search', 'domains', 'assignee_user_ids'] as $key) {
        if (!isset($overrides[$key]) || !is_array($overrides[$key])) {
            continue;
        }
        if ($key === 'assignee_user_ids') {
            $merged = array_values(array_unique(array_map('intval', $overrides[$key])));
            $merged = array_values(array_filter($merged, static fn (int $id): bool => $id > 0));
            $plan[$key] = array_merge($plan[$key] ?? [], $merged);
            $plan[$key] = array_values(array_unique(array_map('intval', $plan[$key])));

            continue;
        }
        $merged = array_merge($plan[$key], $overrides[$key]);
        if ($key === 'contact_ids' || $key === 'project_ids') {
            $merged = array_values(array_unique(array_map('intval', $merged)));
            $merged = array_values(array_filter($merged, static fn (int $id): bool => $id > 0));
        } else {
            $merged = array_values(array_unique(array_map('strval', $merged)));
        }
        $plan[$key] = $merged;
    }

    foreach (['finance_mode', 'task_mode', 'source'] as $key) {
        if (isset($overrides[$key]) && is_string($overrides[$key]) && $overrides[$key] !== '' && $overrides[$key] !== 'none') {
            $plan[$key] = sanitize_key($overrides[$key]);
        }
    }

    if (isset($overrides['finance_month']) && is_string($overrides['finance_month'])) {
        $month = sanitize_text_field($overrides['finance_month']);
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month)) {
            $plan['finance_month'] = $month;
        }
    }

    foreach (['recent_contacts', 'recent_projects', 'project_catalog_limit'] as $key) {
        if (isset($overrides[$key])) {
            $plan[$key] = max((int) ($plan[$key] ?? 0), (int) $overrides[$key]);
        }
    }

    if (isset($overrides['project_catalog_contact_ids']) && is_array($overrides['project_catalog_contact_ids'])) {
        $merged = array_merge(
            is_array($plan['project_catalog_contact_ids'] ?? null) ? $plan['project_catalog_contact_ids'] : [],
            $overrides['project_catalog_contact_ids']
        );
        $merged = array_values(array_unique(array_filter(array_map('intval', $merged), static fn (int $id): bool => $id > 0)));
        $plan['project_catalog_contact_ids'] = $merged;
    }

    $plan['domains'] = array_values(array_unique($plan['domains']));

    return $plan;
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 */
function harmony_crm_assistant_plan_needs_ai_router(array $plan, string $message): bool
{
    if (strlen(trim($message)) < 8) {
        return false;
    }

    $has_entities = $plan['contact_ids'] !== [] || $plan['project_ids'] !== []
        || $plan['contact_search'] !== [] || $plan['project_search'] !== [];

    if ($plan['domains'] !== [] && $has_entities) {
        return false;
    }

    if ($plan['domains'] !== [] && $plan['finance_mode'] !== 'none') {
        return false;
    }

    if ($plan['domains'] === []) {
        return true;
    }

    return !$has_entities && $plan['recent_contacts'] === 0 && $plan['recent_projects'] === 0;
}

/**
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * }|null
 */
function harmony_crm_assistant_plan_request_ai(string $message, array $history): ?array
{
    $api_key = harmony_crm_openai_api_key();
    if ($api_key === '') {
        return null;
    }

    $history_lines = [];
    foreach (array_slice($history, -4) as $item) {
        $history_lines[] = ($item['role'] ?? 'user') . ': ' . (string) ($item['content'] ?? '');
    }

    $system = <<<'PROMPT'
Tu analyses une question sur un CRM (contacts, projets, tâches, devis, factures).
Réponds UNIQUEMENT avec un objet JSON valide (pas de markdown).
Clés autorisées :
- domains : tableau parmi "contacts", "projects", "tasks", "finances" (au moins une)
- contact_ids : tableau d'entiers (IDs mentionnés pour un contact)
- project_ids : tableau d'entiers (IDs mentionnés pour un projet)
- contact_search : tableaux de chaînes (noms, entreprises, emails à rechercher)
- project_search : tableaux de chaînes (titres de projet)
- finance_mode : "none" | "all" | "unpaid" | "overdue" | "quotes" | "invoices" | "summary"
- finance_month : chaîne "YYYY-MM" si la question cible un mois (ex. juin 2024)
- task_mode : "none" | "open" | "overdue" | "upcoming"
- assignee_user_ids : tableau d'entiers (IDs utilisateurs WordPress assignés aux tâches — pas des contacts)
- recent_contacts : entier 0-15 (liste récente si question globale)
- recent_projects : entier 0-15 (legacy)
- project_catalog_limit : entier 0-150 (nombre de projets à lister ; 150 = inventaire quasi complet)
PROMPT;

    $user = "Historique récent :\n" . implode("\n", $history_lines) . "\n\nQuestion actuelle :\n" . $message;

    $decoded = harmony_crm_assistant_openai_json_completion(
        [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
        380
    );

    if (!is_array($decoded)) {
        return null;
    }

    $plan = harmony_crm_assistant_empty_plan();
    $plan['source'] = 'ai';

    $allowed_domains = ['contacts', 'projects', 'tasks', 'finances'];
    if (isset($decoded['domains']) && is_array($decoded['domains'])) {
        foreach ($decoded['domains'] as $d) {
            $d = sanitize_key((string) $d);
            if (in_array($d, $allowed_domains, true)) {
                $plan['domains'][] = $d;
            }
        }
    }

    foreach (['contact_ids', 'project_ids'] as $key) {
        if (!isset($decoded[$key]) || !is_array($decoded[$key])) {
            continue;
        }
        foreach ($decoded[$key] as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $plan[$key][] = $id;
            }
        }
        $plan[$key] = array_values(array_unique($plan[$key]));
    }

    foreach (['contact_search', 'project_search'] as $key) {
        if (!isset($decoded[$key]) || !is_array($decoded[$key])) {
            continue;
        }
        foreach ($decoded[$key] as $term) {
            $term = trim(sanitize_text_field((string) $term));
            if ($term !== '') {
                $plan[$key][] = $term;
            }
        }
        $plan[$key] = array_slice(array_values(array_unique($plan[$key])), 0, 5);
    }

    if (isset($decoded['finance_mode'])) {
        $mode = sanitize_key((string) $decoded['finance_mode']);
        if (in_array($mode, ['none', 'all', 'unpaid', 'overdue', 'quotes', 'invoices', 'summary'], true)) {
            $plan['finance_mode'] = $mode;
        }
    }

    if (isset($decoded['task_mode'])) {
        $mode = sanitize_key((string) $decoded['task_mode']);
        if (in_array($mode, ['none', 'open', 'overdue', 'upcoming'], true)) {
            $plan['task_mode'] = $mode;
        }
    }

    if (isset($decoded['assignee_user_ids']) && is_array($decoded['assignee_user_ids'])) {
        foreach ($decoded['assignee_user_ids'] as $uid) {
            $uid = (int) $uid;
            if ($uid > 0) {
                $plan['assignee_user_ids'][] = $uid;
            }
        }
        $plan['assignee_user_ids'] = array_values(array_unique($plan['assignee_user_ids']));
    }

    $plan['recent_contacts'] = max(0, min(15, (int) ($decoded['recent_contacts'] ?? 0)));
    $plan['recent_projects'] = max(0, min(15, (int) ($decoded['recent_projects'] ?? 0)));
    $plan['project_catalog_limit'] = max(
        (int) ($plan['project_catalog_limit'] ?? 0),
        max(0, min(HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX, (int) ($decoded['project_catalog_limit'] ?? 0)))
    );

    if (isset($decoded['finance_month']) && is_string($decoded['finance_month'])) {
        $month = sanitize_text_field($decoded['finance_month']);
        if (preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month)) {
            $plan['finance_month'] = $month;
        }
    }

    if ($plan['domains'] === []) {
        return null;
    }

    return $plan;
}

/**
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * }
 */
function harmony_crm_assistant_resolve_plan(string $message, array $history): array
{
    $plan = harmony_crm_assistant_plan_request_heuristic($message, $history);

    if (harmony_crm_assistant_plan_needs_ai_router($plan, $message)) {
        $ai = harmony_crm_assistant_plan_request_ai($message, $history);
        if (is_array($ai)) {
            $plan = harmony_crm_assistant_merge_plan($plan, $ai);
            $plan['source'] = $plan['source'] . '+ai';
        } elseif ($plan['domains'] === []) {
            $plan['domains'] = ['contacts', 'projects', 'tasks', 'finances'];
            $plan['recent_contacts'] = 10;
            $plan['recent_projects'] = 8;
            $plan['finance_mode'] = 'summary';
            $plan['task_mode'] = 'open';
            $plan['source'] = 'fallback';
        }
    }

    if (
        $plan['domains'] !== []
        && $plan['contact_ids'] === []
        && $plan['project_ids'] === []
        && $plan['contact_search'] === []
        && $plan['project_search'] === []
        && $plan['recent_contacts'] === 0
        && $plan['recent_projects'] === 0
    ) {
        if (in_array('finances', $plan['domains'], true) && $plan['finance_mode'] === 'none') {
            $plan['finance_mode'] = 'all';
        }
        if (in_array('tasks', $plan['domains'], true) && $plan['task_mode'] === 'none') {
            $plan['task_mode'] = 'open';
        }
        if (in_array('contacts', $plan['domains'], true)) {
            $plan['recent_contacts'] = 8;
        }
        if (in_array('projects', $plan['domains'], true)) {
            $plan['recent_projects'] = 8;
        }
    }

    if (in_array('finances', $plan['domains'], true)) {
        $plan['finance_mode'] = harmony_crm_assistant_normalize_finance_mode($plan['finance_mode']);
    }

    if (in_array('tasks', $plan['domains'], true) && $plan['task_mode'] === 'none') {
        $plan['task_mode'] = 'open';
    }

    $plan = harmony_crm_assistant_apply_task_assignee_to_plan($plan, $message, $history);

    $plan = harmony_crm_assistant_apply_finance_month_to_plan($plan, $message, $history);

    return harmony_crm_assistant_finalize_assistant_plan($plan);
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     finance_month: string,
 *     source: string
 * } $plan
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     finance_month: string,
 *     source: string
 * }
 */
function harmony_crm_assistant_apply_finance_month_to_plan(array $plan, string $message, array $history): array
{
    $corpus = $message;
    foreach (array_slice($history, -8) as $item) {
        $corpus .= ' ' . (string) ($item['content'] ?? '');
    }

    if ((string) ($plan['finance_month'] ?? '') === '') {
        $month = harmony_crm_assistant_parse_finance_month_from_text($corpus);
        if ($month !== '') {
            $plan['finance_month'] = $month;
        }
    }

    if ($plan['finance_month'] !== '' && !in_array('finances', $plan['domains'], true)) {
        $plan['domains'][] = 'finances';
    }

    if ($plan['finance_month'] !== '' && preg_match('/\b(facturé|facturée|facturer|facturation)\b/ui', $corpus)) {
        $plan['finance_mode'] = 'invoices';
    }

    if ($plan['finance_month'] !== '' && $plan['finance_mode'] === 'none') {
        $plan['finance_mode'] = 'all';
    }

    return $plan;
}

function harmony_crm_assistant_normalize_finance_mode(string $mode): string
{
    $mode = sanitize_key($mode);
    $allowed = ['none', 'all', 'unpaid', 'overdue', 'quotes', 'invoices', 'summary'];

    if (!in_array($mode, $allowed, true) || $mode === 'none') {
        return 'all';
    }

    return $mode;
}

/**
 * @param array<int, array{role: string, content: string}> $messages
 *
 * @return array<string, mixed>|null
 */
function harmony_crm_assistant_openai_json_completion(array $messages, int $max_tokens = 400): ?array
{
    $api_key = harmony_crm_openai_api_key();
    if ($api_key === '') {
        return null;
    }

    $body = [
        'model'           => harmony_crm_assistant_model(),
        'temperature'     => 0.1,
        'max_tokens'      => max(80, min(800, $max_tokens)),
        'messages'        => $messages,
        'response_format' => ['type' => 'json_object'],
    ];

    $response = wp_remote_post(
        'https://api.openai.com/v1/chat/completions',
        [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
        ]
    );

    if (is_wp_error($response)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        return null;
    }

    $raw = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($raw)) {
        return null;
    }

    $content = trim((string) ($raw['choices'][0]['message']['content'] ?? ''));
    if ($content === '') {
        return null;
    }

    $decoded = json_decode($content, true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * @param array<int, string> $lines
 */
function harmony_crm_assistant_append_section(array &$lines, string $title, array $rows): void
{
    if ($rows === []) {
        return;
    }
    $lines[] = '## ' . $title;
    foreach ($rows as $row) {
        $lines[] = $row;
    }
    $lines[] = '';
}

/**
 * @param array<string, mixed> $values
 *
 * @return list<string>
 */
function harmony_crm_assistant_format_custom_fields_block(array $values, string $entity): array
{
    if ($values === []) {
        return [];
    }

    $defs = [];
    if ($entity === 'contact' && function_exists('harmony_crm_get_contact_custom_field_defs')) {
        $defs = harmony_crm_get_contact_custom_field_defs();
    } elseif ($entity === 'project' && function_exists('harmony_crm_get_project_custom_field_defs')) {
        $defs = harmony_crm_get_project_custom_field_defs();
    }

    $labels_by_id = [];
    $types_by_id = [];
    foreach ($defs as $def) {
        $id = (string) ($def['id'] ?? '');
        if ($id === '') {
            continue;
        }
        $labels_by_id[$id] = (string) ($def['label'] ?? $id);
        $types_by_id[$id] = (string) ($def['type'] ?? 'text');
    }

    $rows = [];
    foreach ($values as $field_id => $raw) {
        $field_id = sanitize_key((string) $field_id);
        if ($field_id === '' || $raw === '' || $raw === null) {
            continue;
        }
        $label = $labels_by_id[$field_id] ?? $field_id;
        $type = $types_by_id[$field_id] ?? 'text';
        if ($type === 'document') {
            $display = '(fichier joint)';
        } elseif (is_array($raw)) {
            $display = wp_json_encode($raw, JSON_UNESCAPED_UNICODE);
        } else {
            $display = trim((string) $raw);
        }
        if (strlen($display) > 500) {
            $display = substr($display, 0, 500) . '…';
        }
        $rows[] = '  - ' . $label . ' : ' . $display;
    }

    return $rows;
}

/**
 * @param array<string, mixed> $detail
 *
 * @return list<string>
 */
function harmony_crm_assistant_serialize_contact_detail(array $detail): array
{
    $id = (string) ($detail['id'] ?? '');
    $lines = [
        '### Contact id=' . $id . ' — ' . (string) ($detail['name'] ?? ''),
        '- Étape : ' . (string) ($detail['stage_label'] ?? $detail['stage'] ?? '—'),
        '- Entreprise : ' . (string) ($detail['company'] ?? '—'),
        '- E-mail : ' . (string) ($detail['email'] ?? '—'),
        '- Téléphone : ' . (string) ($detail['phone'] ?? '—'),
        '- Mobile : ' . (string) ($detail['mobile'] ?? '—'),
        '- Fonction : ' . (string) ($detail['job_title'] ?? '—'),
        '- Source : ' . (string) ($detail['source_label'] ?? $detail['source'] ?? '—'),
        '- Priorité : ' . (string) ($detail['priority_label'] ?? $detail['priority'] ?? '—'),
        '- Valeur deal : ' . (string) ($detail['deal_value'] ?? '—'),
        '- Adresse : ' . (string) ($detail['address_display'] ?? '—'),
        '- LinkedIn : ' . (string) ($detail['linkedin'] ?? '—'),
        '- Site web : ' . (string) ($detail['website'] ?? '—'),
        '- Secteur : ' . (string) ($detail['industry'] ?? '—'),
        '- Prochaine action : ' . (string) ($detail['next_action'] ?? '—')
            . ' (' . (string) ($detail['next_action_date_display'] ?? '') . ')',
    ];

    $contact_post_id = (int) $id;
    if ($contact_post_id > 0) {
        $org_id = (int) get_post_meta($contact_post_id, '_harmony_organization_id', true);
        if ($org_id > 0 && defined('HARMONY_CRM_ORGANIZATION_POST_TYPE') && get_post_type($org_id) === HARMONY_CRM_ORGANIZATION_POST_TYPE) {
            $lines[] = '- Organisation liée : ' . get_the_title($org_id) . ' (id=' . $org_id . ')';
        }
    }

    $notes = trim((string) ($detail['notes'] ?? ''));
    if ($notes !== '') {
        $lines[] = '- Notes : ' . (strlen($notes) > 600 ? substr($notes, 0, 600) . '…' : $notes);
    }

    foreach (
        [
            'quotes_total_ht_label'    => 'Budget devis (HT)',
            'invoices_total_ttc_label' => 'Total factures (TTC)',
            'invoices_total_ht_label'  => 'Total factures (HT)',
        ] as $key => $label
    ) {
        if (!empty($detail[$key])) {
            $lines[] = '- ' . $label . ' : ' . (string) $detail[$key];
        }
    }

    $custom = harmony_crm_assistant_format_custom_fields_block(
        is_array($detail['custom_fields'] ?? null) ? $detail['custom_fields'] : [],
        'contact'
    );
    if ($custom !== []) {
        $lines[] = '- Champs personnalisés :';
        array_push($lines, ...$custom);
    }

    $tasks = is_array($detail['tasks'] ?? null) ? $detail['tasks'] : [];
    if ($tasks !== []) {
        $lines[] = '- Tâches sur la fiche (' . count($tasks) . ') :';
        foreach (array_slice($tasks, 0, 12) as $task) {
            if (!is_array($task)) {
                continue;
            }
            $title = (string) ($task['title'] ?? '');
            if ($title === '') {
                continue;
            }
            $lines[] = sprintf(
                '  - %s | échéance=%s | statut=%s',
                $title,
                (string) ($task['due_date_display'] ?? $task['due_date'] ?? '—'),
                !empty($task['done']) ? 'terminée' : 'ouverte'
            );
        }
    }

    return $lines;
}

/**
 * @param array<string, mixed> $detail
 *
 * @return list<string>
 */
function harmony_crm_assistant_serialize_project_detail(array $detail): array
{
    $id = (string) ($detail['id'] ?? '');
    $lines = [
        '### Projet id=' . $id . ' — ' . (string) ($detail['name'] ?? ''),
        '- Étape : ' . (string) ($detail['stage_label'] ?? $detail['stage'] ?? '—'),
        '- Client : ' . (string) ($detail['client_label'] ?? $detail['company'] ?? '—'),
        '- Priorité : ' . (string) ($detail['priority_label'] ?? $detail['priority'] ?? '—'),
        '- Budget / deal : ' . (string) ($detail['deal_value'] ?? '—'),
        '- Contact lié id : ' . (string) ($detail['contact_id'] ?? '—'),
        '- Organisation liée id : ' . (string) ($detail['organization_id'] ?? '—'),
    ];

    $notes = trim((string) ($detail['notes'] ?? ''));
    if ($notes !== '') {
        $lines[] = '- Notes : ' . (strlen($notes) > 600 ? substr($notes, 0, 600) . '…' : $notes);
    }

    foreach (
        [
            'quotes_total_ht_label'    => 'Budget devis (HT)',
            'invoices_total_ttc_label' => 'Total factures (TTC)',
            'invoices_total_ht_label'  => 'Total factures (HT)',
        ] as $key => $label
    ) {
        if (!empty($detail[$key])) {
            $lines[] = '- ' . $label . ' : ' . (string) $detail[$key];
        }
    }

    $custom = harmony_crm_assistant_format_custom_fields_block(
        is_array($detail['custom_fields'] ?? null) ? $detail['custom_fields'] : [],
        'project'
    );
    if ($custom !== []) {
        $lines[] = '- Champs personnalisés :';
        array_push($lines, ...$custom);
    }

    return $lines;
}

/**
 * @param array<int, array{role: string, content: string}> $history
 *
 * @return list<int>
 */
function harmony_crm_assistant_resolve_contact_ids_from_search(array $search_terms, int $limit = 6, array $history = []): array
{
    if ($search_terms === []) {
        $search_terms = [];
    }

    $ids = [];
    $query_blob = implode(' ', $search_terms);

    foreach (harmony_crm_assistant_extract_email_addresses($query_blob) as $email) {
        foreach (harmony_crm_assistant_lookup_contact_ids_by_email($email, $limit) as $contact_id) {
            $ids[] = $contact_id;
        }
    }

    foreach ($search_terms as $term) {
        if (str_contains($term, '@')) {
            foreach (harmony_crm_assistant_lookup_contact_ids_by_email($term, $limit) as $contact_id) {
                $ids[] = $contact_id;
            }
        }
    }

    if (count($ids) < $limit && function_exists('harmony_crm_search_task_picker_contacts')) {
        $query = implode(' ', $search_terms);
        if ($query !== '') {
            foreach (harmony_crm_search_task_picker_contacts($query, $limit) as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }

        foreach ($search_terms as $term) {
            if (count($ids) >= $limit || str_contains($term, '@')) {
                continue;
            }
            foreach (harmony_crm_search_task_picker_contacts($term, 4) as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            foreach (harmony_crm_assistant_search_contact_ids_by_title($term, 4) as $contact_id) {
                $ids[] = $contact_id;
            }
        }
    }

    if ($ids === [] && $search_terms === [] && $history !== []) {
        foreach (array_reverse($history) as $item) {
            if (($item['role'] ?? '') !== 'user') {
                continue;
            }
            $past_terms = harmony_crm_assistant_extract_search_terms((string) ($item['content'] ?? ''));
            if ($past_terms === []) {
                continue;
            }
            return harmony_crm_assistant_resolve_contact_ids_from_search($past_terms, $limit, []);
        }
    }

    return harmony_crm_assistant_filter_visible_contact_ids($ids, $limit);
}

/**
 * @return list<int>
 */
function harmony_crm_assistant_project_ids_for_contact(int $contact_id, int $limit = 100): array
{
    if ($contact_id <= 0 || !defined('HARMONY_CRM_PROJECT_POST_TYPE')) {
        return [];
    }

    $limit = max(1, min(500, $limit));

    $posts = get_posts([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => $limit,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'meta_query'             => [
            [
                'key'     => '_harmony_contact_id',
                'value'   => (string) $contact_id,
                'type'    => 'NUMERIC',
                'compare' => '=',
            ],
        ],
    ]);

    $ids = [];
    foreach ($posts as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !harmony_crm_project_visible_for_data_scope((string) $post_id)) {
            continue;
        }
        $ids[] = $post_id;
    }

    return $ids;
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 * @param list<int> $contact_ids
 *
 * @return array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * }
 */
function harmony_crm_assistant_enrich_plan_for_client_contacts(array $plan, array $contact_ids): array
{
    if ($contact_ids === []) {
        return $plan;
    }

    foreach (['contacts', 'projects', 'tasks', 'finances'] as $domain) {
        if (!in_array($domain, $plan['domains'], true)) {
            $plan['domains'][] = $domain;
        }
    }

    if ($plan['finance_mode'] === 'none') {
        $plan['finance_mode'] = 'all';
    }
    if ($plan['task_mode'] === 'none') {
        $plan['task_mode'] = 'open';
    }

    $plan['contact_ids'] = array_values(array_unique(array_merge($plan['contact_ids'], $contact_ids)));

    foreach ($contact_ids as $contact_id) {
        foreach (harmony_crm_assistant_project_ids_for_contact($contact_id, 200) as $project_id) {
            $plan['project_ids'][] = $project_id;
        }
    }
    $plan['project_ids'] = array_values(array_unique($plan['project_ids']));
    $plan['recent_contacts'] = 0;
    $plan['recent_projects'] = 0;
    $merged_catalog_contacts = array_merge(
        is_array($plan['project_catalog_contact_ids'] ?? null) ? $plan['project_catalog_contact_ids'] : [],
        $contact_ids
    );
    $plan['project_catalog_contact_ids'] = array_values(array_unique(array_map('intval', $merged_catalog_contacts)));
    $plan['project_catalog_limit'] = max(
        (int) ($plan['project_catalog_limit'] ?? 0),
        HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX
    );
    $plan['finance_contact_scoped'] = count($plan['contact_ids']) === 1;

    return $plan;
}

/**
 * @return list<int>
 */
function harmony_crm_assistant_resolve_project_ids_from_search(array $search_terms, int $limit = 6): array
{
    if ($search_terms === [] || !function_exists('harmony_crm_finance_search_projects_picker')) {
        return [];
    }

    $ids = [];
    $query = implode(' ', $search_terms);
    foreach (harmony_crm_finance_search_projects_picker($query, $limit) as $row) {
        $id = (int) ($row['id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return array_values(array_unique(array_slice($ids, 0, $limit)));
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 */
/**
 * @return array{count: int, ht_cents: int, ttc_cents: int}
 */
function harmony_crm_assistant_sum_invoices_for_month(string $finance_month, ?array $invoices = null): array
{
    $result = ['count' => 0, 'ht_cents' => 0, 'ttc_cents' => 0];
    if ($finance_month === '' || !function_exists('harmony_crm_finance_month_key')) {
        return $result;
    }

    if ($invoices === null && function_exists('harmony_crm_finance_load_all_invoices')) {
        $invoices = harmony_crm_finance_load_all_invoices();
    }
    if (!is_array($invoices)) {
        return $result;
    }

    foreach ($invoices as $invoice) {
        if (!is_array($invoice)) {
            continue;
        }
        $invoice_id = (int) ($invoice['id'] ?? 0);
        if ($invoice_id > 0 && function_exists('harmony_crm_finance_document_visible')
            && !harmony_crm_finance_document_visible($invoice_id)) {
            continue;
        }
        $issue = (string) ($invoice['issue_date'] ?? '');
        if ($issue === '') {
            continue;
        }
        if (harmony_crm_finance_month_key($issue) !== $finance_month) {
            continue;
        }
        $result['count']++;
        $result['ht_cents'] += (int) ($invoice['amount_ht_cents'] ?? 0);
        $result['ttc_cents'] += (int) ($invoice['amount_ttc_cents'] ?? 0);
    }

    return $result;
}

/**
 * @param array{
 *     finance_month?: string,
 *     contact_ids?: list<int>,
 *     project_ids?: list<int>
 * } $plan
 *
 * @return list<string>
 */
function harmony_crm_assistant_finance_kpi_summary_rows(array $plan): array
{
    if (!function_exists('harmony_crm_finance_build_dashboard')) {
        return [];
    }

    $quotes = function_exists('harmony_crm_finance_load_all_quotes')
        ? harmony_crm_finance_load_all_quotes()
        : null;
    $invoices = function_exists('harmony_crm_finance_load_all_invoices')
        ? harmony_crm_finance_load_all_invoices()
        : null;

    $finance_month = (string) ($plan['finance_month'] ?? '');
    if ($finance_month !== '' && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $finance_month)) {
        $period = [
            'preset'  => 'custom',
            'from'    => '',
            'to'      => '',
            'compare' => false,
            'month'   => $finance_month,
        ];
        $dash = harmony_crm_finance_build_dashboard($period, $quotes, $invoices);
        $kpi = is_array($dash['kpi'] ?? null) ? $dash['kpi'] : [];

        $label = function_exists('harmony_crm_finance_month_label_fr')
            ? harmony_crm_finance_month_label_fr($finance_month)
            : $finance_month;

        $totals = harmony_crm_assistant_sum_invoices_for_month($finance_month, is_array($invoices) ? $invoices : null);

        $format = static function (int $cents): string {
            return function_exists('harmony_crm_finance_format_cents')
                ? harmony_crm_finance_format_cents($cents)
                : (string) $cents;
        };

        $zero_note = $totals['count'] === 0
            ? '- Aucune facture émise sur ce mois dans vos données visibles : le montant facturé est **0** (ce n’est pas une absence d’information).'
            : '';

        $rows = [
            '### Chiffres calculés par le serveur — ' . $label,
            '- Période (clé mois) : ' . $finance_month,
            '- **Montant facturé HT** (date d\'émission dans ce mois) : ' . $format($totals['ht_cents']),
            '- Montant facturé TTC (même périmètre) : ' . $format($totals['ttc_cents']),
            '- Nombre de factures émises ce mois : ' . $totals['count'],
            '- Facturé HT (widget Trésorerie, même règle) : ' . (string) ($kpi['invoiced_ht_label'] ?? $format($totals['ht_cents'])),
            '- Encaissé TTC (paiements reçus ce mois) : ' . (string) ($kpi['collected_ttc_label'] ?? $format(0)),
            '- Devis envoyés HT ce mois : ' . (string) ($kpi['quotes_sent_ht_label'] ?? $format(0))
                . ' (' . (int) ($kpi['quotes_sent_count'] ?? 0) . ' devis)',
            '- Pour « combien facturé », cite **Montant facturé HT** (ou TTC si la question précise TTC).',
        ];
        if ($zero_note !== '') {
            $rows[] = $zero_note;
        }
        $rows[] = '';

        return $rows;
    }

    $period_all = ['preset' => 'all', 'from' => '', 'to' => '', 'compare' => false, 'month' => ''];
    $dash = harmony_crm_finance_build_dashboard($period_all, $quotes, $invoices);
    $kpi = is_array($dash['kpi'] ?? null) ? $dash['kpi'] : [];

    return [
        '### Synthèse trésorerie — toutes périodes (page Trésorerie)',
        '- Devis envoyés HT : ' . (string) ($kpi['quotes_sent_ht_label'] ?? '—')
            . ' (' . (int) ($kpi['quotes_sent_count'] ?? 0) . ' devis)',
        '- Facturé HT : ' . (string) ($kpi['invoiced_ht_label'] ?? '—'),
        '- Encaissé TTC : ' . (string) ($kpi['collected_ttc_label'] ?? '—'),
        '- Reste à encaisser TTC : ' . (string) ($kpi['balance_ttc_label'] ?? '—'),
        '- En retard TTC : ' . (string) ($kpi['overdue_ttc_label'] ?? '—')
            . ' (' . (int) ($kpi['invoices_unpaid_count'] ?? 0) . ' factures à suivre, '
            . (int) ($kpi['invoices_overdue_count'] ?? 0) . ' en retard)',
        '',
    ];
}

/**
 * @param array<string, mixed> $doc
 */
function harmony_crm_assistant_format_finance_document_row(array $doc): string
{
    $is_quote = ($doc['type'] ?? '') === 'quote';
    $type_label = $is_quote ? 'Devis' : 'Facture';
    $ref = (string) ($doc['reference'] ?? '');
    $id = (int) ($doc['id'] ?? 0);
    $client = (string) ($doc['organization_name'] ?? '');
    if ($client === '') {
        $client = (string) ($doc['contact_name'] ?? '');
    }

    $amount = $is_quote
        ? (string) ($doc['amount_ht_label'] ?? '—')
        : (string) ($doc['amount_ttc_label'] ?? '—');

    $extra = '';
    if (!$is_quote) {
        $extra = ' | solde=' . (string) ($doc['balance_label'] ?? '—')
            . ' | retard=' . (!empty($doc['overdue']) ? 'oui' : 'non')
            . ' | paiement=' . (string) ($doc['payment_state_label'] ?? '—');
    } else {
        $extra = ' | envoyé=' . (!empty($doc['is_sent']) ? 'oui' : 'non');
    }

    $issue = (string) ($doc['issue_date'] ?? '');
    if ($issue === '' && $is_quote) {
        $issue = (string) ($doc['sent_date'] ?? '');
    }

    return sprintf(
        '- %s %s | %s | montant=%s | émission/envoi=%s | client=%s | contact_id=%s | projet=%s | statut=%s%s',
        $type_label,
        $ref !== '' ? $ref : ($id > 0 ? '#' . $id : '—'),
        (string) ($doc['title'] ?? ''),
        $amount !== '' ? $amount : '—',
        $issue !== '' ? $issue : '—',
        $client !== '' ? $client : '—',
        (int) ($doc['contact_id'] ?? 0) > 0 ? (string) $doc['contact_id'] : '—',
        (string) ($doc['project_name'] ?? '—'),
        (string) ($doc['status'] ?? ($doc['payment_state'] ?? '—')),
        $extra
    );
}

/**
 * @param array<string, mixed> $doc
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 */
function harmony_crm_assistant_finance_document_matches_plan(array $doc, array $plan): bool
{
    $mode = harmony_crm_assistant_normalize_finance_mode((string) ($plan['finance_mode'] ?? 'all'));
    $is_quote = ($doc['type'] ?? '') === 'quote';

    if ($mode === 'quotes' && !$is_quote) {
        return false;
    }
    if (in_array($mode, ['invoices', 'unpaid', 'overdue'], true) && $is_quote) {
        return false;
    }

    if (!$is_quote) {
        $balance = (int) ($doc['balance_cents'] ?? 0);
        if ($mode === 'unpaid' && $balance <= 0) {
            return false;
        }
        if ($mode === 'overdue' && (empty($doc['overdue']) || $balance <= 0)) {
            return false;
        }
    }

    $contact_filter = array_slice($plan['contact_ids'], 0, 10);
    $project_filter = array_slice($plan['project_ids'], 0, 10);
    $cid = (int) ($doc['contact_id'] ?? 0);
    $pid = (int) ($doc['project_id'] ?? 0);

    $scope_finance_to_contact = !empty($plan['finance_contact_scoped']);
    if ($scope_finance_to_contact && $contact_filter !== [] && !in_array($cid, $contact_filter, true)) {
        return false;
    }
    if ($project_filter !== [] && count($project_filter) <= 2 && !in_array($pid, $project_filter, true)) {
        return false;
    }

    $finance_month = (string) ($plan['finance_month'] ?? '');
    if ($finance_month !== '' && function_exists('harmony_crm_finance_month_key')) {
        if ($is_quote) {
            $sent = (string) ($doc['sent_date'] ?? '');
            if ($sent === '' || harmony_crm_finance_month_key($sent) !== $finance_month) {
                return false;
            }
        } else {
            $issue = (string) ($doc['issue_date'] ?? '');
            if ($issue === '' || harmony_crm_finance_month_key($issue) !== $finance_month) {
                return false;
            }
        }
    }

    return true;
}

function harmony_crm_assistant_fetch_finance_rows(array $plan): array
{
    if (!function_exists('harmony_crm_current_user_can_view') || !harmony_crm_current_user_can_view('finances')) {
        return [
            '### Trésorerie',
            '- Accès refusé : votre rôle ne permet pas de consulter la trésorerie dans l’application.',
        ];
    }

    $plan['finance_mode'] = harmony_crm_assistant_normalize_finance_mode((string) ($plan['finance_mode'] ?? 'all'));

    $rows = harmony_crm_assistant_finance_kpi_summary_rows($plan);
    $max_docs = in_array($plan['finance_mode'], ['summary'], true) ? 35 : 100;

    $quotes = function_exists('harmony_crm_finance_load_all_quotes')
        ? harmony_crm_finance_load_all_quotes()
        : [];
    $invoices = function_exists('harmony_crm_finance_load_all_invoices')
        ? harmony_crm_finance_load_all_invoices()
        : [];

    $documents = array_merge($quotes, $invoices);
    usort($documents, static function (array $a, array $b): int {
        $da = (string) ($a['issue_date'] ?? $a['created_date'] ?? '');
        $db = (string) ($b['issue_date'] ?? $b['created_date'] ?? '');

        return strcmp($db, $da);
    });

    $doc_rows = [];
    foreach ($documents as $doc) {
        if (!is_array($doc)) {
            continue;
        }
        if (!harmony_crm_assistant_finance_document_matches_plan($doc, $plan)) {
            continue;
        }
        $doc_rows[] = harmony_crm_assistant_format_finance_document_row($doc);
        if (count($doc_rows) >= $max_docs) {
            break;
        }
    }

    if ($doc_rows !== []) {
        $rows[] = '### Documents (devis & factures visibles)';
        array_push($rows, ...$doc_rows);
    } elseif ($documents === [] && $rows === []) {
        $rows[] = '### Trésorerie';
        $rows[] = '- Aucun devis ni facture visible pour votre compte (droits ou périmètre de données).';
    } elseif ($doc_rows === [] && $documents !== []) {
        $rows[] = '### Documents';
        $rows[] = '- Aucun document ne correspond aux filtres de la question (la synthèse ci-dessus reste valable).';
    }

    return $rows;
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 */
function harmony_crm_assistant_fetch_task_rows(array $plan): array
{
    if (!function_exists('harmony_crm_current_user_can_view') || !harmony_crm_current_user_can_view('tasks')) {
        return [
            '- Accès refusé : votre rôle ne permet pas de consulter les tâches.',
        ];
    }

    if ($plan['task_mode'] === 'none' && !in_array('tasks', $plan['domains'], true)) {
        return [];
    }

    $tasks = function_exists('harmony_crm_collect_tasks_list')
        ? harmony_crm_collect_tasks_list(false)
        : [];

    $rows = [];
    $today = wp_date('Y-m-d');
    $assignee_filter = array_values(array_unique(array_map(
        'intval',
        is_array($plan['assignee_user_ids'] ?? null) ? $plan['assignee_user_ids'] : []
    )));
    $assignee_filter = array_values(array_filter($assignee_filter, static fn (int $id): bool => $id > 0));

    $contact_filter = [];
    if ($assignee_filter === []) {
        $contact_filter = is_array($plan['contact_ids'] ?? null) ? $plan['contact_ids'] : [];
    }

    $task_mode = (string) ($plan['task_mode'] ?? 'open');

    if ($assignee_filter !== []) {
        $labels = [];
        foreach ($assignee_filter as $uid) {
            $user = get_userdata($uid);
            if ($user instanceof WP_User) {
                $labels[] = $user->display_name . ' (utilisateur id ' . $uid . ')';
            }
        }
        if ($labels !== []) {
            $rows[] = '### Tâches assignées à : ' . implode(' ; ', $labels);
            if ($task_mode === 'upcoming') {
                $rows[] = '- Filtre : ouvertes, échéance aujourd’hui ou future (pas de retard).';
            }
        }
    }

    $matched = 0;

    foreach ($tasks as $task) {
        if (!is_array($task)) {
            continue;
        }
        if (!empty($task['done']) || (string) ($task['status'] ?? '') === 'done') {
            continue;
        }

        $assignee_id = (int) ($task['assignee_id'] ?? 0);
        if ($assignee_filter !== [] && !in_array($assignee_id, $assignee_filter, true)) {
            continue;
        }

        if ($contact_filter !== []) {
            $cid = (int) ($task['contact_id'] ?? 0);
            if (!in_array($cid, $contact_filter, true)) {
                continue;
            }
        }

        $due = (string) ($task['due_date'] ?? '');
        $is_overdue = $due !== '' && $due < $today;
        if ($task_mode === 'overdue' && !$is_overdue) {
            continue;
        }
        if ($task_mode === 'upcoming' && $is_overdue) {
            continue;
        }

        $title = (string) ($task['title'] ?? '');
        if ($title === '') {
            continue;
        }

        $assignee_label = (string) ($task['assignee_name'] ?? $task['assignee_label'] ?? '—');

        $rows[] = sprintf(
            '- %s | échéance=%s%s | contact=%s (id %s) | assigné=%s',
            $title,
            $due !== '' ? $due : '—',
            $is_overdue ? ' (retard)' : '',
            (string) ($task['contact_name'] ?? '—'),
            (string) ($task['contact_id'] ?? '—'),
            $assignee_label !== '' ? $assignee_label : '—'
        );

        $matched++;
        if ($matched >= 100) {
            break;
        }
    }

    if ($assignee_filter !== [] && $matched === 0) {
        $rows[] = '- Aucune tâche ouverte'
            . ($task_mode === 'upcoming' ? ' à venir' : '')
            . ' assignée à cette personne dans vos données visibles (total : 0 — ce n’est pas une absence d’information système).';
    } elseif ($rows === []) {
        $rows[] = '- Aucune tâche ouverte ne correspond aux filtres.';
    }

    return $rows;
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_recent_contact_summary_rows(int $limit): array
{
    if ($limit <= 0 || !harmony_crm_current_user_can_view('contacts')) {
        return [];
    }

    $stages = harmony_crm_get_contact_pipeline_stages();
    $rows = [];
    $post_ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => ['publish', 'draft', 'private'],
        'posts_per_page'         => min(40, $limit + 10),
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'fields'                 => 'ids',
        'no_found_rows'          => true,
    ]);

    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !harmony_crm_contact_visible_for_data_scope((string) $post_id)) {
            continue;
        }
        $stage = (string) get_post_meta($post_id, '_harmony_stage', true);
        $rows[] = sprintf(
            '- id=%d | %s | étape=%s | %s',
            $post_id,
            get_the_title($post_id),
            $stages[$stage] ?? $stage,
            (string) get_post_meta($post_id, '_harmony_company', true)
        );
        if (count($rows) >= $limit) {
            break;
        }
    }

    return $rows;
}

/**
 * @param array<string, mixed> $plan
 */
function harmony_crm_assistant_resolve_project_catalog_limit(array $plan): int
{
    if (!in_array('projects', is_array($plan['domains'] ?? null) ? $plan['domains'] : [], true)) {
        return 0;
    }

    $limit = (int) ($plan['project_catalog_limit'] ?? 0);
    if ($limit <= 0) {
        $limit = (int) ($plan['recent_projects'] ?? 0);
    }
    if ($limit <= 0) {
        $limit = HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX;
    }

    return max(1, min(HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX, $limit));
}

/**
 * Liste les projets visibles (tri par dernière modification), avec total réel côté serveur.
 *
 * @param list<int> $contact_ids_filter
 *
 * @return list<string>
 */
function harmony_crm_assistant_project_catalog_rows(int $limit, array $contact_ids_filter = []): array
{
    if ($limit <= 0 || !harmony_crm_current_user_can_view('projects') || !defined('HARMONY_CRM_PROJECT_POST_TYPE')) {
        return [];
    }

    $limit = max(1, min(HARMONY_CRM_ASSISTANT_PROJECT_CATALOG_MAX, $limit));
    $contact_ids_filter = array_values(array_unique(array_filter(
        array_map('intval', $contact_ids_filter),
        static fn (int $id): bool => $id > 0
    )));

    $stages = harmony_crm_get_project_pipeline_stages();
    $post_ids = get_posts([
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'modified',
        'order'                  => 'DESC',
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ]);

    $rows = [];
    $total_visible = 0;
    foreach ($post_ids as $post_id) {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !harmony_crm_project_visible_for_data_scope((string) $post_id)) {
            continue;
        }
        if ($contact_ids_filter !== []) {
            $linked_contact = (int) get_post_meta($post_id, '_harmony_contact_id', true);
            if (!in_array($linked_contact, $contact_ids_filter, true)) {
                continue;
            }
        }
        $total_visible++;
        if (count($rows) >= $limit) {
            continue;
        }
        $stage = (string) get_post_meta($post_id, '_harmony_stage', true);
        $contact_id = (int) get_post_meta($post_id, '_harmony_contact_id', true);
        $organization_id = (int) get_post_meta($post_id, '_harmony_organization_id', true);
        $client = harmony_crm_project_client_display_name($contact_id, $organization_id, '');
        $modified = get_post_field('post_modified', $post_id);
        $modified_display = $modified ? harmony_crm_format_date_short((string) $modified) : '—';
        $rows[] = sprintf(
            '- id=%d | %s | étape=%s | client=%s | modif=%s',
            $post_id,
            get_the_title($post_id),
            $stages[$stage] ?? $stage,
            $client !== '' ? $client : '—',
            $modified_display
        );
    }

    if ($total_visible === 0) {
        return ['- Aucun projet visible dans ce périmètre.'];
    }

    $scope_label = $contact_ids_filter !== [] ? ' (filtré par contact(s) client)' : '';
    $header = sprintf(
        '- Total projets visibles%s : %d',
        $scope_label,
        $total_visible
    );
    if ($total_visible > count($rows)) {
        $header .= sprintf(' — liste : %d plus récents (limite assistant %d)', count($rows), $limit);
    }

    return array_merge([$header], $rows);
}

/**
 * @return list<string>
 */
function harmony_crm_assistant_recent_project_summary_rows(int $limit): array
{
    return harmony_crm_assistant_project_catalog_rows($limit, []);
}

/**
 * @param array{
 *     domains: list<string>,
 *     contact_ids: list<int>,
 *     project_ids: list<int>,
 *     contact_search: list<string>,
 *     project_search: list<string>,
 *     finance_mode: string,
 *     task_mode: string,
 *     recent_contacts: int,
 *     recent_projects: int,
 *     source: string
 * } $plan
 */
function harmony_crm_assistant_build_data_context_for_plan(array $plan, string $message, array $history = []): string
{
    $plan = harmony_crm_assistant_apply_task_assignee_to_plan($plan, $message, $history);
    $plan = harmony_crm_assistant_apply_finance_month_to_plan($plan, $message, $history);
    $plan = harmony_crm_assistant_finalize_assistant_plan($plan);

    $month_hint = (string) ($plan['finance_month'] ?? '');
    $assignee_hint = is_array($plan['assignee_user_ids'] ?? null) ? $plan['assignee_user_ids'] : [];
    $lines = [
        '# Données Harmony CRM (extrait ciblé selon la question)',
        'Date : ' . wp_date('Y-m-d H:i'),
        'Stratégie : ' . $plan['source'] . ' | domaines=' . implode(', ', $plan['domains'])
            . ($month_hint !== '' ? ' | mois_facturation=' . $month_hint : '')
            . ($assignee_hint !== [] ? ' | assignee_user_ids=' . implode(',', array_map('intval', $assignee_hint)) : ''),
        '',
    ];

    $overview = harmony_crm_assistant_build_overview_lines();
    if ($overview !== []) {
        array_push($lines, ...$overview);
    }

    $contact_ids = $plan['contact_ids'];
    $project_ids = $plan['project_ids'];

    $search_terms = $plan['contact_search'];
    if ($search_terms === []) {
        $search_terms = harmony_crm_assistant_extract_search_terms($message);
    }

    $assignee_user_ids = is_array($plan['assignee_user_ids'] ?? null) ? $plan['assignee_user_ids'] : [];
    $task_assignee_focus = $assignee_user_ids !== [];

    if (in_array('contacts', $plan['domains'], true) && !$task_assignee_focus) {
        if ($contact_ids === [] && $search_terms !== []) {
            $contact_ids = harmony_crm_assistant_resolve_contact_ids_from_search($search_terms, 10, $history);
        }
        if ($contact_ids === []) {
            foreach (harmony_crm_assistant_extract_email_addresses($message) as $email) {
                foreach (harmony_crm_assistant_lookup_contact_ids_by_email($email, 2) as $found_id) {
                    $contact_ids[] = $found_id;
                }
            }
        }
        if ($contact_ids === [] && preg_match('/\b(son|sa|ses|leur|lui|elle|ce client|cette cliente)\b/ui', $message)) {
            $contact_ids = harmony_crm_assistant_resolve_contact_ids_from_search([], 6, $history);
        }
    }

    $contact_ids = array_values(array_unique(array_filter(array_map('intval', $contact_ids), static fn (int $id): bool => $id > 0)));

    if ($contact_ids !== []) {
        $plan = harmony_crm_assistant_enrich_plan_for_client_contacts($plan, $contact_ids);
        $contact_ids = $plan['contact_ids'];
        $project_ids = array_values(array_unique(array_merge($project_ids, $plan['project_ids'])));
    }

    if (in_array('projects', $plan['domains'], true) && $project_ids === []) {
        $project_terms = $plan['project_search'] !== [] ? $plan['project_search'] : $search_terms;
        if ($project_terms !== []) {
            $project_ids = harmony_crm_assistant_resolve_project_ids_from_search($project_terms, 10);
        }
    }

    $contact_ids = array_slice(array_values(array_unique($contact_ids)), 0, 10);
    $project_ids = array_slice(array_values(array_unique($project_ids)), 0, 12);

    $plan['contact_ids'] = $contact_ids;
    $plan['project_ids'] = $project_ids;

    if (in_array('contacts', $plan['domains'], true) && function_exists('harmony_crm_get_contact_detail')) {
        $detail_blocks = [];
        foreach ($contact_ids as $contact_id) {
            $detail = harmony_crm_get_contact_detail((string) $contact_id);
            if (!is_array($detail)) {
                continue;
            }
            $detail_blocks[] = implode("\n", harmony_crm_assistant_serialize_contact_detail($detail));
        }
        if ($detail_blocks !== []) {
            harmony_crm_assistant_append_section($lines, 'Fiches contacts (détail)', $detail_blocks);
        }

        if ($plan['recent_contacts'] > 0 && $contact_ids === []) {
            harmony_crm_assistant_append_section(
                $lines,
                'Contacts récents (aperçu)',
                harmony_crm_assistant_recent_contact_summary_rows($plan['recent_contacts'])
            );
        }
    }

    if (in_array('projects', $plan['domains'], true) && function_exists('harmony_crm_get_project_detail')) {
        $catalog_limit = harmony_crm_assistant_resolve_project_catalog_limit($plan);
        $catalog_contact_filter = is_array($plan['project_catalog_contact_ids'] ?? null)
            ? $plan['project_catalog_contact_ids']
            : [];
        if ($catalog_limit > 0) {
            harmony_crm_assistant_append_section(
                $lines,
                'Inventaire projets (liste visible CRM)',
                harmony_crm_assistant_project_catalog_rows($catalog_limit, $catalog_contact_filter)
            );
        }

        $detail_blocks = [];
        foreach ($project_ids as $project_id) {
            $detail = harmony_crm_get_project_detail((string) $project_id);
            if (!is_array($detail)) {
                continue;
            }
            $detail_blocks[] = implode("\n", harmony_crm_assistant_serialize_project_detail($detail));
        }
        if ($detail_blocks !== []) {
            harmony_crm_assistant_append_section($lines, 'Fiches projets (détail)', $detail_blocks);
        }
    }

    if (in_array('finances', $plan['domains'], true) || $plan['finance_month'] !== '') {
        if ($plan['finance_month'] !== '' && !in_array('finances', $plan['domains'], true)) {
            $plan['domains'][] = 'finances';
        }
        $plan['finance_mode'] = harmony_crm_assistant_normalize_finance_mode((string) ($plan['finance_mode'] ?? 'all'));
        $finance_block = harmony_crm_assistant_fetch_finance_rows($plan);
        if ($finance_block !== []) {
            harmony_crm_assistant_append_section($lines, 'Trésorerie', $finance_block);
        }
    }

    if (in_array('tasks', $plan['domains'], true)) {
        harmony_crm_assistant_append_section($lines, 'Tâches (liste détaillée)', harmony_crm_assistant_fetch_task_rows($plan));
    }

    $text = implode("\n", $lines);
    if (strlen($text) > HARMONY_CRM_ASSISTANT_CONTEXT_MAX_CHARS) {
        $text = substr($text, 0, HARMONY_CRM_ASSISTANT_CONTEXT_MAX_CHARS) . "\n…(extrait tronqué)";
    }

    return $text;
}

function harmony_crm_assistant_system_prompt(): string
{
    return <<<'PROMPT'
Tu es l’assistant Harmony CRM, intégré à l’application de gestion commerciale.
Tu réponds en français, de façon claire et concise (listes à puces quand utile).

Règles :
- Tu t’appuies UNIQUEMENT sur le bloc « Données CRM » fourni dans le message utilisateur pour les chiffres, noms, statuts et dates.
- Ces données ont été récupérées par le serveur WordPress : vue d’ensemble (tableau de bord), contacts, projets, tâches, trésorerie — dans la limite de vos droits et du périmètre visible (pas l’historique des e-mails importés dans la mbox).
- La section « Vue d’ensemble CRM » et les listes détaillées complètent les fiches ciblées : utilise-les pour les questions globales.
- Pour les projets, la section « Inventaire projets » liste jusqu’à 150 projets visibles avec un **total** en tête : cite ce total pour « combien de projets » et détaille à partir de cette liste.
- Si une information n’est pas dans ces données, dis-le honnêtement et indique où la trouver dans l’app (Contacts, Projets, Tâches, Trésorerie).
- La section « Chiffres calculés par le serveur » contient des totaux fiables (y compris **0 €** s’il n’y a aucune facture sur le mois demandé) : tu dois les citer, ne jamais répondre « je n’ai pas l’information » lorsque ces lignes sont présentes.
- Les tâches sont rattachées aux **fiches contacts** mais **assignées à des utilisateurs** du CRM (colonne assigné) : pour « les tâches de Prénom Nom » quand c’est un utilisateur, utilise la section Tâches filtrée par assigné, pas la fiche contact.
- Si une section Tâches liste explicitement des lignes ou indique **0 tâche**, réponds avec ce contenu au lieu de renvoyer vers l’application seule.
- Ne invente jamais de contact, projet, montant ou référence.
- Tu peux faire des synthèses, comparaisons, priorités et suggestions basées sur les données visibles.
- Pas de markdown complexe : texte simple, **gras** occasionnel, listes avec tirets.
PROMPT;
}

/**
 * @param array<int, array{role: string, content: string}> $history
 */
function harmony_crm_assistant_chat_completion(string $user_message, array $history): ?string
{
    $api_key = harmony_crm_openai_api_key();
    if ($api_key === '') {
        return null;
    }

    $plan = harmony_crm_assistant_resolve_plan($user_message, $history);
    $context = harmony_crm_assistant_build_data_context_for_plan($plan, $user_message, $history);

    $user_block = "=== Données CRM (réponse serveur ciblée) ===\n" . $context . "\n\n=== Question ===\n" . $user_message;

    $messages = [
        ['role' => 'system', 'content' => harmony_crm_assistant_system_prompt()],
    ];

    foreach ($history as $item) {
        $messages[] = $item;
    }

    $messages[] = ['role' => 'user', 'content' => $user_block];

    $body = [
        'model'       => harmony_crm_assistant_model(),
        'temperature' => 0.35,
        'messages'    => $messages,
    ];

    $response = wp_remote_post(
        'https://api.openai.com/v1/chat/completions',
        [
            'timeout' => 90,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type'  => 'application/json',
            ],
            'body'    => wp_json_encode($body),
        ]
    );

    if (is_wp_error($response)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        return null;
    }

    $raw = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($raw)) {
        return null;
    }

    $content = trim((string) ($raw['choices'][0]['message']['content'] ?? ''));

    return $content !== '' ? $content : null;
}

function harmony_crm_ajax_assistant_chat(): void
{
    harmony_crm_assert_assistant_ajax_request();

    $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash((string) $_POST['message'])) : '';
    $message = trim($message);
    if ($message === '') {
        wp_send_json_error(['message' => __('Message vide.', 'default')], 400);
    }
    if (strlen($message) > 4000) {
        $message = substr($message, 0, 4000);
    }

    $history = harmony_crm_assistant_decode_history_from_request();
    $reply = harmony_crm_assistant_chat_completion($message, $history);

    if ($reply === null) {
        wp_send_json_error([
            'message' => __('L’assistant n’a pas pu répondre. Vérifiez la clé OpenAI ou réessayez.', 'default'),
        ], 502);
    }

    wp_send_json_success(['reply' => $reply]);
}
add_action('wp_ajax_harmony_crm_assistant_chat', 'harmony_crm_ajax_assistant_chat');

function harmony_crm_assistant_widget_permissions(): array
{
    return [
        'contacts'      => function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('contacts'),
        'projects'      => function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('projects'),
        'tasks'         => function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('tasks'),
        'finances'      => function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('finances'),
        'organisations' => function_exists('harmony_crm_current_user_can_view') && harmony_crm_current_user_can_view('organisations'),
    ];
}