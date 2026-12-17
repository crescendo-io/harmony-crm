<?php

declare(strict_types=1);

const HARMONY_CRM_QUOTE_POST_TYPE = 'harmony_crm_quote';
const HARMONY_CRM_INVOICE_POST_TYPE = 'harmony_crm_invoice';
const HARMONY_CRM_FINANCE_HISTORY_META = '_harmony_finance_history';
const HARMONY_CRM_FINANCE_PDF_META = '_harmony_finance_pdf';
const HARMONY_CRM_FINANCE_PAYMENTS_META = '_harmony_finance_payments';
const HARMONY_CRM_FINANCE_DEMO_SEED_META = '_harmony_finance_demo_seed';
const HARMONY_CRM_FINANCE_MAX_PDF_BYTES = 15728640; // 15 Mo

require_once __DIR__ . '/crm-finances-pdf-parse.php';

function harmony_crm_finance_storage_dir(): string
{
    $upload = wp_upload_dir();
    $dir = trailingslashit((string) ($upload['basedir'] ?? '')) . 'harmony-crm-private/finances';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
        if (!file_exists($dir . '/index.php')) {
            file_put_contents($dir . '/index.php', "<?php\n// Silence is golden.\n");
        }
        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n");
        }
    }

    return $dir;
}

function harmony_crm_finance_assert_view_ajax(): void
{
    check_ajax_referer('harmony_crm_contacts', 'nonce');
    if (!is_user_logged_in() || !harmony_crm_current_user_can_view('finances')) {
        wp_send_json_error(['message' => __('Non autorisé.', 'default')], 403);
    }
}

function harmony_crm_finance_assert_write_ajax(): void
{
    harmony_crm_finance_assert_view_ajax();
    if (!harmony_crm_current_user_can_edit_crm()) {
        wp_send_json_error(['message' => __('Droits en lecture seule.', 'default')], 403);
    }
}

function harmony_crm_finance_parse_money_to_cents(string $raw): int
{
    $raw = trim(str_replace(["\xc2\xa0", ' ', '€', 'EUR'], '', $raw));
    $raw = str_replace(',', '.', $raw);
    if ($raw === '' || !is_numeric($raw)) {
        return 0;
    }

    $parts = explode('.', $raw);
    $whole = (int) preg_replace('/\D/', '', $parts[0]);
    $frac = isset($parts[1]) ? substr(preg_replace('/\D/', '', $parts[1]) . '00', 0, 2) : '00';

    return ($whole * 100) + (int) $frac;
}

function harmony_crm_finance_format_cents(int $cents, bool $with_currency = true): string
{
    $negative = $cents < 0;
    $cents = abs($cents);
    $euros = intdiv($cents, 100);
    $rem = $cents % 100;
    $formatted = number_format($euros, 0, ',', ' ') . ',' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    if ($negative) {
        $formatted = '-' . $formatted;
    }

    return $with_currency ? $formatted . ' €' : $formatted;
}

function harmony_crm_finance_normalize_date(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return $raw;
    }
    $ts = strtotime($raw);

    return $ts ? gmdate('Y-m-d', $ts) : '';
}

function harmony_crm_finance_quote_statuses(): array
{
    return [
        'draft'    => __('Brouillon', 'default'),
        'sent'     => __('Envoyé', 'default'),
        'accepted' => __('Accepté', 'default'),
        'refused'  => __('Refusé', 'default'),
        'expired'  => __('Expiré', 'default'),
    ];
}

function harmony_crm_finance_append_history(int $post_id, string $action, array $context = []): void
{
    $history = get_post_meta($post_id, HARMONY_CRM_FINANCE_HISTORY_META, true);
    if (!is_array($history)) {
        $history = [];
    }
    $history[] = [
        'at'      => gmdate('c'),
        'user_id' => get_current_user_id(),
        'action'  => $action,
        'context' => $context,
    ];
    update_post_meta($post_id, HARMONY_CRM_FINANCE_HISTORY_META, array_slice($history, -80));
}

function harmony_crm_finance_validate_contact_org(int $contact_id, int $organization_id): bool
{
    if ($contact_id <= 0 && $organization_id <= 0) {
        return true;
    }
    if ($contact_id > 0) {
        if (get_post_type($contact_id) !== HARMONY_CRM_CONTACT_POST_TYPE) {
            return false;
        }
        if (!harmony_crm_contact_visible_for_data_scope((string) $contact_id)) {
            return false;
        }
    }
    if ($organization_id > 0 && get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        return false;
    }
    if ($contact_id > 0 && $organization_id > 0) {
        $linked = (int) get_post_meta($contact_id, '_harmony_organization_id', true);
        $company = trim((string) get_post_meta($contact_id, '_harmony_company', true));
        $org_name = get_the_title($organization_id);
        if ($linked > 0 && $linked !== $organization_id && $company !== '' && strcasecmp($company, $org_name) !== 0) {
            return false;
        }
    }

    return true;
}

function harmony_crm_finance_document_visible(int $post_id): bool
{
    if ($post_id <= 0) {
        return false;
    }
    $type = get_post_type($post_id);
    if (!in_array($type, [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE], true)) {
        return false;
    }
    $contact_id = (int) get_post_meta($post_id, '_harmony_contact_id', true);
    if ($contact_id > 0) {
        return harmony_crm_contact_visible_for_data_scope((string) $contact_id);
    }

    return true;
}

function harmony_crm_finance_invoice_payments(int $invoice_id): array
{
    $raw = get_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, true);
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $out[] = [
            'id'            => (string) ($row['id'] ?? ''),
            'received_date' => (string) ($row['received_date'] ?? ''),
            'amount_cents'  => (int) ($row['amount_cents'] ?? 0),
            'method'        => (string) ($row['method'] ?? ''),
            'reference'     => (string) ($row['reference'] ?? ''),
            'created_at'    => (string) ($row['created_at'] ?? ''),
        ];
    }

    return $out;
}

function harmony_crm_finance_invoice_paid_cents(int $invoice_id): int
{
    $sum = 0;
    foreach (harmony_crm_finance_invoice_payments($invoice_id) as $payment) {
        $sum += (int) ($payment['amount_cents'] ?? 0);
    }

    return max(0, $sum);
}

function harmony_crm_finance_invoice_balance_cents(int $invoice_id): int
{
    $ttc = (int) get_post_meta($invoice_id, '_harmony_amount_ttc_cents', true);
    $paid = harmony_crm_finance_invoice_paid_cents($invoice_id);

    return max(0, $ttc - $paid);
}

function harmony_crm_finance_invoice_payment_state_label(string $state): string
{
    $labels = [
        'paid'    => __('Payée', 'default'),
        'partial' => __('Partiellement payée', 'default'),
        'unpaid'  => __('À payer', 'default'),
    ];

    return $labels[$state] ?? $labels['unpaid'];
}

function harmony_crm_finance_invoice_payment_state(int $invoice_id): string
{
    $ttc = (int) get_post_meta($invoice_id, '_harmony_amount_ttc_cents', true);
    $paid = harmony_crm_finance_invoice_paid_cents($invoice_id);
    if ($ttc <= 0 && $paid <= 0) {
        return 'unpaid';
    }
    if ($paid <= 0) {
        return 'unpaid';
    }
    if ($paid >= $ttc) {
        return 'paid';
    }

    return 'partial';
}

function harmony_crm_finance_invoice_overdue(int $invoice_id): bool
{
    if (harmony_crm_finance_invoice_balance_cents($invoice_id) <= 0) {
        return false;
    }
    $due = (string) get_post_meta($invoice_id, '_harmony_due_date', true);
    if ($due === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        return false;
    }

    return $due < gmdate('Y-m-d');
}

function harmony_crm_finance_quote_is_sent(array $doc): bool
{
    $status = (string) ($doc['status'] ?? '');
    if ($status === 'draft') {
        return false;
    }

    return (string) ($doc['sent_date'] ?? '') !== '';
}

function harmony_crm_finance_map_quote(WP_Post $post): array
{
    $status = sanitize_key((string) get_post_meta($post->ID, '_harmony_quote_status', true));
    if ($status === '') {
        $status = 'draft';
    }

    return [
        'id'                 => $post->ID,
        'type'               => 'quote',
        'reference'          => (string) get_post_meta($post->ID, '_harmony_reference', true),
        'title'              => (string) get_post_meta($post->ID, '_harmony_title', true),
        'amount_ht_cents'    => (int) get_post_meta($post->ID, '_harmony_amount_ht_cents', true),
        'amount_ttc_cents'   => (int) get_post_meta($post->ID, '_harmony_amount_ttc_cents', true),
        'issue_date'         => (string) get_post_meta($post->ID, '_harmony_issue_date', true),
        'created_date'       => (string) get_post_meta($post->ID, '_harmony_created_date', true),
        'sent_date'          => (string) get_post_meta($post->ID, '_harmony_sent_date', true),
        'valid_until'        => (string) get_post_meta($post->ID, '_harmony_valid_until', true),
        'status'             => $status,
        'contact_id'         => (int) get_post_meta($post->ID, '_harmony_contact_id', true),
        'organization_id'    => (int) get_post_meta($post->ID, '_harmony_organization_id', true),
        'project_id'         => (int) get_post_meta($post->ID, '_harmony_project_id', true),
        'dossier'            => (string) get_post_meta($post->ID, '_harmony_dossier', true),
        'notes'              => (string) get_post_meta($post->ID, '_harmony_notes', true),
        'quote_id'           => 0,
        'due_date'           => '',
        'has_pdf'            => (string) get_post_meta($post->ID, HARMONY_CRM_FINANCE_PDF_META, true) !== '',
        'contact_name'       => harmony_crm_finance_contact_label((int) get_post_meta($post->ID, '_harmony_contact_id', true)),
        'organization_name'  => harmony_crm_finance_organization_label((int) get_post_meta($post->ID, '_harmony_organization_id', true)),
        'is_sent'            => false,
    ];
}

function harmony_crm_finance_map_invoice(WP_Post $post): array
{
    $state = harmony_crm_finance_invoice_payment_state($post->ID);

    return [
        'id'                 => $post->ID,
        'type'               => 'invoice',
        'reference'          => (string) get_post_meta($post->ID, '_harmony_reference', true),
        'title'              => (string) get_post_meta($post->ID, '_harmony_title', true),
        'amount_ht_cents'    => (int) get_post_meta($post->ID, '_harmony_amount_ht_cents', true),
        'amount_ttc_cents'   => (int) get_post_meta($post->ID, '_harmony_amount_ttc_cents', true),
        'issue_date'         => (string) get_post_meta($post->ID, '_harmony_issue_date', true),
        'due_date'           => (string) get_post_meta($post->ID, '_harmony_due_date', true),
        'contact_id'         => (int) get_post_meta($post->ID, '_harmony_contact_id', true),
        'organization_id'    => (int) get_post_meta($post->ID, '_harmony_organization_id', true),
        'project_id'         => (int) get_post_meta($post->ID, '_harmony_project_id', true),
        'dossier'            => (string) get_post_meta($post->ID, '_harmony_dossier', true),
        'notes'              => (string) get_post_meta($post->ID, '_harmony_notes', true),
        'quote_id'           => (int) get_post_meta($post->ID, '_harmony_quote_id', true),
        'status'             => $state,
        'payment_state'      => $state,
        'paid_cents'         => harmony_crm_finance_invoice_paid_cents($post->ID),
        'balance_cents'      => harmony_crm_finance_invoice_balance_cents($post->ID),
        'overdue'            => harmony_crm_finance_invoice_overdue($post->ID),
        'has_pdf'            => (string) get_post_meta($post->ID, HARMONY_CRM_FINANCE_PDF_META, true) !== '',
        'contact_name'       => harmony_crm_finance_contact_label((int) get_post_meta($post->ID, '_harmony_contact_id', true)),
        'organization_name'  => harmony_crm_finance_organization_label((int) get_post_meta($post->ID, '_harmony_organization_id', true)),
        'created_date'       => '',
        'sent_date'          => '',
        'valid_until'        => '',
        'is_sent'            => false,
    ];
}

