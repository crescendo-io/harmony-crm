<?php

declare(strict_types=1);

const HARMONY_CRM_PROJECT_CUSTOM_FIELDS_OPTION = 'harmony_crm_project_custom_fields';
const HARMONY_CRM_ATTACHMENT_PROJECT_META = '_harmony_crm_project_id';

/**
 * @return array<string, string>
 */
function harmony_crm_project_custom_field_tabs(): array
{
    $tabs = [
        'overview'       => __('Synthèse', 'default'),
        'identity'       => __('Détails', 'default'),
        'project_detail' => __('Informations projet', 'default'),
        'notes'          => __('Notes', 'default'),
        'finances'       => __('Devis & factures', 'default'),
    ];

    if (
        function_exists('harmony_crm_current_user_can_view')
        && !harmony_crm_current_user_can_view('finances')
    ) {
        unset($tabs['finances']);
    }

    return $tabs;
}

/**
 * @return array<int, array{
 *     id: string,
 *     label: string,
 *     tab: string,
 *     type: string,
 *     options: array<int, array{value: string, label: string}>,
 *     full_width: bool
 * }>
 */
function harmony_crm_get_project_custom_field_defs(): array
{
    $raw = get_option(HARMONY_CRM_PROJECT_CUSTOM_FIELDS_OPTION, []);
    if (!is_array($raw)) {
        return [];
    }

    $defs = [];
    $tabs = harmony_crm_project_custom_field_tabs();
    $types = harmony_crm_contact_custom_field_types();

    foreach ($raw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $normalized = harmony_crm_normalize_custom_field_def($item, $tabs, $types);
        if ($normalized !== null) {
            $defs[] = $normalized;
        }
    }

    return $defs;
}

/**
 * @param array<int, array<string, mixed>> $defs
 */
function harmony_crm_save_project_custom_field_defs(array $defs): bool
{
    return update_option(HARMONY_CRM_PROJECT_CUSTOM_FIELDS_OPTION, $defs, false);
}

/**
 * @return array<string, mixed>|null
 */
function harmony_crm_get_project_custom_field_def_by_id(string $field_id): ?array
{
    $field_id = sanitize_key($field_id);
    if ($field_id === '') {
        return null;
    }

    foreach (harmony_crm_get_project_custom_field_defs() as $def) {
        if ($def['id'] === $field_id) {
            return $def;
        }
    }

    return null;
}

/**
 * @return array<string, string>
 */
function harmony_crm_read_project_post_custom_field_values(int $post_id): array
{
    return harmony_crm_read_post_custom_field_values($post_id, harmony_crm_get_project_custom_field_defs());
}

/**
 * @param array<string, string> $working
 */
function harmony_crm_write_project_post_custom_field_values(int $post_id, array $working): void
{
    harmony_crm_write_post_custom_field_values($post_id, $working, harmony_crm_get_project_custom_field_defs());
}

/**
 * @param array<string, string> $sanitized
 */
function harmony_crm_sync_custom_field_documents_for_project(int $project_id, array $sanitized): void
{
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return;
    }

    $defs_by_id = [];
    foreach (harmony_crm_get_project_custom_field_defs() as $def) {
        $defs_by_id[$def['id']] = $def;
    }

    foreach ($sanitized as $field_id => $stored) {
        $id = sanitize_key((string) $field_id);
        if ($id === '' || $stored === '') {
            continue;
        }
        $def = $defs_by_id[$id] ?? null;
        if ($def === null || ($def['type'] ?? '') !== 'document') {
            continue;
        }

        $attachment_id = harmony_crm_document_attachment_id_from_storage($stored);
        if ($attachment_id <= 0) {
            continue;
        }

        wp_update_post([
            'ID'          => $attachment_id,
            'post_parent' => $project_id,
        ]);

        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_PROJECT_META, $project_id);
        update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, $id);
    }
}

function harmony_crm_persist_project_custom_field_document_upload(
    int $project_id,
    string $field_id,
    int $attachment_id,
    string $encoded
): void {
    $field_id = sanitize_key($field_id);
    if ($project_id <= 0 || $field_id === '' || $attachment_id <= 0 || $encoded === '') {
        return;
    }

    if (get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return;
    }

    harmony_crm_set_contact_document_field_attachment($project_id, $field_id, $attachment_id);
    harmony_crm_write_project_post_custom_field_values($project_id, [$field_id => $encoded]);

    update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_PROJECT_META, $project_id);
    update_post_meta($attachment_id, HARMONY_CRM_ATTACHMENT_CUSTOM_FIELD_META, $field_id);
}

