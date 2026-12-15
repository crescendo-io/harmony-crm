<?php

declare(strict_types=1);

/**
 * Période « mois en cours » pour les KPI du tableau de bord.
 *
 * @return array{preset: string, from: string, to: string, compare: bool, month: string}
 */
function harmony_crm_dashboard_current_month_period(): array
{
    $year = (int) gmdate('Y');
    $month = gmdate('m');

    return [
        'preset'  => 'custom',
        'from'    => sprintf('%04d-%s-01', $year, $month),
        'to'      => gmdate('Y-m-t'),
        'compare' => false,
        'month'   => '',
    ];
}

/**
 * @param list<array<string, mixed>> $tasks
 * @return array{due_today: int, overdue: int, urgent: list<array<string, mixed>>}
 */
function harmony_crm_dashboard_summarize_tasks(array $tasks, string $today): array
{
    $due_today = 0;
    $overdue = 0;
    $open = [];

    foreach ($tasks as $task) {
        if (!is_array($task) || !empty($task['done'])) {
            continue;
        }
        $due = (string) ($task['due_date'] ?? '');
        if ($due === $today) {
            $due_today++;
        } elseif ($due !== '' && $due < $today) {
            $overdue++;
        }
        $open[] = $task;
    }

    usort($open, static function (array $a, array $b): int {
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

    $urgent = [];
    foreach (array_slice($open, 0, 5) as $task) {
        $contact_id = (string) ($task['contact_id'] ?? '');
        $urgent[] = [
            'id'               => (string) ($task['id'] ?? ''),
            'title'            => (string) ($task['title'] ?? ''),
            'due_date_display' => (string) ($task['due_date_display'] ?? ''),
            'due_date'         => (string) ($task['due_date'] ?? ''),
            'contact_id'       => $contact_id,
            'contact_name'     => (string) ($task['contact_name'] ?? ''),
            'contact_company'  => (string) ($task['contact_company'] ?? ''),
            'overdue'          => (($task['due_date'] ?? '') !== '' && (string) $task['due_date'] < $today),
        ];
    }

    return [
        'due_today' => $due_today,
        'overdue'   => $overdue,
        'urgent'    => $urgent,
    ];
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_build_dashboard_payload(): array
{
    $today = gmdate('Y-m-d');
    $payload = [
        'today'              => $today,
        'can_view_finances'  => harmony_crm_current_user_can_view('finances'),
        'can_view_tasks'     => harmony_crm_current_user_can_view('tasks'),
        'can_view_contacts'  => harmony_crm_current_user_can_view('contacts'),
        'urls'               => [
            'contacts'  => harmony_crm_get_contacts_page_url(),
            'tasks'     => harmony_crm_get_tasks_page_url(),
            'finances'  => harmony_crm_get_finances_page_url(),
            'agenda'    => harmony_crm_get_agenda_page_url(),
        ],
        'actions'            => [
            'tasks_due_today'  => 0,
            'tasks_overdue'    => 0,
            'quotes_pending'   => 0,
            'invoices_overdue' => 0,
        ],
        'tasks_urgent'       => [],
        'invoices_overdue'   => [],
        'contacts_total'     => 0,
        'pipeline'           => [],
        'recent_contacts'    => [],
        'finances'           => null,
    ];

    if ($payload['can_view_tasks'] && function_exists('harmony_crm_collect_tasks_list')) {
        try {
            $task_summary = harmony_crm_dashboard_summarize_tasks(
                harmony_crm_collect_tasks_list(false),
                $today
            );
            $payload['actions']['tasks_due_today'] = $task_summary['due_today'];
            $payload['actions']['tasks_overdue'] = $task_summary['overdue'];
            $payload['tasks_urgent'] = $task_summary['urgent'];
        } catch (Throwable) {
            // Laisser les compteurs à zéro si la collecte des tâches échoue (timeout, etc.).
        }
    }

    if ($payload['can_view_contacts'] && function_exists('harmony_crm_build_dashboard_commercial_payload')) {
        $commercial = harmony_crm_build_dashboard_commercial_payload(6);
        $payload['contacts_total'] = (int) ($commercial['total'] ?? 0);
        $payload['pipeline'] = is_array($commercial['pipeline'] ?? null) ? $commercial['pipeline'] : [];
        $payload['recent_contacts'] = is_array($commercial['recent_contacts'] ?? null) ? $commercial['recent_contacts'] : [];
    }

    if ($payload['can_view_finances'] && function_exists('harmony_crm_finance_load_all_quotes')) {
        $quotes = harmony_crm_finance_load_all_quotes();
        $invoices = harmony_crm_finance_load_all_invoices();

        $quotes_pending = 0;
        foreach ($quotes as $quote) {
            if ((string) ($quote['status'] ?? '') === 'sent') {
                $quotes_pending++;
            }
        }
        $payload['actions']['quotes_pending'] = $quotes_pending;

        $overdue_rows = [];
        foreach ($invoices as $invoice) {
            $balance = (int) ($invoice['balance_cents'] ?? 0);
            if ($balance <= 0 || empty($invoice['overdue'])) {
                continue;
            }
            $client = trim(
                implode(' · ', array_filter([
                    (string) ($invoice['contact_name'] ?? ''),
                    (string) ($invoice['organization_name'] ?? ''),
                ]))
            );
            $overdue_rows[] = [
                'id'            => (int) ($invoice['id'] ?? 0),
                'reference'     => (string) ($invoice['reference'] ?? ''),
                'client_label'  => $client !== '' ? $client : '—',
                'balance_label' => (string) ($invoice['balance_label'] ?? ''),
                'due_date'         => (string) ($invoice['due_date'] ?? ''),
                'due_date_display' => harmony_crm_format_date_short((string) ($invoice['due_date'] ?? '')),
                'balance_cents'    => $balance,
            ];
        }
        usort($overdue_rows, static function (array $a, array $b): int {
            $due_cmp = strcmp((string) ($a['due_date'] ?? ''), (string) ($b['due_date'] ?? ''));
            if ($due_cmp !== 0) {
                return $due_cmp;
            }

            return ($b['balance_cents'] ?? 0) <=> ($a['balance_cents'] ?? 0);
        });
        $payload['actions']['invoices_overdue'] = count($overdue_rows);
        foreach (array_slice($overdue_rows, 0, 5) as $row) {
            unset($row['balance_cents']);
            $payload['invoices_overdue'][] = $row;
        }

        $period = harmony_crm_dashboard_current_month_period();
        $finance_dash = harmony_crm_finance_build_dashboard($period, $quotes, $invoices);
        $kpi = $finance_dash['kpi'] ?? [];
        $payload['finances'] = [
            'period_label' => harmony_crm_finance_period_label($period),
            'kpi'          => [
                'quotes_sent_count'     => (int) ($kpi['quotes_sent_count'] ?? 0),
                'quotes_sent_ht_label'  => (string) ($kpi['quotes_sent_ht_label'] ?? ''),
                'invoiced_ht_label'     => (string) ($kpi['invoiced_ht_label'] ?? ''),
                'collected_ttc_label'   => (string) ($kpi['collected_ttc_label'] ?? ''),
                'balance_ttc_label'     => (string) ($kpi['balance_ttc_label'] ?? ''),
                'overdue_ttc_label'     => (string) ($kpi['overdue_ttc_label'] ?? ''),
                'balance_as_of'         => (string) ($kpi['balance_as_of'] ?? $today),
                'balance_as_of_display' => harmony_crm_format_date_short((string) ($kpi['balance_as_of'] ?? $today)),
            ],
        ];
    }

    return $payload;
}

function harmony_crm_ajax_dashboard_summary(): void
{
    harmony_crm_assert_pipeline_ajax_request('dashboard');

    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }

    try {
        wp_send_json_success(harmony_crm_build_dashboard_payload());
    } catch (Throwable $exception) {
        $message = __('Impossible de charger le tableau de bord.', 'default');
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $message .= ' ' . $exception->getMessage();
        }
        wp_send_json_error(['message' => $message], 500);
    }
}

add_action('wp_ajax_harmony_dashboard_summary', 'harmony_crm_ajax_dashboard_summary');