function harmony_crm_finance_contact_label(int $contact_id): string
{
    if ($contact_id <= 0) {
        return '';
    }
    if (function_exists('harmony_crm_contact_visible_for_data_scope')
        && !harmony_crm_contact_visible_for_data_scope((string) $contact_id)) {
        return '';
    }

    $name = trim((string) get_the_title($contact_id));
    $company = trim((string) get_post_meta($contact_id, '_harmony_company', true));
    $parts = [];
    if ($name !== '') {
        $parts[] = $name;
    }
    if ($company !== '' && !in_array($company, $parts, true)) {
        $parts[] = $company;
    }

    return implode(' · ', $parts);
}

/**
 * Libellé client affiché en Trésorerie (aligné sur le tableau de l’app).
 *
 * @param array<string, mixed> $doc
 */
function harmony_crm_finance_document_client_label(array $doc): string
{
    $parts = [];
    foreach (['contact_name', 'organization_name'] as $key) {
        $value = trim((string) ($doc[$key] ?? ''));
        if ($value !== '' && !in_array($value, $parts, true)) {
            $parts[] = $value;
        }
    }
    if ($parts !== []) {
        return implode(' · ', $parts);
    }

    $dossier = trim((string) ($doc['dossier'] ?? ''));
    if ($dossier !== '') {
        return $dossier;
    }

    return trim((string) ($doc['title'] ?? ''));
}

function harmony_crm_finance_organization_label(int $organization_id): string
{
    if ($organization_id <= 0) {
        return '';
    }
    $title = get_the_title($organization_id);

    return is_string($title) ? $title : '';
}

/**
 * @return array{
 *     invoices_count: int,
 *     invoices_total_ht_cents: int,
 *     invoices_total_ttc_cents: int,
 *     invoices_total_ht_label: string,
 *     invoices_total_ttc_label: string
 * }
 */
function harmony_crm_finance_quote_totals_for_filters(int $contact_id = 0, int $project_id = 0, int $organization_id = 0): array
{
    $empty = [
        'quotes_count'            => 0,
        'quotes_total_ht_cents'   => 0,
        'quotes_total_ht_label'   => harmony_crm_finance_format_cents(0),
    ];

    if (!function_exists('harmony_crm_finance_load_all_quotes')) {
        return $empty;
    }

    $contact_id = max(0, $contact_id);
    $project_id = max(0, $project_id);
    $organization_id = max(0, $organization_id);
    $count = 0;
    $ht = 0;

    foreach (harmony_crm_finance_load_all_quotes() as $doc) {
        if (!is_array($doc)) {
            continue;
        }
        if ($project_id > 0) {
            if ((int) ($doc['project_id'] ?? 0) !== $project_id) {
                continue;
            }
        } elseif ($organization_id > 0) {
            if ((int) ($doc['organization_id'] ?? 0) !== $organization_id) {
                continue;
            }
        } elseif ($contact_id > 0) {
            if ((int) ($doc['contact_id'] ?? 0) !== $contact_id) {
                continue;
            }
        } else {
            continue;
        }
        $count++;
        $ht += max(0, (int) ($doc['amount_ht_cents'] ?? 0));
    }

    return [
        'quotes_count'            => $count,
        'quotes_total_ht_cents'   => $ht,
        'quotes_total_ht_label'   => harmony_crm_finance_format_cents($ht),
    ];
}

function harmony_crm_finance_invoice_totals_for_filters(int $contact_id = 0, int $project_id = 0, int $organization_id = 0): array
{
    $empty = [
        'invoices_count'            => 0,
        'invoices_total_ht_cents'   => 0,
        'invoices_total_ttc_cents'  => 0,
        'invoices_total_ht_label'   => harmony_crm_finance_format_cents(0),
        'invoices_total_ttc_label'  => harmony_crm_finance_format_cents(0),
    ];

    if (!function_exists('harmony_crm_finance_load_all_invoices')) {
        return $empty;
    }

    $contact_id = max(0, $contact_id);
    $project_id = max(0, $project_id);
    $organization_id = max(0, $organization_id);
    $count = 0;
    $ht = 0;
    $ttc = 0;

    foreach (harmony_crm_finance_load_all_invoices() as $doc) {
        if (!is_array($doc)) {
            continue;
        }
        if ($project_id > 0) {
            if ((int) ($doc['project_id'] ?? 0) !== $project_id) {
                continue;
            }
        } elseif ($organization_id > 0) {
            if ((int) ($doc['organization_id'] ?? 0) !== $organization_id) {
                continue;
            }
        } elseif ($contact_id > 0) {
            if ((int) ($doc['contact_id'] ?? 0) !== $contact_id) {
                continue;
            }
        } else {
            continue;
        }
        $count++;
        $ht += max(0, (int) ($doc['amount_ht_cents'] ?? 0));
        $ttc += max(0, (int) ($doc['amount_ttc_cents'] ?? 0));
    }

    return [
        'invoices_count'            => $count,
        'invoices_total_ht_cents'   => $ht,
        'invoices_total_ttc_cents'  => $ttc,
        'invoices_total_ht_label'   => harmony_crm_finance_format_cents($ht),
        'invoices_total_ttc_label'  => harmony_crm_finance_format_cents($ttc),
    ];
}

/**
 * @param array<string, mixed> $entity
 * @return array<string, mixed>
 */
function harmony_crm_finance_append_invoice_totals_to_entity(array $entity, string $kind): array
{
    if (!function_exists('harmony_crm_current_user_can_view') || !harmony_crm_current_user_can_view('finances')) {
        return array_merge(
            $entity,
            harmony_crm_finance_quote_totals_for_filters(0, 0),
            harmony_crm_finance_invoice_totals_for_filters(0, 0),
        );
    }

    $entity_id = (int) ($entity['id'] ?? 0);
    if ($entity_id <= 0) {
        return array_merge(
            $entity,
            harmony_crm_finance_quote_totals_for_filters(0, 0),
            harmony_crm_finance_invoice_totals_for_filters(0, 0),
        );
    }

    if ($kind === 'project') {
        $quote_totals = harmony_crm_finance_quote_totals_for_filters(0, $entity_id, 0);
        $invoice_totals = harmony_crm_finance_invoice_totals_for_filters(0, $entity_id, 0);
    } elseif ($kind === 'organization') {
        $quote_totals = harmony_crm_finance_quote_totals_for_filters(0, 0, $entity_id);
        $invoice_totals = harmony_crm_finance_invoice_totals_for_filters(0, 0, $entity_id);
    } else {
        $quote_totals = harmony_crm_finance_quote_totals_for_filters($entity_id, 0, 0);
        $invoice_totals = harmony_crm_finance_invoice_totals_for_filters($entity_id, 0, 0);
    }

    return array_merge($entity, $quote_totals, $invoice_totals);
}

function harmony_crm_finance_project_label(int $project_id): string
{
    if ($project_id <= 0) {
        return '';
    }
    if (!defined('HARMONY_CRM_PROJECT_POST_TYPE') || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return '';
    }

    return get_the_title($project_id);
}

function harmony_crm_finance_format_document_for_api(array $doc): array
{
    $doc['project_name'] = harmony_crm_finance_project_label((int) ($doc['project_id'] ?? 0));
    $doc['client_label'] = harmony_crm_finance_document_client_label($doc);

    if (($doc['type'] ?? '') === 'quote') {
        $doc['is_sent'] = harmony_crm_finance_quote_is_sent($doc);
        $doc['amount_ht_label'] = harmony_crm_finance_format_cents((int) $doc['amount_ht_cents']);
        $doc['amount_ttc_label'] = harmony_crm_finance_format_cents((int) $doc['amount_ttc_cents']);
    } else {
        $doc['amount_ht_label'] = harmony_crm_finance_format_cents((int) $doc['amount_ht_cents']);
        $doc['amount_ttc_label'] = harmony_crm_finance_format_cents((int) $doc['amount_ttc_cents']);
        $doc['paid_label'] = harmony_crm_finance_format_cents((int) ($doc['paid_cents'] ?? 0));
        $doc['balance_label'] = harmony_crm_finance_format_cents((int) ($doc['balance_cents'] ?? 0));
        $doc['payment_state_label'] = harmony_crm_finance_invoice_payment_state_label((string) ($doc['payment_state'] ?? 'unpaid'));
    }

    return harmony_crm_append_finance_document_date_displays($doc);
}

function harmony_crm_finance_get_document(int $post_id): ?array
{
    $post = get_post($post_id);
    if (!$post instanceof WP_Post) {
        return null;
    }
    if ($post->post_type === HARMONY_CRM_QUOTE_POST_TYPE) {
        $doc = harmony_crm_finance_map_quote($post);
    } elseif ($post->post_type === HARMONY_CRM_INVOICE_POST_TYPE) {
        $doc = harmony_crm_finance_map_invoice($post);
    } else {
        return null;
    }
    if (!harmony_crm_finance_document_visible($post_id)) {
        return null;
    }

    return harmony_crm_finance_format_document_for_api($doc);
}

function harmony_crm_finance_duplicate_warnings(string $type, string $reference, int $exclude_id = 0): array
{
    $warnings = [];
    $reference = trim($reference);
    if ($reference === '') {
        return $warnings;
    }
    $post_type = $type === 'invoice' ? HARMONY_CRM_INVOICE_POST_TYPE : HARMONY_CRM_QUOTE_POST_TYPE;
    $existing = get_posts([
        'post_type'      => $post_type,
        'post_status'    => 'publish',
        'posts_per_page' => 5,
        'meta_key'       => '_harmony_reference',
        'meta_value'     => $reference,
        'fields'         => 'ids',
    ]);
    foreach ($existing as $id) {
        $id = (int) $id;
        if ($id === $exclude_id) {
            continue;
        }
        if ($type === 'invoice') {
            $warnings[] = __('Une facture avec cette référence existe déjà.', 'default');
        } else {
            $warnings[] = __('Un devis avec cette référence existe déjà.', 'default');
        }
        break;
    }

    return $warnings;
}

function harmony_crm_finance_save_quote_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();

    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $reference = isset($_POST['reference']) ? sanitize_text_field(wp_unslash((string) $_POST['reference'])) : '';
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $amount_ht_cents = harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount_ht'] ?? $_POST['amount_ht_cents'] ?? ''));
    if (isset($_POST['amount_ht_cents'])) {
        $amount_ht_cents = (int) $_POST['amount_ht_cents'];
    }
    $amount_ttc_cents = harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount_ttc'] ?? ''));
    if (isset($_POST['amount_ttc_cents'])) {
        $amount_ttc_cents = (int) $_POST['amount_ttc_cents'];
    }
    $issue_date = harmony_crm_finance_normalize_date((string) ($_POST['issue_date'] ?? ''));
    $created_date = harmony_crm_finance_normalize_date((string) ($_POST['created_date'] ?? ''));
    $sent_date = harmony_crm_finance_normalize_date((string) ($_POST['sent_date'] ?? ''));
    $valid_until = harmony_crm_finance_normalize_date((string) ($_POST['valid_until'] ?? ''));
    $status = sanitize_key((string) ($_POST['status'] ?? 'draft'));
    if (!isset(harmony_crm_finance_quote_statuses()[$status])) {
        $status = 'draft';
    }
    $contact_id = isset($_POST['contact_id']) ? (int) $_POST['contact_id'] : 0;
    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    $dossier = isset($_POST['dossier']) ? sanitize_text_field(wp_unslash((string) $_POST['dossier'])) : '';
    $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '';

    if ($reference === '') {
        wp_send_json_error(['message' => __('La référence est obligatoire.', 'default')], 400);
    }
    if (!harmony_crm_finance_validate_contact_org($contact_id, $organization_id)) {
        wp_send_json_error(['message' => __('Contact ou organisation invalide.', 'default')], 400);
    }

    if ($id > 0) {
        if (get_post_type($id) !== HARMONY_CRM_QUOTE_POST_TYPE || !harmony_crm_finance_document_visible($id)) {
            wp_send_json_error(['message' => __('Devis introuvable.', 'default')], 404);
        }
        $prev_sent = (string) get_post_meta($id, '_harmony_sent_date', true);
        if ($prev_sent !== '' && $status !== 'draft') {
            $sent_date = $prev_sent;
        }
        if ($status !== 'draft' && $sent_date === '') {
            $sent_date = gmdate('Y-m-d');
        }
        wp_update_post(['ID' => $id, 'post_title' => $reference]);
        harmony_crm_finance_append_history($id, 'quote_updated');
    } else {
        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_QUOTE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $reference,
        ], true);
        if (is_wp_error($id) || $id <= 0) {
            wp_send_json_error(['message' => __('Création impossible.', 'default')], 500);
        }
        if ($created_date === '') {
            $created_date = gmdate('Y-m-d');
        }
        if ($status !== 'draft' && $sent_date === '') {
            $sent_date = gmdate('Y-m-d');
        }
        harmony_crm_finance_append_history($id, 'quote_created');
    }

    if ($id > 0 && $project_id <= 0 && !array_key_exists('project_id', $_POST)) {
        $project_id = (int) get_post_meta($id, '_harmony_project_id', true);
    }
    if ($project_id > 0 && get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        $project_id = 0;
    }

    update_post_meta($id, '_harmony_reference', $reference);
    update_post_meta($id, '_harmony_title', $title);
    update_post_meta($id, '_harmony_amount_ht_cents', max(0, $amount_ht_cents));
    update_post_meta($id, '_harmony_amount_ttc_cents', max(0, $amount_ttc_cents));
    update_post_meta($id, '_harmony_issue_date', $issue_date);
    update_post_meta($id, '_harmony_created_date', $created_date);
    update_post_meta($id, '_harmony_sent_date', $status === 'draft' ? '' : $sent_date);
    update_post_meta($id, '_harmony_valid_until', $valid_until);
    update_post_meta($id, '_harmony_quote_status', $status);
    update_post_meta($id, '_harmony_contact_id', $contact_id);
    update_post_meta($id, '_harmony_organization_id', $organization_id);
    update_post_meta($id, '_harmony_project_id', max(0, $project_id));
    update_post_meta($id, '_harmony_dossier', $dossier);
    update_post_meta($id, '_harmony_notes', $notes);

    $doc = harmony_crm_finance_get_document($id);
    $warnings = harmony_crm_finance_duplicate_warnings('quote', $reference, $id);
    wp_send_json_success(['document' => $doc, 'warnings' => $warnings]);
}