function harmony_crm_persist_project_custom_fields_from_request(string $project_id_raw): void
{
    if (!isset($_POST['custom_fields']) || trim($project_id_raw) === '') {
        return;
    }

    $incoming = harmony_crm_decode_custom_fields_request();
    if ($incoming === null) {
        return;
    }

    $touched = harmony_crm_decode_custom_fields_touched_request();

    $post_id = (int) $project_id_raw;
    if ($post_id <= 0 || get_post_type($post_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return;
    }

    $existing = harmony_crm_read_project_post_custom_field_values($post_id);
    harmony_crm_write_project_post_custom_field_values(
        $post_id,
        harmony_crm_merge_incoming_custom_field_values($existing, $incoming, $touched)
    );
}

/**
 * @param array<string, mixed> $formatted
 * @param array<string, mixed> $project
 * @return array<string, mixed>
 */
function harmony_crm_append_custom_fields_to_project_detail(array $formatted, array $project): array
{
    $project_id_raw = isset($formatted['id']) ? (string) $formatted['id'] : (isset($project['id']) ? (string) $project['id'] : '');
    $post_id = (int) $project_id_raw;

    if ($post_id <= 0) {
        $formatted['custom_fields'] = [];

        return $formatted;
    }

    $values = harmony_crm_read_project_post_custom_field_values($post_id);

    foreach (harmony_crm_get_project_custom_field_defs() as $def) {
        if (($def['type'] ?? '') !== 'document') {
            continue;
        }
        $field_id = $def['id'];
        if (!isset($values[$field_id]) || $values[$field_id] === '') {
            continue;
        }
        $normalized = harmony_crm_normalize_document_custom_field_value($values[$field_id]);
        if ($normalized !== '') {
            $values[$field_id] = $normalized;
        }
    }

    if (get_post_type($post_id) === HARMONY_CRM_PROJECT_POST_TYPE) {
        harmony_crm_sync_custom_field_documents_for_project($post_id, $values);
    }

    $formatted['custom_fields'] = $values;

    return $formatted;
}

function harmony_crm_assert_project_custom_field_ajax_request(): void
{
    harmony_crm_assert_project_pipeline_write_ajax_request();
}

function harmony_crm_ajax_get_project_custom_field_defs(): void
{
    harmony_crm_assert_project_pipeline_ajax_request();

    wp_send_json_success([
        'custom_field_defs' => harmony_crm_get_project_custom_field_defs(),
        'can_manage'        => current_user_can('manage_options'),
    ]);
}
add_action('wp_ajax_harmony_get_project_custom_field_defs', 'harmony_crm_ajax_get_project_custom_field_defs');

function harmony_crm_ajax_upload_project_custom_field_file(): void
{
    harmony_crm_assert_project_custom_field_ajax_request();

    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if (!function_exists('wp_generate_attachment_metadata')) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    if (!function_exists('media_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
    }

    $project_id = isset($_POST['project_id']) ? (int) sanitize_text_field(wp_unslash((string) $_POST['project_id'])) : 0;
    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';

    if ($field_id === '' || $project_id <= 0) {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    if (get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }

    if (!current_user_can('edit_post', $project_id)) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }

    $def = harmony_crm_get_project_custom_field_def_by_id($field_id);
    if ($def === null || ($def['type'] ?? '') !== 'document') {
        wp_send_json_error(['message' => __('Champ document introuvable.', 'default')], 400);
    }

    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        wp_send_json_error(['message' => __('Aucun fichier envoyé.', 'default')], 400);
    }

    $mimes = harmony_crm_get_custom_field_document_mimes();
    $upload = wp_handle_upload(
        $_FILES['file'],
        [
            'test_form' => false,
            'mimes'     => $mimes,
        ]
    );

    if (isset($upload['error'])) {
        wp_send_json_error(['message' => (string) $upload['error']], 400);
    }

    $file_path = (string) ($upload['file'] ?? '');
    $file_url = (string) ($upload['url'] ?? '');
    $file_type = (string) ($upload['type'] ?? '');

    if ($file_path === '' || $file_url === '') {
        wp_send_json_error(['message' => __('Téléversement impossible.', 'default')], 500);
    }

    $attachment_id = wp_insert_attachment([
        'post_mime_type' => $file_type,
        'post_title'     => preg_replace('/\.[^.]+$/', '', basename($file_path)) ?: basename($file_path),
        'post_content'   => '',
        'post_status'    => 'inherit',
        'post_parent'    => $project_id,
    ], $file_path, $project_id);

    if (is_wp_error($attachment_id) || $attachment_id === 0) {
        wp_send_json_error(['message' => __('Impossible d’enregistrer le fichier.', 'default')], 500);
    }

    $metadata = wp_generate_attachment_metadata($attachment_id, $file_path);
    if (is_array($metadata)) {
        wp_update_attachment_metadata($attachment_id, $metadata);
    }

    $encoded = harmony_crm_encode_document_custom_field_value($attachment_id);
    if ($encoded === '') {
        $encoded = (string) wp_json_encode([
            'id'   => $attachment_id,
            'url'  => $file_url,
            'name' => basename($file_path),
            'mime' => $file_type,
        ], JSON_UNESCAPED_UNICODE);
    }

    harmony_crm_persist_project_custom_field_document_upload($project_id, $field_id, $attachment_id, $encoded);

    if (function_exists('harmony_crm_bump_project_board_revision')) {
        harmony_crm_bump_project_board_revision();
    }

    wp_send_json_success([
        'value'                  => $encoded,
        'file'                   => json_decode($encoded, true),
        'project_custom_fields'  => harmony_crm_read_project_post_custom_field_values($project_id),
    ]);
}
add_action('wp_ajax_harmony_upload_project_custom_field_file', 'harmony_crm_ajax_upload_project_custom_field_file');

function harmony_crm_ajax_save_project_custom_field_def(): void
{
    harmony_crm_assert_custom_fields_admin_ajax();

    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';
    $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash((string) $_POST['label'])) : '';
    $tab = isset($_POST['tab']) ? sanitize_key(wp_unslash((string) $_POST['tab'])) : '';
    $type = isset($_POST['type']) ? sanitize_key(wp_unslash((string) $_POST['type'])) : 'text';
    $full_width = isset($_POST['full_width']) && (string) wp_unslash((string) $_POST['full_width']) === '1';
    $options_raw = isset($_POST['options']) ? sanitize_textarea_field(wp_unslash((string) $_POST['options'])) : '';

    $label = trim($label);
    if ($label === '') {
        wp_send_json_error(['message' => __('Le libellé est obligatoire.', 'default')], 400);
    }

    $tabs = harmony_crm_project_custom_field_tabs();
    if (!isset($tabs[$tab])) {
        wp_send_json_error(['message' => __('Onglet invalide.', 'default')], 400);
    }

    $types = harmony_crm_contact_custom_field_types();
    if (!isset($types[$type])) {
        $type = 'text';
    }

    $options = [];
    if ($type === 'select') {
        $lines = preg_split('/\r\n|\r|\n/', $options_raw) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_contains($line, '|')) {
                [$opt_value, $opt_label] = array_map('trim', explode('|', $line, 2));
            } else {
                $opt_value = sanitize_title($line);
                $opt_label = $line;
            }
            $opt_value = sanitize_key($opt_value);
            $opt_label = sanitize_text_field($opt_label);
            if ($opt_value === '' || $opt_label === '') {
                continue;
            }
            $options[] = ['value' => $opt_value, 'label' => $opt_label];
        }
        if ($options === []) {
            wp_send_json_error(['message' => __('Ajoutez au moins une option à la liste.', 'default')], 400);
        }
    }

    $defs = harmony_crm_get_project_custom_field_defs();
    $ids = array_map(static fn(array $def): string => $def['id'], $defs);

    $is_new = $field_id === '';
    if ($is_new) {
        $field_id = harmony_crm_make_unique_custom_field_id($label, $ids);
    } elseif (!in_array($field_id, $ids, true)) {
        wp_send_json_error(['message' => __('Champ introuvable.', 'default')], 404);
    }

    $next = [
        'id'         => $field_id,
        'label'      => $label,
        'tab'        => $tab,
        'type'       => $type,
        'options'    => $options,
        'full_width' => $full_width,
    ];

    $normalized = harmony_crm_normalize_custom_field_def($next, $tabs, $types);
    if ($normalized === null) {
        wp_send_json_error(['message' => __('Définition invalide.', 'default')], 400);
    }

    $replaced = false;
    foreach ($defs as $index => $def) {
        if ($def['id'] === $field_id) {
            $defs[$index] = $normalized;
            $replaced = true;
            break;
        }
    }
    if (!$replaced) {
        $defs[] = $normalized;
    }

    harmony_crm_save_project_custom_field_defs($defs);

    wp_send_json_success([
        'custom_field_defs' => harmony_crm_get_project_custom_field_defs(),
        'field'             => $normalized,
    ]);
}
add_action('wp_ajax_harmony_save_project_custom_field_def', 'harmony_crm_ajax_save_project_custom_field_def');