function harmony_crm_finance_save_invoice_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();

    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $reference = isset($_POST['reference']) ? sanitize_text_field(wp_unslash((string) $_POST['reference'])) : '';
    $title = isset($_POST['title']) ? sanitize_text_field(wp_unslash((string) $_POST['title'])) : '';
    $amount_ht_cents = isset($_POST['amount_ht_cents']) ? (int) $_POST['amount_ht_cents'] : harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount_ht'] ?? ''));
    $amount_ttc_cents = isset($_POST['amount_ttc_cents']) ? (int) $_POST['amount_ttc_cents'] : harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount_ttc'] ?? ''));
    $issue_date = harmony_crm_finance_normalize_date((string) ($_POST['issue_date'] ?? ''));
    $due_date = harmony_crm_finance_normalize_date((string) ($_POST['due_date'] ?? ''));
    $contact_id = isset($_POST['contact_id']) ? (int) $_POST['contact_id'] : 0;
    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    $quote_id = isset($_POST['quote_id']) ? (int) $_POST['quote_id'] : 0;
    $dossier = isset($_POST['dossier']) ? sanitize_text_field(wp_unslash((string) $_POST['dossier'])) : '';
    $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash((string) $_POST['notes'])) : '';

    if ($reference === '') {
        wp_send_json_error(['message' => __('La référence est obligatoire.', 'default')], 400);
    }
    if (!harmony_crm_finance_validate_contact_org($contact_id, $organization_id)) {
        wp_send_json_error(['message' => __('Contact ou organisation invalide.', 'default')], 400);
    }
    if ($quote_id > 0 && (get_post_type($quote_id) !== HARMONY_CRM_QUOTE_POST_TYPE || !harmony_crm_finance_document_visible($quote_id))) {
        wp_send_json_error(['message' => __('Devis lié invalide.', 'default')], 400);
    }

    if ($id > 0) {
        if (get_post_type($id) !== HARMONY_CRM_INVOICE_POST_TYPE || !harmony_crm_finance_document_visible($id)) {
            wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
        }
        wp_update_post(['ID' => $id, 'post_title' => $reference]);
        harmony_crm_finance_append_history($id, 'invoice_updated');
    } else {
        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_INVOICE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $reference,
        ], true);
        if (is_wp_error($id) || $id <= 0) {
            wp_send_json_error(['message' => __('Création impossible.', 'default')], 500);
        }
        harmony_crm_finance_append_history($id, 'invoice_created');
    }

    if ($id > 0 && $project_id <= 0 && !array_key_exists('project_id', $_POST)) {
        $project_id = (int) get_post_meta($id, '_harmony_project_id', true);
    }
    if ($project_id > 0 && get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        $project_id = 0;
    }

    update_post_meta($id, '_harmony_reference', $reference);
    update_post_meta($id, '_harmony_title', $title);
    update_post_meta($id, '_harmony_amount_ht_cents', max(0, $amount_ht_cents));
    update_post_meta($id, '_harmony_amount_ttc_cents', max(0, $amount_ttc_cents));
    update_post_meta($id, '_harmony_issue_date', $issue_date);
    update_post_meta($id, '_harmony_due_date', $due_date);
    update_post_meta($id, '_harmony_contact_id', $contact_id);
    update_post_meta($id, '_harmony_organization_id', $organization_id);
    update_post_meta($id, '_harmony_project_id', max(0, $project_id));
    update_post_meta($id, '_harmony_quote_id', $quote_id);
    update_post_meta($id, '_harmony_dossier', $dossier);
    update_post_meta($id, '_harmony_notes', $notes);

    $warnings = harmony_crm_finance_duplicate_warnings('invoice', $reference, $id);
    wp_send_json_success(['document' => harmony_crm_finance_get_document($id), 'warnings' => $warnings]);
}

function harmony_crm_finance_store_pdf(int $post_id, array $file): array
{
    if (!harmony_crm_finance_document_visible($post_id)) {
        return ['error' => __('Document introuvable.', 'default')];
    }
    $name = sanitize_file_name((string) ($file['name'] ?? 'document.pdf'));
    $validated = harmony_crm_finance_validate_uploaded_pdf($file);
    if (isset($validated['error'])) {
        return ['error' => (string) $validated['error']];
    }
    $tmp = (string) $validated['path'];

    $dir = trailingslashit(harmony_crm_finance_storage_dir()) . $post_id;
    wp_mkdir_p($dir);
    $target = $dir . '/' . $name;
    $previous = (string) get_post_meta($post_id, HARMONY_CRM_FINANCE_PDF_META, true);
    if ($previous !== '' && is_readable($previous)) {
        harmony_crm_finance_append_history($post_id, 'pdf_replaced', ['previous' => basename($previous), 'new' => $name]);
    } else {
        harmony_crm_finance_append_history($post_id, 'pdf_uploaded', ['file' => $name]);
    }
    if (!move_uploaded_file($tmp, $target)) {
        return ['error' => __('Enregistrement du fichier impossible.', 'default')];
    }
    update_post_meta($post_id, HARMONY_CRM_FINANCE_PDF_META, $target);
    update_post_meta($post_id, '_harmony_pdf_filename', $name);
    $sha = hash_file('sha256', $target) ?: '';
    if ($sha !== '') {
        update_post_meta($post_id, '_harmony_pdf_sha256', $sha);
    }

    return ['ok' => true, 'filename' => $name, 'warnings' => harmony_crm_finance_pdf_duplicate_warnings($sha, $post_id)];
}

function harmony_crm_finance_pdf_duplicate_warnings(string $sha256, int $exclude_id): array
{
    if ($sha256 === '') {
        return [];
    }
    $ids = get_posts([
        'post_type'              => [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE],
        'post_status'            => 'publish',
        'posts_per_page'         => 3,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'   => '_harmony_pdf_sha256',
                'value' => $sha256,
            ],
        ],
    ]);
    foreach ($ids as $id) {
        if ((int) $id !== $exclude_id) {
            return [__('Un autre document utilise déjà ce fichier PDF.', 'default')];
        }
    }

    return [];
}

function harmony_crm_finance_parse_period_from_request(): array
{
    $preset = sanitize_key((string) ($_POST['period_preset'] ?? $_GET['period_preset'] ?? 'this_year'));
    $from = harmony_crm_finance_normalize_date((string) ($_POST['period_from'] ?? $_GET['period_from'] ?? ''));
    $to = harmony_crm_finance_normalize_date((string) ($_POST['period_to'] ?? $_GET['period_to'] ?? ''));
    $compare = !empty($_POST['compare_prev']) || !empty($_GET['compare_prev']);
    $year = (int) gmdate('Y');
    $month = isset($_POST['month']) ? sanitize_key((string) $_POST['month']) : '';

    if ($preset === 'prev_year') {
        $from = ($year - 1) . '-01-01';
        $to = ($year - 1) . '-12-31';
    } elseif ($preset === 'all') {
        $from = '';
        $to = '';
    } elseif ($preset === 'custom' && $from !== '' && $to !== '') {
        // keep
    } else {
        $from = $year . '-01-01';
        $to = $year . '-12-31';
    }

    return [
        'preset'  => $preset,
        'from'    => $from,
        'to'      => $to,
        'compare' => $compare,
        'month'   => $month,
    ];
}

function harmony_crm_finance_shift_date_year(string $date, int $years): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches)) {
        return $date;
    }

    return ((int) $matches[1] + $years) . '-' . $matches[2] . '-' . $matches[3];
}

/**
 * @param array{preset: string, from: string, to: string, compare: bool, month: string} $period
 * @return array{preset: string, from: string, to: string, compare: bool, month: string}
 */
function harmony_crm_finance_period_previous_year(array $period): array
{
    $from = (string) ($period['from'] ?? '');
    $to = (string) ($period['to'] ?? '');
    $month = (string) ($period['month'] ?? '');
    if ($from !== '') {
        $from = harmony_crm_finance_shift_date_year($from, -1);
    }
    if ($to !== '') {
        $to = harmony_crm_finance_shift_date_year($to, -1);
    }
    if ($month !== '' && preg_match('/^(\d{4})-(\d{2})$/', $month, $m)) {
        $month = ((int) $m[1] - 1) . '-' . $m[2];
    }

    return [
        'preset'  => 'custom',
        'from'    => $from,
        'to'      => $to,
        'compare' => false,
        'month'   => $month,
    ];
}

function harmony_crm_finance_date_in_period(string $date, string $from, string $to): bool
{
    if ($date === '') {
        return false;
    }
    if ($from !== '' && $date < $from) {
        return false;
    }
    if ($to !== '' && $date > $to) {
        return false;
    }

    return true;
}

function harmony_crm_finance_month_key(string $date): string
{
    return substr($date, 0, 7);
}

function harmony_crm_finance_month_label_fr(string $month_key): string
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $month_key, $matches)) {
        return $month_key;
    }
    $names = harmony_crm_month_names_fr();
    $month = (int) $matches[2];
    $label = $names[$month] ?? $matches[2];

    return $label . ' ' . $matches[1];
}

function harmony_crm_finance_invoice_has_payment_in_month(int $invoice_id, string $month_key, string $from, string $to): bool
{
    foreach (harmony_crm_finance_invoice_payments($invoice_id) as $payment) {
        $received = (string) ($payment['received_date'] ?? '');
        if ($received === '') {
            continue;
        }
        if (harmony_crm_finance_month_key($received) !== $month_key) {
            continue;
        }
        if (($from !== '' || $to !== '') && !harmony_crm_finance_date_in_period($received, $from, $to)) {
            continue;
        }

        return true;
    }

    return false;
}

function harmony_crm_finance_load_all_quotes(): array
{
    $posts = get_posts([
        'post_type'              => HARMONY_CRM_QUOTE_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
    ]);
    $docs = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (!harmony_crm_finance_document_visible($post->ID)) {
            continue;
        }
        $docs[] = harmony_crm_finance_format_document_for_api(harmony_crm_finance_map_quote($post));
    }

    return $docs;
}

function harmony_crm_finance_load_all_invoices(): array
{
    $posts = get_posts([
        'post_type'              => HARMONY_CRM_INVOICE_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
    ]);
    $docs = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (!harmony_crm_finance_document_visible($post->ID)) {
            continue;
        }
        $docs[] = harmony_crm_finance_format_document_for_api(harmony_crm_finance_map_invoice($post));
    }

    return $docs;
}

/**
 * @param array{preset: string, from: string, to: string, compare: bool, month: string} $period
 * @param list<array<string, mixed>>|null $quotes
 * @param list<array<string, mixed>>|null $invoices
 */
function harmony_crm_finance_build_dashboard(array $period, ?array $quotes = null, ?array $invoices = null): array
{
    if ($quotes === null) {
        $quotes = harmony_crm_finance_load_all_quotes();
    }
    if ($invoices === null) {
        $invoices = harmony_crm_finance_load_all_invoices();
    }
    $from = (string) $period['from'];
    $to = (string) $period['to'];
    $month_filter = (string) $period['month'];

    $quotes_sent_count = 0;
    $quotes_sent_ht = 0;
    $invoiced_ht = 0;
    $series_quotes = [];
    $series_invoices = [];
    $series_payments = [];

    foreach ($quotes as $q) {
        if (!harmony_crm_finance_quote_is_sent($q)) {
            continue;
        }
        $sent = (string) $q['sent_date'];
        if (!harmony_crm_finance_date_in_period($sent, $from, $to)) {
            continue;
        }
        if ($month_filter !== '' && harmony_crm_finance_month_key($sent) !== $month_filter) {
            continue;
        }
        $quotes_sent_count++;
        $quotes_sent_ht += (int) $q['amount_ht_cents'];
        $mk = harmony_crm_finance_month_key($sent);
        $series_quotes[$mk] = ($series_quotes[$mk] ?? 0) + (int) $q['amount_ht_cents'];
    }

    foreach ($invoices as $inv) {
        $issue = (string) $inv['issue_date'];
        if (harmony_crm_finance_date_in_period($issue, $from, $to)) {
            if ($month_filter === '' || harmony_crm_finance_month_key($issue) === $month_filter) {
                $invoiced_ht += (int) $inv['amount_ht_cents'];
            }
            $mk = harmony_crm_finance_month_key($issue);
            $series_invoices[$mk] = ($series_invoices[$mk] ?? 0) + (int) $inv['amount_ht_cents'];
        }
        foreach (harmony_crm_finance_invoice_payments((int) $inv['id']) as $payment) {
            $rd = (string) $payment['received_date'];
            if ($rd === '') {
                continue;
            }
            if (!harmony_crm_finance_date_in_period($rd, $from, $to)) {
                continue;
            }
            if ($month_filter !== '' && harmony_crm_finance_month_key($rd) !== $month_filter) {
                continue;
            }
            $mk = harmony_crm_finance_month_key($rd);
            $series_payments[$mk] = ($series_payments[$mk] ?? 0) + (int) $payment['amount_cents'];
        }
    }

    $collected_ttc = array_sum($series_payments);
    $balance_ttc = 0;
    $overdue_ttc = 0;
    $invoices_paid_count = 0;
    $invoices_partial_count = 0;
    $invoices_unpaid_count = 0;
    $invoices_overdue_count = 0;
    $reference_date = gmdate('Y-m-d');
    foreach ($invoices as $inv) {
        $bal = (int) $inv['balance_cents'];
        $balance_ttc += $bal;
        if ($bal > 0 && !empty($inv['overdue'])) {
            $overdue_ttc += $bal;
            $invoices_overdue_count++;
        }
        $ps = (string) ($inv['payment_state'] ?? 'unpaid');
        if ($ps === 'paid') {
            $invoices_paid_count++;
        } elseif ($ps === 'partial') {
            $invoices_partial_count++;
        } else {
            $invoices_unpaid_count++;
        }
    }

    return [
        'period'            => $period,
        'period_label'      => harmony_crm_finance_period_label($period),
        'kpi'               => [
            'quotes_sent_count'  => $quotes_sent_count,
            'quotes_sent_ht'     => $quotes_sent_ht,
            'quotes_sent_ht_label' => harmony_crm_finance_format_cents($quotes_sent_ht),
            'invoiced_ht'        => $invoiced_ht,
            'invoiced_ht_label'  => harmony_crm_finance_format_cents($invoiced_ht),
            'collected_ttc'      => $collected_ttc,
            'collected_ttc_label'=> harmony_crm_finance_format_cents($collected_ttc),
            'balance_ttc'        => $balance_ttc,
            'balance_ttc_label'  => harmony_crm_finance_format_cents($balance_ttc),
            'overdue_ttc'        => $overdue_ttc,
            'overdue_ttc_label'  => harmony_crm_finance_format_cents($overdue_ttc),
            'balance_as_of'      => $reference_date,
            'invoices_paid_count'     => $invoices_paid_count,
            'invoices_partial_count'  => $invoices_partial_count,
            'invoices_unpaid_count'   => $invoices_unpaid_count,
            'invoices_overdue_count'  => $invoices_overdue_count,
        ],
        'series'            => [
            'quotes_ht'    => $series_quotes,
            'invoices_ht'  => $series_invoices,
            'payments_ttc' => $series_payments,
        ],
    ];
}

function harmony_crm_finance_period_label(array $period): string
{
    $from = (string) ($period['from'] ?? '');
    $to = (string) ($period['to'] ?? '');
    if ($from === '' && $to === '') {
        return __('Toutes les années', 'default');
    }
    if ($from !== '' && $to !== '') {
        return harmony_crm_format_period_range($from, $to);
    }

    return harmony_crm_format_date_short($from !== '' ? $from : $to);
}

function harmony_crm_finance_filter_documents(array $docs, string $type): array
{
    $search = trim((string) ($_POST['search'] ?? ''));
    $status = sanitize_key((string) ($_POST['doc_status'] ?? ''));
    $contact_id = isset($_POST['filter_contact_id']) ? (int) $_POST['filter_contact_id'] : 0;
    $organization_id = isset($_POST['filter_organization_id']) ? (int) $_POST['filter_organization_id'] : 0;
    $project_id = isset($_POST['filter_project_id']) ? (int) $_POST['filter_project_id'] : 0;
    $relance = !empty($_POST['filter_relance']);
    $period = harmony_crm_finance_parse_period_from_request();

    $out = [];
    foreach ($docs as $doc) {
        if ($type === 'quote' && ($doc['type'] ?? '') !== 'quote') {
            continue;
        }
        if ($type === 'invoice' && ($doc['type'] ?? '') !== 'invoice') {
            continue;
        }
        if ($contact_id > 0 && (int) ($doc['contact_id'] ?? 0) !== $contact_id) {
            continue;
        }
        if ($organization_id > 0 && (int) ($doc['organization_id'] ?? 0) !== $organization_id) {
            continue;
        }
        if ($project_id > 0 && (int) ($doc['project_id'] ?? 0) !== $project_id) {
            continue;
        }
        if ($search !== '') {
            $hay = strtolower($doc['reference'] . ' ' . $doc['title'] . ' ' . $doc['contact_name'] . ' ' . $doc['organization_name']);
            if (!str_contains($hay, strtolower($search))) {
                continue;
            }
        }
        if ($type === 'quote') {
            if ($status !== '' && ($doc['status'] ?? '') !== $status) {
                continue;
            }
            $quote_date = harmony_crm_finance_quote_is_sent($doc)
                ? (string) $doc['sent_date']
                : (string) ($doc['issue_date'] ?: $doc['created_date']);
            if (!empty($period['month'])) {
                if (harmony_crm_finance_month_key($quote_date) !== $period['month']) {
                    continue;
                }
            }
        }
        if ($type === 'invoice') {
            if ($status !== '' && ($doc['payment_state'] ?? '') !== $status) {
                continue;
            }
            if ($relance && empty($doc['overdue'])) {
                continue;
            }
            $issue = (string) $doc['issue_date'];
            $list_month_basis = sanitize_key((string) ($_POST['list_month_basis'] ?? 'activity'));
            $month_key = (string) ($period['month'] ?? '');
            if ($month_key !== '' && $list_month_basis === 'collections') {
                if (!harmony_crm_finance_invoice_has_payment_in_month(
                    (int) $doc['id'],
                    $month_key,
                    (string) ($period['from'] ?? ''),
                    (string) ($period['to'] ?? ''),
                )) {
                    continue;
                }
            } elseif ($month_key !== '') {
                if (harmony_crm_finance_month_key($issue) !== $month_key) {
                    continue;
                }
            }
        }
        $out[] = $doc;
    }

    usort($out, static function (array $a, array $b): int {
        $da = (string) ($a['issue_date'] ?? $a['sent_date'] ?? '');
        $db = (string) ($b['issue_date'] ?? $b['sent_date'] ?? '');

        return strcmp($db, $da);
    });

    return $out;
}

function harmony_crm_finance_record_payment_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $invoice_id = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
    if ($invoice_id <= 0 || get_post_type($invoice_id) !== HARMONY_CRM_INVOICE_POST_TYPE || !harmony_crm_finance_document_visible($invoice_id)) {
        wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
    }
    $amount_cents = isset($_POST['amount_cents']) ? (int) $_POST['amount_cents'] : harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount'] ?? ''));
    $received_date = harmony_crm_finance_normalize_date((string) ($_POST['received_date'] ?? gmdate('Y-m-d')));
    $method = sanitize_text_field(wp_unslash((string) ($_POST['method'] ?? '')));
    $reference = sanitize_text_field(wp_unslash((string) ($_POST['reference'] ?? '')));
    $payment_key = sanitize_text_field(wp_unslash((string) ($_POST['payment_key'] ?? '')));

    if ($amount_cents <= 0) {
        wp_send_json_error(['message' => __('Montant invalide.', 'default')], 400);
    }
    $balance = harmony_crm_finance_invoice_balance_cents($invoice_id);
    if ($amount_cents > $balance) {
        wp_send_json_error(['message' => __('Le montant dépasse le solde restant.', 'default')], 400);
    }

    $payments = harmony_crm_finance_invoice_payments($invoice_id);
    foreach ($payments as $p) {
        if ($payment_key !== '' && ($p['id'] ?? '') === $payment_key) {
            wp_send_json_error(['message' => __('Paiement déjà enregistré.', 'default')], 409);
        }
    }

    $payment_id = $payment_key !== '' ? $payment_key : wp_generate_password(12, false, false);
    $payments[] = [
        'id'            => $payment_id,
        'received_date' => $received_date,
        'amount_cents'  => $amount_cents,
        'method'        => $method,
        'reference'     => $reference,
        'created_at'    => gmdate('c'),
    ];
    update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, $payments);
    harmony_crm_finance_append_history($invoice_id, 'payment_recorded', [
        'payment_id'   => $payment_id,
        'amount_cents' => $amount_cents,
        'date'         => $received_date,
    ]);

    wp_send_json_success([
        'document' => harmony_crm_finance_get_document($invoice_id),
        'payments' => harmony_crm_finance_invoice_payments($invoice_id),
    ]);
}

function harmony_crm_finance_adjust_payment_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $invoice_id = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
    $payment_id = sanitize_text_field(wp_unslash((string) ($_POST['payment_id'] ?? '')));
    if ($invoice_id <= 0 || $payment_id === '' || !harmony_crm_finance_document_visible($invoice_id)) {
        wp_send_json_error(['message' => __('Paiement introuvable.', 'default')], 404);
    }
    $amount_cents = isset($_POST['amount_cents'])
        ? (int) $_POST['amount_cents']
        : harmony_crm_finance_parse_money_to_cents((string) ($_POST['amount'] ?? ''));
    $received_date = harmony_crm_finance_normalize_date((string) ($_POST['received_date'] ?? ''));
    $method = sanitize_text_field(wp_unslash((string) ($_POST['method'] ?? '')));
    $reference = sanitize_text_field(wp_unslash((string) ($_POST['reference'] ?? '')));
    if ($amount_cents <= 0 || $received_date === '') {
        wp_send_json_error(['message' => __('Montant et date obligatoires.', 'default')], 400);
    }

    $payments = harmony_crm_finance_invoice_payments($invoice_id);
    $index = null;
    foreach ($payments as $i => $payment) {
        if (($payment['id'] ?? '') === $payment_id) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        wp_send_json_error(['message' => __('Paiement introuvable.', 'default')], 404);
    }

    $old = $payments[$index];
    $ttc = (int) get_post_meta($invoice_id, '_harmony_amount_ttc_cents', true);
    $paid_without = 0;
    foreach ($payments as $i => $payment) {
        if ($i !== $index) {
            $paid_without += (int) ($payment['amount_cents'] ?? 0);
        }
    }
    $max_allowed = max(0, $ttc - $paid_without);
    if ($amount_cents > $max_allowed) {
        wp_send_json_error(['message' => __('Le montant dépasse le solde restant.', 'default')], 400);
    }

    harmony_crm_finance_append_history($invoice_id, 'payment_adjusted', [
        'payment_id' => $payment_id,
        'before'     => $old,
        'after'      => [
            'amount_cents'  => $amount_cents,
            'received_date' => $received_date,
            'method'        => $method,
            'reference'     => $reference,
        ],
    ]);

    $payments[$index] = [
        'id'            => $payment_id,
        'received_date' => $received_date,
        'amount_cents'  => $amount_cents,
        'method'        => $method,
        'reference'     => $reference,
        'created_at'    => (string) ($old['created_at'] ?? gmdate('c')),
        'adjusted_at'   => gmdate('c'),
    ];
    update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, $payments);

    wp_send_json_success([
        'document' => harmony_crm_finance_get_document($invoice_id),
        'payments' => harmony_crm_finance_invoice_payments($invoice_id),
    ]);
}