function harmony_crm_ajax_delete_project_custom_field_def(): void
{
    harmony_crm_assert_custom_fields_admin_ajax();

    $field_id = isset($_POST['field_id']) ? sanitize_key(wp_unslash((string) $_POST['field_id'])) : '';
    if ($field_id === '') {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }

    $defs = harmony_crm_get_project_custom_field_defs();
    $before = count($defs);
    $defs = array_values(array_filter(
        $defs,
        static fn(array $def): bool => $def['id'] !== $field_id
    ));

    if (count($defs) === $before) {
        wp_send_json_error(['message' => __('Champ introuvable.', 'default')], 404);
    }

    harmony_crm_save_project_custom_field_defs($defs);

    wp_send_json_success([
        'custom_field_defs' => $defs,
    ]);
}
add_action('wp_ajax_harmony_delete_project_custom_field_def', 'harmony_crm_ajax_delete_project_custom_field_def');

/**
 * @return array<int, string>
 */
function harmony_crm_seed_project_custom_field_label_pool(): array
{
    return [
        'Référence interne',
        'Code affaire',
        'Chef de projet',
        'Équipe assignée',
        'Date de kick-off',
        'Date de livraison cible',
        'Date de clôture réelle',
        'Jalon actuel',
        'Avancement (%)',
        'Charge vendue (jours)',
        'Charge consommée (jours)',
        'Budget initial HT',
        'Marge prévisionnelle',
        'Type de prestation',
        'Méthodologie',
        'Niveau de risque',
        'Priorité métier',
        'Contrat signé',
        'Bon de commande',
        'Numéro de commande client',
        'Contact facturation',
        'Adresse de facturation',
        'Modalité de paiement',
        'Délai de paiement (jours)',
        'TVA applicable',
        'Centre de coût',
        'Lien dossier partagé',
        'URL environnement de recette',
        'URL environnement de prod',
        'Stack technique',
        'Hébergement',
        'Maintenance incluse',
        'SLA accordé',
        'Recettage validé',
        'Date de mise en production',
        'Commentaire commercial',
        'Origine du lead',
        'Secteur d’activité',
        'Périmètre fonctionnel',
        'Hors périmètre',
    ];
}