function harmony_crm_finance_delete_payment_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $invoice_id = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
    $payment_id = sanitize_text_field(wp_unslash((string) ($_POST['payment_id'] ?? '')));
    if ($invoice_id <= 0 || $payment_id === '' || !harmony_crm_finance_document_visible($invoice_id)) {
        wp_send_json_error(['message' => __('Paiement introuvable.', 'default')], 404);
    }
    if (get_post_type($invoice_id) !== HARMONY_CRM_INVOICE_POST_TYPE) {
        wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
    }

    $payments = harmony_crm_finance_invoice_payments($invoice_id);
    $index = null;
    foreach ($payments as $i => $payment) {
        if (($payment['id'] ?? '') === $payment_id) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        wp_send_json_error(['message' => __('Paiement introuvable.', 'default')], 404);
    }

    $removed = $payments[$index];
    array_splice($payments, (int) $index, 1);
    update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, $payments);
    harmony_crm_finance_append_history($invoice_id, 'payment_removed', [
        'payment_id' => $payment_id,
        'payment'    => $removed,
    ]);

    wp_send_json_success([
        'document' => harmony_crm_finance_get_document($invoice_id),
        'payments' => harmony_crm_finance_invoice_payments($invoice_id),
    ]);
}

function harmony_crm_finance_mark_unpaid_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $invoice_id = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
    if ($invoice_id <= 0 || !harmony_crm_finance_document_visible($invoice_id)) {
        wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
    }
    if (get_post_type($invoice_id) !== HARMONY_CRM_INVOICE_POST_TYPE) {
        wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
    }

    $payments = harmony_crm_finance_invoice_payments($invoice_id);
    if ($payments === []) {
        wp_send_json_success([
            'document' => harmony_crm_finance_get_document($invoice_id),
            'payments' => [],
        ]);
    }

    harmony_crm_finance_append_history($invoice_id, 'payments_cleared', [
        'payments' => $payments,
    ]);
    update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, []);

    wp_send_json_success([
        'document' => harmony_crm_finance_get_document($invoice_id),
        'payments' => [],
    ]);
}

function harmony_crm_finance_delete_document_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $type = get_post_type($id);
    if ($id <= 0 || !in_array($type, [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE], true)) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }
    if (!harmony_crm_finance_document_visible($id)) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }
    if ($type === HARMONY_CRM_INVOICE_POST_TYPE && harmony_crm_finance_invoice_paid_cents($id) > 0) {
        wp_send_json_error(['message' => __('Impossible de supprimer une facture avec des paiements enregistrés.', 'default')], 400);
    }
    harmony_crm_finance_append_history($id, 'document_trashed');
    if (!wp_trash_post($id)) {
        wp_send_json_error(['message' => __('Suppression impossible.', 'default')], 500);
    }
    wp_send_json_success(['deleted' => true]);
}

function harmony_crm_finance_ajax_search_picker_contacts(): void
{
    harmony_crm_finance_assert_view_ajax();
    $query = isset($_POST['q']) ? (string) wp_unslash((string) $_POST['q']) : '';
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 15;
    $limit = max(1, min(30, $limit));
    if (!function_exists('harmony_crm_search_task_picker_contacts')) {
        wp_send_json_success(['contacts' => []]);
    }
    wp_send_json_success(['contacts' => harmony_crm_search_task_picker_contacts($query, $limit)]);
}

function harmony_crm_finance_ajax_search_picker_organizations(): void
{
    harmony_crm_finance_assert_view_ajax();
    $search = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
    if (!function_exists('harmony_crm_query_organizations')) {
        wp_send_json_success(['organizations' => []]);
    }
    $result = harmony_crm_query_organizations($search, 1, 15, false);
    $orgs = [];
    foreach (($result['items'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $orgs[] = [
            'id'   => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
        ];
    }
    wp_send_json_success(['organizations' => $orgs]);
}

function harmony_crm_finance_mark_paid_from_request(): void
{
    harmony_crm_finance_assert_write_ajax();
    $invoice_id = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
    $received_date = harmony_crm_finance_normalize_date((string) ($_POST['received_date'] ?? ''));
    if ($received_date === '') {
        wp_send_json_error(['message' => __('Date de paiement obligatoire.', 'default')], 400);
    }
    if ($invoice_id <= 0 || !harmony_crm_finance_document_visible($invoice_id)) {
        wp_send_json_error(['message' => __('Facture introuvable.', 'default')], 404);
    }
    $balance = harmony_crm_finance_invoice_balance_cents($invoice_id);
    if ($balance <= 0) {
        wp_send_json_success(['document' => harmony_crm_finance_get_document($invoice_id)]);
    }
    $_POST['invoice_id'] = (string) $invoice_id;
    $_POST['amount_cents'] = (string) $balance;
    $_POST['received_date'] = $received_date;
    $_POST['method'] = 'mark_paid';
    harmony_crm_finance_record_payment_from_request();
}

function harmony_crm_finance_ajax_dashboard(): void
{
    harmony_crm_finance_assert_view_ajax();
    $period = harmony_crm_finance_parse_period_from_request();
    $period_for_chart = $period;
    $period_for_chart['month'] = '';
    $data = harmony_crm_finance_build_dashboard($period_for_chart);
    if (!empty($period['compare'])) {
        $prev_period = harmony_crm_finance_period_previous_year($period);
        $prev_period['month'] = '';
        $data['kpi_previous'] = harmony_crm_finance_build_dashboard($prev_period)['kpi'];
        $data['period_previous_label'] = harmony_crm_finance_period_label($prev_period);
    }
    $data['period'] = $period;
    $data['list_month_label'] = ($period['month'] ?? '') !== ''
        ? harmony_crm_finance_month_label_fr((string) $period['month'])
        : '';
    $list_month_basis = sanitize_key((string) ($_POST['list_month_basis'] ?? 'activity'));
    $data['list_month_basis'] = $list_month_basis;
    $data['list_month_basis_label'] = $list_month_basis === 'collections'
        ? __('encaissements du mois', 'default')
        : __('activité du mois', 'default');
    $data['quotes'] = harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_quotes(), 'quote');
    $data['invoices'] = harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_invoices(), 'invoice');
    $data['quote_statuses'] = harmony_crm_finance_quote_statuses();
    $data['invoice_states'] = [
        'unpaid'  => __('À payer', 'default'),
        'partial' => __('Partiellement payée', 'default'),
        'paid'    => __('Payée', 'default'),
    ];
    wp_send_json_success($data);
}

function harmony_crm_finance_ajax_get_document(): void
{
    harmony_crm_finance_assert_view_ajax();
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $doc = harmony_crm_finance_get_document($id);
    if ($doc === null) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }
    $history = get_post_meta($id, HARMONY_CRM_FINANCE_HISTORY_META, true);
    $payments = get_post_type($id) === HARMONY_CRM_INVOICE_POST_TYPE ? harmony_crm_finance_invoice_payments($id) : [];
    wp_send_json_success([
        'document' => $doc,
        'history'  => is_array($history) ? $history : [],
        'payments' => $payments,
        'pdf_filename' => (string) get_post_meta($id, '_harmony_pdf_filename', true),
    ]);
}

function harmony_crm_finance_ajax_list_for_contact(): void
{
    harmony_crm_finance_assert_view_ajax();
    $contact_id = isset($_POST['contact_id']) ? (int) $_POST['contact_id'] : 0;
    if ($contact_id <= 0 || !harmony_crm_contact_visible_for_data_scope((string) $contact_id)) {
        wp_send_json_error(['message' => __('Contact introuvable.', 'default')], 404);
    }
    $_POST['filter_contact_id'] = (string) $contact_id;
    unset($_POST['filter_organization_id'], $_POST['filter_project_id']);
    $_POST['period_preset'] = 'all';
    $_POST['period_from'] = '';
    $_POST['period_to'] = '';
    $_POST['month'] = '';
    wp_send_json_success([
        'quotes'   => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_quotes(), 'quote'),
        ),
        'invoices' => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_invoices(), 'invoice'),
        ),
    ]);
}

function harmony_crm_finance_ajax_list_for_organization(): void
{
    harmony_crm_finance_assert_view_ajax();
    $organization_id = isset($_POST['organization_id']) ? (int) $_POST['organization_id'] : 0;
    if ($organization_id <= 0 || get_post_type($organization_id) !== HARMONY_CRM_ORGANIZATION_POST_TYPE) {
        wp_send_json_error(['message' => __('Organisation introuvable.', 'default')], 404);
    }
    $_POST['filter_organization_id'] = (string) $organization_id;
    unset($_POST['filter_contact_id'], $_POST['filter_project_id']);
    $_POST['period_preset'] = 'all';
    $_POST['period_from'] = '';
    $_POST['period_to'] = '';
    $_POST['month'] = '';
    wp_send_json_success([
        'quotes'   => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_quotes(), 'quote'),
        ),
        'invoices' => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_invoices(), 'invoice'),
        ),
    ]);
}

/**
 * @param list<array<string, mixed>> $docs
 * @return list<array<string, mixed>>
 */
function harmony_crm_finance_format_documents_for_embed(array $docs): array
{
    $out = [];
    foreach ($docs as $doc) {
        if (!is_array($doc)) {
            continue;
        }
        $out[] = harmony_crm_finance_format_document_for_api($doc);
    }

    return $out;
}

function harmony_crm_finance_document_matches_project_client(array $doc, int $contact_id, int $organization_id): bool
{
    if ($contact_id <= 0 && $organization_id <= 0) {
        return true;
    }
    if ($contact_id > 0 && (int) ($doc['contact_id'] ?? 0) === $contact_id) {
        return true;
    }

    return $organization_id > 0 && (int) ($doc['organization_id'] ?? 0) === $organization_id;
}

function harmony_crm_finance_document_picker_label(array $doc): string
{
    $kind = ($doc['type'] ?? '') === 'invoice' ? __('Facture', 'default') : __('Devis', 'default');
    $reference = trim((string) ($doc['reference'] ?? ''));
    $client = harmony_crm_finance_document_client_label($doc);
    $amount = ($doc['type'] ?? '') === 'invoice'
        ? (string) ($doc['amount_ttc_label'] ?? '')
        : (string) ($doc['amount_ht_label'] ?? '');
    $parts = array_values(array_filter([$kind, $reference, $client, $amount], static fn (string $p): bool => $p !== ''));

    return implode(' · ', $parts);
}

/**
 * @return list<array<string, mixed>>
 */
function harmony_crm_finance_search_linkable_for_project(int $project_id, string $query, int $limit = 12): array
{
    $project_id = max(0, $project_id);
    $limit = max(1, min(30, $limit));
    $query = trim($query);

    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return [];
    }

    $contact_id = (int) get_post_meta($project_id, '_harmony_contact_id', true);
    $organization_id = (int) get_post_meta($project_id, '_harmony_organization_id', true);
    $query_lower = strtolower($query);
    $candidates = [];

    foreach (array_merge(harmony_crm_finance_load_all_quotes(), harmony_crm_finance_load_all_invoices()) as $doc) {
        if (!is_array($doc)) {
            continue;
        }
        if ((int) ($doc['project_id'] ?? 0) > 0) {
            continue;
        }

        $matches_client = harmony_crm_finance_document_matches_project_client($doc, $contact_id, $organization_id);

        if ($query !== '') {
            $hay = strtolower(
                (string) ($doc['reference'] ?? '') . ' '
                . (string) ($doc['title'] ?? '') . ' '
                . (string) ($doc['contact_name'] ?? '') . ' '
                . (string) ($doc['organization_name'] ?? '') . ' '
                . harmony_crm_finance_document_picker_label($doc),
            );
            if (!str_contains($hay, $query_lower)) {
                continue;
            }
        } elseif ($contact_id > 0 || $organization_id > 0) {
            if (!$matches_client) {
                continue;
            }
        }

        $doc['client_match'] = $matches_client;
        $candidates[] = $doc;
    }

    usort($candidates, static function (array $a, array $b): int {
        $match_a = !empty($a['client_match']) ? 1 : 0;
        $match_b = !empty($b['client_match']) ? 1 : 0;
        if ($match_a !== $match_b) {
            return $match_b <=> $match_a;
        }
        $da = (string) ($a['issue_date'] ?? $a['sent_date'] ?? '');
        $db = (string) ($b['issue_date'] ?? $b['sent_date'] ?? '');

        return strcmp($db, $da);
    });

    $out = [];
    foreach (array_slice($candidates, 0, $limit) as $doc) {
        $formatted = harmony_crm_finance_format_document_for_api($doc);
        $formatted['picker_label'] = harmony_crm_finance_document_picker_label($formatted);
        $out[] = $formatted;
    }

    return $out;
}

function harmony_crm_finance_link_document_to_project(int $document_id, int $project_id): void
{
    if ($document_id <= 0 || $project_id <= 0) {
        return;
    }
    $type = get_post_type($document_id);
    if (!in_array($type, [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE], true)) {
        return;
    }
    if (!harmony_crm_finance_document_visible($document_id)) {
        return;
    }
    if (get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        return;
    }

    update_post_meta($document_id, '_harmony_project_id', $project_id);

    $project_contact = (int) get_post_meta($project_id, '_harmony_contact_id', true);
    $project_org = (int) get_post_meta($project_id, '_harmony_organization_id', true);
    if ($project_contact > 0 && (int) get_post_meta($document_id, '_harmony_contact_id', true) <= 0) {
        update_post_meta($document_id, '_harmony_contact_id', $project_contact);
    }
    if ($project_org > 0 && (int) get_post_meta($document_id, '_harmony_organization_id', true) <= 0) {
        update_post_meta($document_id, '_harmony_organization_id', $project_org);
    }
}

function harmony_crm_finance_ajax_list_for_project(): void
{
    harmony_crm_finance_assert_view_ajax();
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }
    if (function_exists('harmony_crm_project_visible_for_data_scope') && !harmony_crm_project_visible_for_data_scope((string) $project_id)) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }
    $_POST['filter_project_id'] = (string) $project_id;
    unset($_POST['filter_contact_id'], $_POST['filter_organization_id']);
    $_POST['period_preset'] = 'all';
    $_POST['period_from'] = '';
    $_POST['period_to'] = '';
    $_POST['month'] = '';
    wp_send_json_success([
        'quotes'   => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_quotes(), 'quote'),
        ),
        'invoices' => harmony_crm_finance_format_documents_for_embed(
            harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_invoices(), 'invoice'),
        ),
    ]);
}

function harmony_crm_finance_ajax_search_linkable_for_project(): void
{
    harmony_crm_finance_assert_view_ajax();
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    $query = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 12;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }
    if (function_exists('harmony_crm_project_visible_for_data_scope') && !harmony_crm_project_visible_for_data_scope((string) $project_id)) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }
    wp_send_json_success([
        'documents' => harmony_crm_finance_search_linkable_for_project($project_id, $query, $limit),
    ]);
}

function harmony_crm_finance_ajax_link_document_to_project(): void
{
    harmony_crm_finance_assert_write_ajax();
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    $document_id = isset($_POST['document_id']) ? (int) $_POST['document_id'] : 0;
    if ($project_id <= 0 || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
        wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
    }
    if (function_exists('harmony_crm_assert_can_edit_crm_project')) {
        harmony_crm_assert_can_edit_crm_project((string) $project_id);
    }
    if ($document_id <= 0 || !harmony_crm_finance_document_visible($document_id)) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }
    $existing_project = (int) get_post_meta($document_id, '_harmony_project_id', true);
    if ($existing_project > 0 && $existing_project !== $project_id) {
        wp_send_json_error(['message' => __('Ce document est déjà rattaché à un autre projet.', 'default')], 400);
    }

    $contact_id = (int) get_post_meta($project_id, '_harmony_contact_id', true);
    $organization_id = (int) get_post_meta($project_id, '_harmony_organization_id', true);
    $doc = harmony_crm_finance_get_document($document_id);
    if ($doc === null) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }

    harmony_crm_finance_link_document_to_project($document_id, $project_id);
    harmony_crm_finance_append_history($document_id, 'linked_to_project');

    wp_send_json_success(['document' => harmony_crm_finance_get_document($document_id)]);
}

/**
 * @return list<array{id: int, label: string}>
 */
function harmony_crm_finance_search_projects_picker(string $query, int $limit = 12): array
{
    if (!defined('HARMONY_CRM_PROJECT_POST_TYPE')) {
        return [];
    }

    $limit = max(1, min(30, $limit));
    $query = trim($query);
    $args = [
        'post_type'              => HARMONY_CRM_PROJECT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => $limit,
        'orderby'                => 'title',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ];
    if ($query !== '') {
        $args['s'] = $query;
    }

    $posts = get_posts($args);
    $rows = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (function_exists('harmony_crm_project_visible_for_data_scope') && !harmony_crm_project_visible_for_data_scope((string) $post->ID)) {
            continue;
        }
        $rows[] = [
            'id'    => $post->ID,
            'label' => get_the_title($post),
        ];
        if (count($rows) >= $limit) {
            break;
        }
    }

    return $rows;
}

function harmony_crm_finance_ajax_search_projects_picker(): void
{
    harmony_crm_finance_assert_view_ajax();
    $query = isset($_POST['q']) ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
    $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 12;
    wp_send_json_success([
        'projects' => harmony_crm_finance_search_projects_picker($query, $limit),
    ]);
}

function harmony_crm_finance_ajax_update_document_project(): void
{
    harmony_crm_finance_assert_write_ajax();
    $document_id = isset($_POST['document_id']) ? (int) $_POST['document_id'] : 0;
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    if ($document_id <= 0 || !harmony_crm_finance_document_visible($document_id)) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }

    if ($project_id > 0) {
        if (!defined('HARMONY_CRM_PROJECT_POST_TYPE') || get_post_type($project_id) !== HARMONY_CRM_PROJECT_POST_TYPE) {
            wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
        }
        if (function_exists('harmony_crm_project_visible_for_data_scope') && !harmony_crm_project_visible_for_data_scope((string) $project_id)) {
            wp_send_json_error(['message' => __('Projet introuvable.', 'default')], 404);
        }
        harmony_crm_finance_link_document_to_project($document_id, $project_id);
        harmony_crm_finance_append_history($document_id, 'linked_to_project');
    } else {
        delete_post_meta($document_id, '_harmony_project_id');
        harmony_crm_finance_append_history($document_id, 'unlinked_from_project');
    }

    $doc = harmony_crm_finance_get_document($document_id);
    if ($doc === null) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }

    wp_send_json_success(['document' => $doc]);
}

function harmony_crm_finance_ajax_unlink_document_from_project(): void
{
    harmony_crm_finance_assert_write_ajax();
    $project_id = isset($_POST['project_id']) ? (int) $_POST['project_id'] : 0;
    $document_id = isset($_POST['document_id']) ? (int) $_POST['document_id'] : 0;
    if ($project_id <= 0 || $document_id <= 0) {
        wp_send_json_error(['message' => __('Paramètres invalides.', 'default')], 400);
    }
    if (function_exists('harmony_crm_assert_can_edit_crm_project')) {
        harmony_crm_assert_can_edit_crm_project((string) $project_id);
    }
    if (!harmony_crm_finance_document_visible($document_id)) {
        wp_send_json_error(['message' => __('Document introuvable.', 'default')], 404);
    }
    if ((int) get_post_meta($document_id, '_harmony_project_id', true) !== $project_id) {
        wp_send_json_error(['message' => __('Ce document n’est pas rattaché à ce projet.', 'default')], 400);
    }
    delete_post_meta($document_id, '_harmony_project_id');
    harmony_crm_finance_append_history($document_id, 'unlinked_from_project');
    wp_send_json_success(['unlinked' => true]);
}

function harmony_crm_finance_ajax_upload_pdf(): void
{
    harmony_crm_finance_assert_write_ajax();
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if (!isset($_FILES['pdf'])) {
        wp_send_json_error(['message' => __('Aucun fichier.', 'default')], 400);
    }
    $result = harmony_crm_finance_store_pdf($id, $_FILES['pdf']);
    if (isset($result['error'])) {
        wp_send_json_error(['message' => (string) $result['error']], 400);
    }
    wp_send_json_success([
        'document'  => harmony_crm_finance_get_document($id),
        'filename'  => $result['filename'],
        'warnings'  => $result['warnings'] ?? [],
    ]);
}

function harmony_crm_finance_ajax_download_pdf(): void
{
    harmony_crm_finance_assert_view_ajax();
    $id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) ? (int) $_POST['id'] : 0);
    if ($id <= 0 || !harmony_crm_finance_document_visible($id)) {
        wp_die(__('Non autorisé.', 'default'), '', ['response' => 403]);
    }
    $path = (string) get_post_meta($id, HARMONY_CRM_FINANCE_PDF_META, true);
    if ($path === '' || !is_readable($path)) {
        wp_die(__('Fichier introuvable.', 'default'), '', ['response' => 404]);
    }
    $filename = (string) get_post_meta($id, '_harmony_pdf_filename', true);
    if ($filename === '') {
        $filename = basename($path);
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

function harmony_crm_finance_ajax_export_csv(): void
{
    harmony_crm_finance_assert_view_ajax();
    $tab = sanitize_key((string) ($_POST['tab'] ?? 'invoice'));
    $docs = $tab === 'quote'
        ? harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_quotes(), 'quote')
        : harmony_crm_finance_filter_documents(harmony_crm_finance_load_all_invoices(), 'invoice');

    $rows = [];
    $rows[] = ['type', 'reference', 'title', 'ht', 'ttc', 'date', 'client', 'organisation', 'statut'];
    foreach ($docs as $doc) {
        $rows[] = [
            $doc['type'],
            $doc['reference'],
            $doc['title'],
            harmony_crm_finance_format_cents((int) $doc['amount_ht_cents'], false),
            harmony_crm_finance_format_cents((int) $doc['amount_ttc_cents'], false),
            $doc['issue_date'] ?: $doc['sent_date'],
            $doc['contact_name'],
            $doc['organization_name'],
            $doc['status'] ?? $doc['payment_state'] ?? '',
        ];
    }

    $csv = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
        fputcsv($csv, $row, ';');
    }
    rewind($csv);
    $content = stream_get_contents($csv) ?: '';
    fclose($csv);

    wp_send_json_success(['csv' => $content, 'filename' => 'finances-' . $tab . '-' . gmdate('Y-m-d') . '.csv']);
}

function harmony_crm_register_finance_post_types(): void
{
    register_post_type(HARMONY_CRM_QUOTE_POST_TYPE, [
        'labels'   => ['name' => __('Devis CRM', 'default')],
        'public'   => false,
        'show_ui'  => false,
        'supports' => ['title'],
    ]);
    register_post_type(HARMONY_CRM_INVOICE_POST_TYPE, [
        'labels'   => ['name' => __('Factures CRM', 'default')],
        'public'   => false,
        'show_ui'  => false,
        'supports' => ['title'],
    ]);
}
add_action('init', 'harmony_crm_register_finance_post_types', 5);

/**
 * Jeu de données éphémère pour les tests d’acceptation (marqué meta _harmony_finance_acceptance_test).
 *
 * @return array{ok: bool, messages: string[]}
 */