/**
 * Insère des définitions de champs personnalisés projet (option WordPress).
 *
 * @return int Nombre de champs ajoutés
 */
function harmony_crm_seed_project_custom_fields(int $count = 40, bool $replace = false): int
{
    $count = max(0, $count);
    if ($count === 0) {
        return 0;
    }

    $tabs = array_keys(harmony_crm_project_custom_field_tabs());
    if ($tabs === []) {
        $tabs = ['overview', 'identity', 'project_detail', 'notes'];
    }

    $type_defs = harmony_crm_contact_custom_field_types();
    $tab_defs = harmony_crm_project_custom_field_tabs();
    $labels = harmony_crm_seed_project_custom_field_label_pool();

    $raw = $replace ? [] : get_option(HARMONY_CRM_PROJECT_CUSTOM_FIELDS_OPTION, []);
    if (!is_array($raw)) {
        $raw = [];
    }

    $existing_ids = [];
    foreach ($raw as $item) {
        if (is_array($item) && isset($item['id'])) {
            $existing_ids[] = sanitize_key((string) $item['id']);
        }
    }

    $added = 0;
    for ($index = 0; $index < $count; $index++) {
        $label = $labels[$index] ?? sprintf(__('Champ projet %d', 'default'), $index + 1);
        $tab = $tabs[$index % count($tabs)];
        $type_cycle = ['text', 'text', 'number', 'date', 'url', 'textarea', 'select', 'text'];
        $type = $type_cycle[$index % count($type_cycle)];

        $field_id = harmony_crm_make_unique_custom_field_id($label, $existing_ids);
        $existing_ids[] = $field_id;

        $options = [];
        if ($type === 'select') {
            $options = [
                ['value' => 'faible', 'label' => __('Faible', 'default')],
                ['value' => 'moyen', 'label' => __('Moyen', 'default')],
                ['value' => 'eleve', 'label' => __('Élevé', 'default')],
            ];
        }

        $candidate = [
            'id'         => $field_id,
            'label'      => $label,
            'tab'        => $tab,
            'type'       => $type,
            'options'    => $options,
            'full_width' => $type === 'textarea' || ($index % 5 === 4),
        ];

        $normalized = harmony_crm_normalize_custom_field_def($candidate, $tab_defs, $type_defs);
        if ($normalized === null) {
            continue;
        }

        $raw[] = $normalized;
        $added++;
    }

    harmony_crm_save_project_custom_field_defs($raw);

    return $added;
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    \WP_CLI::add_command('harmony seed-project-custom-fields', static function (array $args, array $assoc_args): void {
        $count = isset($assoc_args['count']) ? max(0, (int) $assoc_args['count']) : 40;
        $replace = isset($assoc_args['replace']);

        $before = count(harmony_crm_get_project_custom_field_defs());
        $added = harmony_crm_seed_project_custom_fields($count, $replace);
        $after = count(harmony_crm_get_project_custom_field_defs());

        if ($replace) {
            \WP_CLI::success(sprintf('%d champ(s) projet en base (remplacement, %d ajouté(s) sur %d demandé(s)).', $after, $added, $count));
        } else {
            \WP_CLI::success(sprintf('%d champ(s) ajouté(s) (%d → %d au total).', $added, $before, $after));
        }
    });
}