function harmony_crm_finance_run_acceptance_tests(): array
{
    $messages = [];
    $failed = false;
    $assert = static function (bool $cond, string $label) use (&$messages, &$failed): void {
        if ($cond) {
            $messages[] = 'OK — ' . $label;
        } else {
            $failed = true;
            $messages[] = 'ÉCHEC — ' . $label;
        }
    };

    $cleanup = static function (): void {
        $ids = get_posts([
            'post_type'              => [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE],
            'post_status'            => 'any',
            'posts_per_page'         => -1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'meta_query'             => [
                [
                    'key'   => '_harmony_finance_acceptance_test',
                    'value' => '1',
                ],
            ],
        ]);
        foreach ($ids as $id) {
            wp_delete_post((int) $id, true);
        }
    };

    $insert_quote = static function (string $ref, int $ht_cents, string $sent_date, string $status = 'sent'): int {
        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_QUOTE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $ref,
        ], true);
        update_post_meta($id, '_harmony_finance_acceptance_test', '1');
        update_post_meta($id, '_harmony_reference', $ref);
        update_post_meta($id, '_harmony_amount_ht_cents', $ht_cents);
        update_post_meta($id, '_harmony_amount_ttc_cents', $ht_cents);
        update_post_meta($id, '_harmony_issue_date', $sent_date);
        update_post_meta($id, '_harmony_sent_date', $status === 'draft' ? '' : $sent_date);
        update_post_meta($id, '_harmony_quote_status', $status);

        return $id;
    };

    $insert_invoice = static function (string $ref, int $ht_cents, int $ttc_cents, string $issue_date, int $quote_id = 0): int {
        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_INVOICE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $ref,
        ], true);
        update_post_meta($id, '_harmony_finance_acceptance_test', '1');
        update_post_meta($id, '_harmony_reference', $ref);
        update_post_meta($id, '_harmony_amount_ht_cents', $ht_cents);
        update_post_meta($id, '_harmony_amount_ttc_cents', $ttc_cents);
        update_post_meta($id, '_harmony_issue_date', $issue_date);
        update_post_meta($id, '_harmony_quote_id', $quote_id);

        return $id;
    };

    $append_payment = static function (int $invoice_id, int $amount_cents, string $received_date): void {
        $payments = harmony_crm_finance_invoice_payments($invoice_id);
        $payments[] = [
            'id'            => wp_generate_password(10, false, false),
            'received_date' => $received_date,
            'amount_cents'  => $amount_cents,
            'method'        => 'test',
            'reference'     => '',
            'created_at'    => gmdate('c'),
        ];
        update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, $payments);
    };

    $balance_as_of = static function (int $invoice_id, string $as_of): int {
        $ttc = (int) get_post_meta($invoice_id, '_harmony_amount_ttc_cents', true);
        $paid = 0;
        foreach (harmony_crm_finance_invoice_payments($invoice_id) as $payment) {
            $rd = (string) ($payment['received_date'] ?? '');
            if ($rd !== '' && $rd <= $as_of) {
                $paid += (int) ($payment['amount_cents'] ?? 0);
            }
        }

        return max(0, $ttc - $paid);
    };

    $cleanup();

    $quote_id = $insert_quote('ACCEPT-DEV-1', 100000, '2026-12-15', 'sent');
    $invoice_id = $insert_invoice('ACCEPT-FAC-1', 100000, 120000, '2027-01-10', $quote_id);
    $append_payment($invoice_id, 60000, '2027-02-15');
    $append_payment($invoice_id, 60000, '2027-03-20');

    $period_all = ['preset' => 'all', 'from' => '', 'to' => '', 'compare' => false, 'month' => ''];
    $dash = harmony_crm_finance_build_dashboard($period_all);
    $series = $dash['series'];

    $assert(($series['quotes_ht']['2026-12'] ?? 0) === 100000, 'décembre 2026 — devis envoyés HT 1 000 €');
    $assert(($series['invoices_ht']['2027-01'] ?? 0) === 100000, 'janvier 2027 — facture émise HT');
    $assert(($series['payments_ttc']['2027-02'] ?? 0) === 60000, 'février 2027 — encaissement 600 € TTC');
    $assert(($series['payments_ttc']['2027-03'] ?? 0) === 60000, 'mars 2027 — encaissement 600 € TTC');
    $assert(harmony_crm_finance_invoice_payment_state($invoice_id) === 'paid', 'facture payée après les deux règlements');
    update_post_meta($invoice_id, HARMONY_CRM_FINANCE_PAYMENTS_META, []);
    $assert(harmony_crm_finance_invoice_payment_state($invoice_id) === 'unpaid', 'facture à payer après annulation des encaissements');
    $assert(harmony_crm_finance_invoice_balance_cents($invoice_id) === 120000, 'solde TTC rétabli après annulation');
    $append_payment($invoice_id, 60000, '2027-02-15');
    $append_payment($invoice_id, 60000, '2027-03-20');
    $assert($balance_as_of($invoice_id, '2027-02-28') === 60000, 'au 28 février 2027 — reste à encaisser 600 € TTC');

    $dash_feb = harmony_crm_finance_build_dashboard([
        'preset' => 'custom',
        'from'   => '2027-02-01',
        'to'     => '2027-02-28',
        'compare' => false,
        'month'  => '',
    ]);
    $assert(($dash_feb['series']['payments_ttc']['2027-02'] ?? 0) === 60000, 'période février — un seul encaissement dans les agrégats');

    $partial_id = $insert_invoice('ACCEPT-FAC-PART', 50000, 60000, '2027-02-01', 0);
    $append_payment($partial_id, 30000, '2027-02-10');
    $assert(harmony_crm_finance_invoice_payment_state($partial_id) === 'partial', 'facture partiellement payée en février');

    $second_invoice = $insert_invoice('ACCEPT-FAC-2', 20000, 24000, '2027-01-20', $quote_id);
    $dash_quotes = harmony_crm_finance_build_dashboard([
        'preset' => 'custom',
        'from'   => '2026-12-01',
        'to'     => '2026-12-31',
        'compare' => false,
        'month'  => '',
    ]);
    $assert(($dash_quotes['kpi']['quotes_sent_count'] ?? 0) === 1, 'deux factures sur un devis ne doublent pas le compteur de devis envoyés');
    $assert(($dash_quotes['kpi']['quotes_sent_ht'] ?? 0) === 100000, 'montant HT devis inchangé avec plusieurs factures liées');

    $draft_id = $insert_quote('ACCEPT-DRAFT', 50000, '2026-12-20', 'draft');
    $dash_dec = harmony_crm_finance_build_dashboard([
        'preset' => 'custom',
        'from'   => '2026-12-01',
        'to'     => '2026-12-31',
        'compare' => false,
        'month'  => '',
    ]);
    $assert(($dash_dec['kpi']['quotes_sent_count'] ?? 0) === 1, 'brouillon sans envoi exclu des devis envoyés');

    update_post_meta($quote_id, '_harmony_quote_status', 'accepted');
    $dash_after = harmony_crm_finance_build_dashboard([
        'preset' => 'custom',
        'from'   => '2026-12-01',
        'to'     => '2026-12-31',
        'compare' => false,
        'month'  => '',
    ]);
    $assert(($dash_after['series']['quotes_ht']['2026-12'] ?? 0) === 100000, 'changement de statut ne déplace pas le devis envoyé');

    $cleanup();
    unset($draft_id, $quote_id, $invoice_id, $second_invoice, $partial_id);

    return ['ok' => !$failed, 'messages' => $messages];
}

function harmony_crm_finance_delete_demo_seed(): int
{
    $ids = get_posts([
        'post_type'              => [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE],
        'post_status'            => 'any',
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'meta_query'             => [
            [
                'key'   => HARMONY_CRM_FINANCE_DEMO_SEED_META,
                'value' => '1',
            ],
        ],
    ]);
    $deleted = 0;
    foreach ($ids as $post_id) {
        if (wp_delete_post((int) $post_id, true)) {
            $deleted++;
        }
    }

    return $deleted;
}

/**
 * Supprime tous les devis et factures (toutes sources).
 */
function harmony_crm_finance_delete_all_documents(): int
{
    $ids = get_posts([
        'post_type'              => [HARMONY_CRM_QUOTE_POST_TYPE, HARMONY_CRM_INVOICE_POST_TYPE],
        'post_status'            => 'any',
        'posts_per_page'         => -1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ]);
    $deleted = 0;
    foreach ($ids as $post_id) {
        if (wp_delete_post((int) $post_id, true)) {
            $deleted++;
        }
    }

    return $deleted;
}

/**
 * @return list<string> Clés YYYY-MM sur les $months derniers mois calendaires (du plus ancien au plus récent).
 */
function harmony_crm_finance_seed_rolling_month_keys(int $months = 12): array
{
    $months = max(1, $months);
    $anchor = new DateTimeImmutable('first day of this month', wp_timezone());
    $keys = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $keys[] = $anchor->modify(sprintf('-%d months', $i))->format('Y-m');
    }

    return $keys;
}

function harmony_crm_finance_random_date_in_month(string $year_month): string
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $year_month, $matches)) {
        return gmdate('Y-m-d');
    }
    $year = (int) $matches[1];
    $month = (int) $matches[2];
    $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), wp_timezone());
    $last_day = (int) $first->format('t');
    $day = wp_rand(1, max(1, $last_day));

    return $first->setDate($year, $month, $day)->format('Y-m-d');
}

function harmony_crm_finance_random_date_between(string $from_ymd, string $to_ymd): string
{
    $from_ts = strtotime($from_ymd);
    $to_ts = strtotime($to_ymd);
    if ($from_ts === false || $to_ts === false || $to_ts <= $from_ts) {
        return $from_ymd;
    }

    return gmdate('Y-m-d', wp_rand($from_ts, $to_ts));
}

/**
 * @return array{quotes: int, invoices: int, contacts_used: int}
 */
function harmony_crm_finance_seed_demo(
    int $quote_count = 54,
    int $invoice_count = 48,
    bool $replace = false,
    int $months = 12,
): array {
    if (function_exists('set_time_limit')) {
        set_time_limit(0);
    }
    $quote_count = max(0, $quote_count);
    $invoice_count = max(0, $invoice_count);
    $months = max(1, min(36, $months));

    if ($replace) {
        harmony_crm_finance_delete_all_documents();
    }

    $contact_ids = get_posts([
        'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
        'post_status'            => 'publish',
        'posts_per_page'         => 80,
        'fields'                 => 'ids',
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
    ]);
    if ($contact_ids === [] && function_exists('harmony_crm_seed_contacts')) {
        harmony_crm_seed_contacts(40, false);
        $contact_ids = get_posts([
            'post_type'              => HARMONY_CRM_CONTACT_POST_TYPE,
            'post_status'            => 'publish',
            'posts_per_page'         => 80,
            'fields'                 => 'ids',
            'orderby'                => 'date',
            'order'                  => 'DESC',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
        ]);
    }

    $client_names = [
        'Atelier Lumière', 'Boutique Rivage', 'Cabinet Rivière', 'Dataflow SAS', 'Éclipse Media',
        'Ferme des Acacias', 'Groupe Horizon', 'Helios Conseil', 'Immo Plein Sud', 'Jardin & Co',
        'Kline Digital', 'Lézard Créatif', 'Maison Orval', 'Nordéa Transport', 'Océane Design',
        'Printemps Vert', 'Quartz Analytics', 'Réseau Atlas', 'Studio Marnay', 'Tisséo Pro',
        'Utile & Fils', 'Vecteur 8', 'West Park Hôtel', 'Xenon Labs', 'Yacht Services',
        'Zénith Avocats', 'Agora Formation', 'Bâtisseurs Unis', 'Côté Saveurs', 'Delta Industrie',
    ];
    $quote_statuses = ['sent', 'sent', 'sent', 'sent', 'accepted', 'accepted', 'refused', 'expired', 'draft'];
    $month_slots = harmony_crm_finance_seed_rolling_month_keys($months);
    $notes = __('Jeu de données réaliste (12 mois glissants).', 'default');

    wp_suspend_cache_addition(true);
    $quotes_created = 0;
    $quote_ids_by_month = [];

    for ($i = 1; $i <= $quote_count; $i++) {
        $slot = $month_slots[($i - 1) % count($month_slots)];
        $issue_date = harmony_crm_finance_random_date_in_month($slot);
        $status = $quote_statuses[$i % count($quote_statuses)];
        $sent_date = $status === 'draft' ? '' : $issue_date;
        $client = $client_names[($i - 1) % count($client_names)];
        $contact_id = $contact_ids !== [] ? (int) $contact_ids[($i - 1) % count($contact_ids)] : 0;
        $ht_cents = wp_rand(800, 12000) * 100;
        $ttc_cents = (int) round($ht_cents * 1.2);
        $seq = isset($quote_ids_by_month[$slot]) ? count($quote_ids_by_month[$slot]) + 1 : 1;
        $reference = sprintf('DEV-%s-%02d', str_replace('-', '', $slot), $seq);

        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_QUOTE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $reference,
        ], true);
        if ($id <= 0) {
            continue;
        }
        update_post_meta($id, HARMONY_CRM_FINANCE_DEMO_SEED_META, '1');
        update_post_meta($id, '_harmony_reference', $reference);
        update_post_meta($id, '_harmony_title', 'Prestation — ' . $client);
        update_post_meta($id, '_harmony_amount_ht_cents', $ht_cents);
        update_post_meta($id, '_harmony_amount_ttc_cents', $ttc_cents);
        update_post_meta($id, '_harmony_issue_date', $issue_date);
        update_post_meta($id, '_harmony_created_date', $issue_date);
        update_post_meta($id, '_harmony_sent_date', $sent_date);
        update_post_meta($id, '_harmony_valid_until', date('Y-m-d', strtotime($issue_date . ' +45 days')));
        update_post_meta($id, '_harmony_quote_status', $status);
        update_post_meta($id, '_harmony_contact_id', $contact_id);
        update_post_meta($id, '_harmony_organization_id', 0);
        update_post_meta($id, '_harmony_dossier', 'Devis ' . $slot);
        update_post_meta($id, '_harmony_notes', $notes);
        harmony_crm_finance_append_history($id, 'quote_created');
        $quote_ids_by_month[$slot] ??= [];
        $quote_ids_by_month[$slot][] = $id;
        $quotes_created++;
    }

    $invoice_payment_plan = [
        'paid', 'paid', 'paid', 'paid', 'paid', 'paid', 'paid',
        'partial', 'partial', 'partial',
        'unpaid', 'unpaid', 'unpaid',
        'overdue', 'overdue',
    ];
    $today = gmdate('Y-m-d');
    $invoices_created = 0;
    $invoice_seq_by_month = [];

    for ($i = 1; $i <= $invoice_count; $i++) {
        $slot = $month_slots[($i - 1) % count($month_slots)];
        $issue_date = harmony_crm_finance_random_date_in_month($slot);
        $client = $client_names[($i + 7) % count($client_names)];
        $contact_id = $contact_ids !== [] ? (int) $contact_ids[($i + 3) % count($contact_ids)] : 0;
        $ht_cents = wp_rand(1200, 18000) * 100;
        $ttc_cents = (int) round($ht_cents * 1.2);
        $invoice_seq_by_month[$slot] = ($invoice_seq_by_month[$slot] ?? 0) + 1;
        $reference = sprintf('FAC-%s-%02d', str_replace('-', '', $slot), $invoice_seq_by_month[$slot]);
        $month_quotes = $quote_ids_by_month[$slot] ?? [];
        $quote_id = $month_quotes !== [] && wp_rand(0, 2) !== 0
            ? (int) $month_quotes[array_rand($month_quotes)]
            : 0;

        $id = (int) wp_insert_post([
            'post_type'   => HARMONY_CRM_INVOICE_POST_TYPE,
            'post_status' => 'publish',
            'post_title'  => $reference,
        ], true);
        if ($id <= 0) {
            continue;
        }

        $plan = $invoice_payment_plan[($i - 1) % count($invoice_payment_plan)];
        $due_date = date('Y-m-d', strtotime($issue_date . ' +30 days'));
        if ($issue_date >= $today) {
            $plan = wp_rand(0, 1) === 1 ? 'unpaid' : 'draft_unpaid';
        }
        if ($plan === 'overdue') {
            $due_date = harmony_crm_finance_random_date_between(
                date('Y-m-d', strtotime($issue_date . ' +10 days')),
                date('Y-m-d', strtotime($today . ' -1 day')),
            );
            if ($due_date >= $today) {
                $due_date = date('Y-m-d', strtotime($today . ' -7 days'));
            }
        } elseif ($plan === 'unpaid' || $plan === 'draft_unpaid') {
            $due_date = harmony_crm_finance_random_date_between(
                $today,
                date('Y-m-d', strtotime($today . ' +45 days')),
            );
            $plan = 'unpaid';
        }

        update_post_meta($id, HARMONY_CRM_FINANCE_DEMO_SEED_META, '1');
        update_post_meta($id, '_harmony_reference', $reference);
        update_post_meta($id, '_harmony_title', 'Facturation — ' . $client);
        update_post_meta($id, '_harmony_amount_ht_cents', $ht_cents);
        update_post_meta($id, '_harmony_amount_ttc_cents', $ttc_cents);
        update_post_meta($id, '_harmony_issue_date', $issue_date);
        update_post_meta($id, '_harmony_due_date', $due_date);
        update_post_meta($id, '_harmony_contact_id', $contact_id);
        update_post_meta($id, '_harmony_organization_id', 0);
        update_post_meta($id, '_harmony_quote_id', $quote_id);
        update_post_meta($id, '_harmony_dossier', 'Facture ' . $slot);
        update_post_meta($id, '_harmony_notes', $notes);
        harmony_crm_finance_append_history($id, 'invoice_created');

        $payments = [];
        $pay_cap = $today < $due_date ? $today : $due_date;
        if ($plan === 'paid') {
            $pay_from = date('Y-m-d', strtotime($issue_date . ' +5 days'));
            $pay_to = date('Y-m-d', strtotime($issue_date . ' +45 days'));
            if ($pay_to > $today) {
                $pay_to = $today;
            }
            if ($pay_from > $pay_to) {
                $pay_from = $issue_date;
            }
            $pay_date = harmony_crm_finance_random_date_between($pay_from, $pay_to);
            $payments[] = [
                'id'            => wp_generate_password(10, false, false),
                'received_date' => $pay_date,
                'amount_cents'  => $ttc_cents,
                'method'        => 'virement',
                'reference'     => 'VIR-' . $reference,
                'created_at'    => gmdate('c'),
            ];
        } elseif ($plan === 'partial') {
            $first = (int) round($ttc_cents * (wp_rand(40, 70) / 100));
            $pay_from = date('Y-m-d', strtotime($issue_date . ' +5 days'));
            $pay_to = $pay_cap;
            if ($pay_from > $pay_to) {
                $pay_from = $issue_date;
            }
            $pay_date = harmony_crm_finance_random_date_between($pay_from, $pay_to);
            $payments[] = [
                'id'            => wp_generate_password(10, false, false),
                'received_date' => $pay_date,
                'amount_cents'  => $first,
                'method'        => 'carte',
                'reference'     => 'ACOMPTE-' . $reference,
                'created_at'    => gmdate('c'),
            ];
        }
        if ($payments !== []) {
            update_post_meta($id, HARMONY_CRM_FINANCE_PAYMENTS_META, $payments);
            harmony_crm_finance_append_history($id, 'payment_recorded', ['count' => count($payments)]);
        }

        $invoices_created++;
    }

    wp_suspend_cache_addition(false);

    if (function_exists('harmony_crm_bump_board_revision')) {
        harmony_crm_bump_board_revision();
    }

    return [
        'quotes'         => $quotes_created,
        'invoices'       => $invoices_created,
        'contacts_used'  => count($contact_ids),
        'months'         => count($month_slots),
        'from_month'     => $month_slots[0] ?? '',
        'to_month'       => $month_slots[array_key_last($month_slots)] ?? '',
    ];
}

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    \WP_CLI::add_command('harmony seed-finances-demo', static function (array $args, array $assoc_args): void {
        $quotes = isset($assoc_args['quotes']) ? (int) $assoc_args['quotes'] : 54;
        $invoices = isset($assoc_args['invoices']) ? (int) $assoc_args['invoices'] : 48;
        $months = isset($assoc_args['months']) ? (int) $assoc_args['months'] : 12;
        $replace = !empty($assoc_args['replace']);
        $result = harmony_crm_finance_seed_demo($quotes, $invoices, $replace, $months);
        \WP_CLI::success(sprintf(
            '%d devis et %d factures créés sur %d mois (%d contacts).',
            $result['quotes'],
            $result['invoices'],
            $result['months'] ?? $months,
            $result['contacts_used'],
        ));
        if (!empty($result['from_month']) && !empty($result['to_month'])) {
            \WP_CLI::log(sprintf('Période couverte : %s → %s.', $result['from_month'], $result['to_month']));
        }
        \WP_CLI::log('Réimport complet : wp harmony seed-finances-demo --replace');
    });

    \WP_CLI::add_command('harmony test-finances', static function (): void {
        $result = harmony_crm_finance_run_acceptance_tests();
        foreach ($result['messages'] as $line) {
            if (str_starts_with($line, 'ÉCHEC')) {
                \WP_CLI::warning($line);
            } else {
                \WP_CLI::log($line);
            }
        }
        if ($result['ok']) {
            \WP_CLI::success('Tests finances OK.');
        } else {
            \WP_CLI::error('Au moins un test finances a échoué.', false);
            exit(1);
        }
    });
}

add_action('wp_ajax_harmony_finances_dashboard', 'harmony_crm_finance_ajax_dashboard');
add_action('wp_ajax_harmony_finances_get_document', 'harmony_crm_finance_ajax_get_document');
add_action('wp_ajax_harmony_finances_save_quote', 'harmony_crm_finance_save_quote_from_request');
add_action('wp_ajax_harmony_finances_save_invoice', 'harmony_crm_finance_save_invoice_from_request');
add_action('wp_ajax_harmony_finances_upload_pdf', 'harmony_crm_finance_ajax_upload_pdf');
add_action('wp_ajax_harmony_finances_download_pdf', 'harmony_crm_finance_ajax_download_pdf');
add_action('wp_ajax_harmony_finances_record_payment', 'harmony_crm_finance_record_payment_from_request');
add_action('wp_ajax_harmony_finances_mark_paid', 'harmony_crm_finance_mark_paid_from_request');
add_action('wp_ajax_harmony_finances_export_csv', 'harmony_crm_finance_ajax_export_csv');
add_action('wp_ajax_harmony_finances_list_for_contact', 'harmony_crm_finance_ajax_list_for_contact');
add_action('wp_ajax_harmony_finances_list_for_organization', 'harmony_crm_finance_ajax_list_for_organization');
add_action('wp_ajax_harmony_finances_list_for_project', 'harmony_crm_finance_ajax_list_for_project');
add_action('wp_ajax_harmony_finances_search_linkable_for_project', 'harmony_crm_finance_ajax_search_linkable_for_project');
add_action('wp_ajax_harmony_finances_link_document_to_project', 'harmony_crm_finance_ajax_link_document_to_project');
add_action('wp_ajax_harmony_finances_unlink_document_from_project', 'harmony_crm_finance_ajax_unlink_document_from_project');
add_action('wp_ajax_harmony_finances_search_projects', 'harmony_crm_finance_ajax_search_projects_picker');
add_action('wp_ajax_harmony_finances_update_document_project', 'harmony_crm_finance_ajax_update_document_project');
add_action('wp_ajax_harmony_finances_search_contacts', 'harmony_crm_finance_ajax_search_picker_contacts');
add_action('wp_ajax_harmony_finances_search_organizations', 'harmony_crm_finance_ajax_search_picker_organizations');
add_action('wp_ajax_harmony_finances_adjust_payment', 'harmony_crm_finance_adjust_payment_from_request');
add_action('wp_ajax_harmony_finances_delete_payment', 'harmony_crm_finance_delete_payment_from_request');
add_action('wp_ajax_harmony_finances_mark_unpaid', 'harmony_crm_finance_mark_unpaid_from_request');
add_action('wp_ajax_harmony_finances_delete_document', 'harmony_crm_finance_delete_document_from_request');