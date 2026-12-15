<?php

declare(strict_types=1);

/**
 * Extraction texte + champs métier depuis un PDF (devis / facture FR).
 */

function harmony_crm_finance_validate_uploaded_pdf(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        return ['error' => __('Téléversement impossible.', 'default')];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['error' => __('Fichier invalide.', 'default')];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > HARMONY_CRM_FINANCE_MAX_PDF_BYTES) {
        return ['error' => __('PDF trop volumineux (max 15 Mo).', 'default')];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp) ?: '';
    if ($mime !== 'application/pdf') {
        return ['error' => __('Seuls les PDF sont acceptés.', 'default')];
    }

    return ['path' => $tmp];
}

function harmony_crm_finance_pdf_extract_text(string $path): string
{
    if (!is_readable($path) || !class_exists(\Smalot\PdfParser\Parser::class)) {
        return '';
    }
    try {
        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($path);
        $text = $pdf->getText();

        return is_string($text) ? $text : '';
    } catch (\Throwable $e) {
        return '';
    }
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_finance_cents_to_form_amount(int $cents): string
{
    if ($cents <= 0) {
        return '';
    }
    $euros = intdiv($cents, 100);
    $rem = $cents % 100;

    return number_format($euros, 0, '', ' ') . ',' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
}

function harmony_crm_finance_parse_french_date_token(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^(\d{1,2})[\/\.\-](\d{1,2})[\/\.\-](\d{4})$/', $raw, $m)) {
        return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
    }
    $months = [
        'janvier' => '01', 'février' => '02', 'fevrier' => '02', 'mars' => '03', 'avril' => '04',
        'mai' => '05', 'juin' => '06', 'juillet' => '07', 'août' => '08', 'aout' => '08',
        'septembre' => '09', 'octobre' => '10', 'novembre' => '11', 'décembre' => '12', 'decembre' => '12',
    ];
    if (preg_match('/^(\d{1,2})\s+([a-zéèû]+)\s+(\d{4})$/iu', $raw, $m)) {
        $mon = $months[function_exists('mb_strtolower') ? mb_strtolower($m[2]) : strtolower($m[2])] ?? '';

        return $mon !== '' ? sprintf('%04d-%02d-%02d', (int) $m[3], (int) $mon, (int) $m[1]) : '';
    }

    return harmony_crm_finance_normalize_date($raw);
}

function harmony_crm_finance_match_labeled_date(string $text, array $labels): string
{
    foreach ($labels as $label) {
        $pattern = '/(?:' . $label . ')\s*[:.]?\s*(\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{4}|\d{1,2}\s+[a-zéèû]+?\s+\d{4})/iu';
        if (preg_match($pattern, $text, $m)) {
            $d = harmony_crm_finance_parse_french_date_token($m[1]);
            if ($d !== '') {
                return $d;
            }
        }
    }

    return '';
}

function harmony_crm_finance_match_labeled_amount_cents(string $text, array $labels): int
{
    foreach ($labels as $label) {
        $pattern = '/(?:' . $label . ')\s*[:.]?\s*(?:EUR\s*)?([\d\s\u{00a0}]+(?:[.,]\d{1,2})?)\s*€?/iu';
        if (preg_match($pattern, $text, $m)) {
            $c = harmony_crm_finance_parse_money_to_cents($m[1]);
            if ($c > 0) {
                return $c;
            }
        }
    }

    return 0;
}

function harmony_crm_finance_guess_document_type(string $text): string
{
    $lower = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
    $invoice_score = 0;
    $quote_score = 0;
    if (str_contains($lower, 'facture')) {
        $invoice_score += 3;
    }
    if (str_contains($lower, 'devis')) {
        $quote_score += 3;
    }
    if (preg_match('/\b(avoir|échéance|echeance|tva)\b/ui', $lower)) {
        $invoice_score += 1;
    }
    if (preg_match('/\b(validité|validite|offre)\b/ui', $lower)) {
        $quote_score += 1;
    }

    return $invoice_score >= $quote_score ? 'invoice' : 'quote';
}

/**
 * @return array<string, mixed>
 */
function harmony_crm_finance_parse_pdf_text(string $text, string $preferred_type = 'quote'): array
{
    $normalized = preg_replace('/\r\n|\r/u', "\n", $text) ?? '';
    $flat = preg_replace('/\s+/u', ' ', $normalized) ?? '';
    $filled = [];
    $notes = [];

    if (trim($normalized) === '') {
        return [
            'detected_type'   => $preferred_type,
            'reference'       => '',
            'title'           => '',
            'amount_ht'       => '',
            'amount_ttc'      => '',
            'issue_date'      => '',
            'due_date'        => '',
            'sent_date'       => '',
            'valid_until'     => '',
            'filled_fields'   => [],
            'extraction_note' => __('Aucun texte extractible (PDF scanné ?). Renseignez les champs manuellement.', 'default'),
        ];
    }

    $detected = harmony_crm_finance_guess_document_type($flat);
    if ($preferred_type === 'auto' || $preferred_type === '') {
        $doc_type = $detected;
    } else {
        $doc_type = $preferred_type;
    }

    $reference = '';
    $ref_patterns = [
        '/\b(?:facture|devis|avoir)\s*(?:n°|nº|no\.?|num[eé]ro|#)\s*[:.]?\s*([A-Za-z0-9][A-Za-z0-9_\-\/\.]+)/iu',
        '/\b(?:réf(?:érence)?|ref\.?)\s*[:.]?\s*([A-Za-z0-9][A-Za-z0-9_\-\/\.]+)/iu',
    ];
    foreach ($ref_patterns as $pattern) {
        if (preg_match($pattern, $flat, $m)) {
            $reference = sanitize_text_field($m[1]);
            break;
        }
    }
    if ($reference !== '') {
        $filled[] = 'reference';
    }

    $lines = array_values(array_filter(array_map('trim', explode("\n", $normalized)), static fn (string $l): bool => $l !== ''));
    $title = '';
    foreach (array_slice($lines, 0, 12) as $line) {
        if (strlen($line) < 4 || strlen($line) > 120) {
            continue;
        }
        if (preg_match('/^(facture|devis|invoice|quote)\b/i', $line)) {
            continue;
        }
        if (preg_match('/^\d+[\/\.\-]/', $line)) {
            continue;
        }
        $title = sanitize_text_field($line);
        break;
    }
    if ($title !== '') {
        $filled[] = 'title';
    }

    $ht = harmony_crm_finance_match_labeled_amount_cents($flat, [
        'total\s+ht', 'montant\s+ht', 'net\s+ht', 'h\.?\s*t\.?', 'hors\s+taxe',
    ]);
    $ttc = harmony_crm_finance_match_labeled_amount_cents($flat, [
        'total\s+ttc', 'montant\s+ttc', 'net\s+à\s+payer', 'net\s+a\s+payer',
        't\.?\s*t\.?\s*c\.?', 'à\s+payer', 'a\s+payer', 'total\s+general',
    ]);
    if ($ht <= 0 && $ttc > 0) {
        $ht = (int) round($ttc / 1.2);
        $notes[] = __('HT estimé à partir du TTC (TVA 20 %).', 'default');
    }
    if ($ttc <= 0 && $ht > 0) {
        $ttc = (int) round($ht * 1.2);
        $notes[] = __('TTC estimé à partir du HT (TVA 20 %).', 'default');
    }

    $issue_date = harmony_crm_finance_match_labeled_date($flat, [
        'date\s+de\s+facture', 'date\s+facture', 'date\s+d\'?émission', 'date\s+d\'?emission', 'date',
    ]);
    if ($issue_date === '' && preg_match('/\b(\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{4})\b/u', $flat, $m)) {
        $issue_date = harmony_crm_finance_parse_french_date_token($m[1]);
    }

    $due_date = harmony_crm_finance_match_labeled_date($flat, [
        'date\s+d\'?échéance', 'date\s+d\'?echeance', 'échéance', 'echeance',
    ]);

    $valid_until = harmony_crm_finance_match_labeled_date($flat, [
        'valable\s+jusqu', 'validité', 'validite', 'offre\s+valable',
    ]);

    $sent_date = $doc_type === 'quote' && $issue_date !== '' ? $issue_date : '';

    if ($ht > 0) {
        $filled[] = 'amount_ht';
    }
    if ($ttc > 0) {
        $filled[] = 'amount_ttc';
    }
    if ($issue_date !== '') {
        $filled[] = 'issue_date';
    }
    if ($due_date !== '') {
        $filled[] = 'due_date';
    }

    $extraction_note = $filled === []
        ? __('Peu d’informations reconnues dans ce PDF. Vérifiez les champs avant enregistrement.', 'default')
        : __('Champs pré-remplis à partir du PDF — vérifiez avant enregistrement.', 'default');
    if ($notes !== []) {
        $extraction_note .= ' ' . implode(' ', $notes);
    }

    return [
        'detected_type'   => $doc_type,
        'reference'       => $reference,
        'title'           => $title,
        'amount_ht'       => harmony_crm_finance_cents_to_form_amount($ht),
        'amount_ttc'      => harmony_crm_finance_cents_to_form_amount($ttc),
        'issue_date'      => $issue_date,
        'due_date'        => $due_date,
        'sent_date'       => $sent_date,
        'valid_until'     => $valid_until,
        'filled_fields'   => $filled,
        'extraction_note' => $extraction_note,
    ];
}

function harmony_crm_finance_ai_system_prompt(): string
{
    return <<<'PROMPT'
Tu analyses un PDF de devis ou de facture (souvent en français, montants en EUR).
Extrais les informations visibles dans le document.

Règles :
- document_type : "quote" (devis) ou "invoice" (facture).
- Montants amount_ht_euros et amount_ttc_euros : nombres décimaux (ex. 1200.5), sans symbole €, ou null si absent.
- Dates au format ISO YYYY-MM-DD uniquement, ou chaîne vide si introuvable.
- sent_date : pour un devis déjà envoyé ; sinon vide.
- valid_until : date de fin de validité d’un devis si présente.
- client_name / client_company : destinataire ou client facturé (pas l’émetteur).
- confidence entre 0 et 1.

Réponds UNIQUEMENT avec un objet JSON valide contenant exactement :
document_type, reference, title, amount_ht_euros, amount_ttc_euros, issue_date, due_date, sent_date, valid_until, client_name, client_company, confidence
PROMPT;
}

/**
 * @param array<int, array<string, mixed>> $messages
 * @return array<string, mixed>|null
 */
function harmony_crm_finance_openai_chat_json(array $messages): ?array
{
    $api_key = harmony_crm_openai_api_key();
    if ($api_key === '') {
        return null;
    }

    $body = [
        'model'           => harmony_crm_openai_pipeline_model(),
        'temperature'     => 0.1,
        'response_format' => ['type' => 'json_object'],
        'messages'        => $messages,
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
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('harmony_finances OpenAI HTTP ' . $code . ': ' . wp_remote_retrieve_body($response));
        }

        return null;
    }

    $raw = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($raw)) {
        return null;
    }

    $content = (string) ($raw['choices'][0]['message']['content'] ?? '');
    $parsed = json_decode($content, true);

    return is_array($parsed) ? $parsed : null;
}

function harmony_crm_finance_ai_amount_to_form($value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    if (is_numeric($value)) {
        $cents = (int) round((float) $value * 100);

        return harmony_crm_finance_cents_to_form_amount($cents);
    }

    return harmony_crm_finance_cents_to_form_amount(harmony_crm_finance_parse_money_to_cents((string) $value));
}

function harmony_crm_finance_ai_normalize_date_field(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        return $raw;
    }

    return harmony_crm_finance_normalize_date(harmony_crm_finance_parse_french_date_token($raw));
}

/**
 * @param array<string, mixed> $ai
 * @return array<string, mixed>
 */
function harmony_crm_finance_suggestions_from_ai(array $ai, string $preferred_type): array
{
    $doc_type = sanitize_key((string) ($ai['document_type'] ?? ''));
    if (!in_array($doc_type, ['quote', 'invoice'], true)) {
        $doc_type = in_array($preferred_type, ['quote', 'invoice'], true) ? $preferred_type : 'invoice';
    }

    $reference = sanitize_text_field((string) ($ai['reference'] ?? ''));
    $title = sanitize_text_field((string) ($ai['title'] ?? ''));
    $issue_date = harmony_crm_finance_ai_normalize_date_field((string) ($ai['issue_date'] ?? ''));
    $due_date = harmony_crm_finance_ai_normalize_date_field((string) ($ai['due_date'] ?? ''));
    $sent_date = harmony_crm_finance_ai_normalize_date_field((string) ($ai['sent_date'] ?? ''));
    $valid_until = harmony_crm_finance_ai_normalize_date_field((string) ($ai['valid_until'] ?? ''));
    $amount_ht = harmony_crm_finance_ai_amount_to_form($ai['amount_ht_euros'] ?? null);
    $amount_ttc = harmony_crm_finance_ai_amount_to_form($ai['amount_ttc_euros'] ?? null);

    if ($doc_type === 'quote' && $sent_date === '' && $issue_date !== '') {
        $sent_date = $issue_date;
    }

    $client_name = sanitize_text_field((string) ($ai['client_name'] ?? ''));
    $client_company = sanitize_text_field((string) ($ai['client_company'] ?? ''));
    $contact_id = 0;
    $organization_id = 0;
    $contact_display = $client_name;
    if ($client_company !== '') {
        $contact_display = $client_name !== '' ? $client_name . ' — ' . $client_company : $client_company;
    }

    if ($client_name !== '' && function_exists('harmony_crm_search_task_picker_contacts')) {
        $matches = harmony_crm_search_task_picker_contacts($client_name, 8);
        foreach ($matches as $row) {
            $name = (string) ($row['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if (strcasecmp($name, $client_name) === 0 || str_contains(function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name), function_exists('mb_strtolower') ? mb_strtolower($client_name) : strtolower($client_name))) {
                $contact_id = (int) ($row['id'] ?? 0);
                $contact_display = harmony_crm_finance_contact_label($contact_id) ?: $contact_display;
                break;
            }
        }
    }

    $filled = [];
    foreach (['reference' => $reference, 'title' => $title, 'amount_ht' => $amount_ht, 'amount_ttc' => $amount_ttc, 'issue_date' => $issue_date] as $key => $val) {
        if ($val !== '') {
            $filled[] = $key;
        }
    }

    $confidence = (float) ($ai['confidence'] ?? 0);
    $note = sprintf(
        /* translators: %s: confidence score 0-100 */
        __('Extraction IA — vérifiez les champs (confiance ~%s %%).', 'default'),
        (string) max(0, min(100, (int) round($confidence * 100)))
    );

    return [
        'detected_type'     => $doc_type,
        'reference'         => $reference,
        'title'             => $title,
        'amount_ht'         => $amount_ht,
        'amount_ttc'        => $amount_ttc,
        'issue_date'        => $issue_date,
        'due_date'          => $due_date,
        'sent_date'         => $sent_date,
        'valid_until'       => $valid_until,
        'contact_id'        => $contact_id,
        'organization_id'   => $organization_id,
        'contact_name'      => $contact_display,
        'organization_name' => $client_company,
        'filled_fields'     => $filled,
        'extraction_note'   => $note,
    ];
}

/**
 * @return array{suggestions: array<string, mixed>, method: string}|null
 */
function harmony_crm_finance_openai_extract_from_pdf(string $path, string $preferred_type): ?array
{
    if (harmony_crm_openai_api_key() === '') {
        return null;
    }

    if (!is_readable($path)) {
        return null;
    }

    $pdf_bytes = file_get_contents($path);
    if ($pdf_bytes === false || $pdf_bytes === '') {
        return null;
    }

    $filename = sanitize_file_name((string) ($_FILES['pdf']['name'] ?? 'document.pdf'));
    if ($filename === '' || !str_ends_with(strtolower($filename), '.pdf')) {
        $filename = 'document.pdf';
    }

    $type_hint = match ($preferred_type) {
        'invoice' => __('Le formulaire attend une facture.', 'default'),
        'quote'   => __('Le formulaire attend un devis.', 'default'),
        default   => __('Déduis s’il s’agit d’un devis ou d’une facture.', 'default'),
    };

    $system = harmony_crm_finance_ai_system_prompt();
    $b64 = base64_encode($pdf_bytes);

    $messages_pdf = [
        ['role' => 'system', 'content' => $system],
        [
            'role'    => 'user',
            'content' => [
                [
                    'type' => 'text',
                    'text' => "Analyse le PDF joint et renvoie le JSON demandé.\n" . $type_hint,
                ],
                [
                    'type' => 'file',
                    'file' => [
                        'filename'  => $filename,
                        'file_data' => 'data:application/pdf;base64,' . $b64,
                    ],
                ],
            ],
        ],
    ];

    $parsed = harmony_crm_finance_openai_chat_json($messages_pdf);
    $method = 'openai_pdf';

    if ($parsed === null) {
        $text = harmony_crm_finance_pdf_extract_text($path);
        $text = trim($text);
        if (strlen($text) > 12000) {
            $text = substr($text, 0, 12000) . "\n…";
        }
        if ($text !== '') {
            $messages_text = [
                ['role' => 'system', 'content' => $system],
                [
                    'role'    => 'user',
                    'content' => "Texte extrait du PDF :\n\n" . $text . "\n\n" . $type_hint,
                ],
            ];
            $parsed = harmony_crm_finance_openai_chat_json($messages_text);
            $method = 'openai_text';
        }
    }

    if ($parsed === null && class_exists('Imagick')) {
        try {
            $image = new Imagick();
            $image->setResolution(144, 144);
            $image->readImage($path . '[0]');
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(88);
            $jpeg = $image->getImageBlob();
            $image->clear();
            $image->destroy();
            if ($jpeg !== '') {
                $messages_vision = [
                    ['role' => 'system', 'content' => $system],
                    [
                        'role'    => 'user',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => "Voici la première page du PDF (image). Extrais le JSON demandé.\n" . $type_hint,
                            ],
                            [
                                'type'      => 'image_url',
                                'image_url' => [
                                    'url'    => 'data:image/jpeg;base64,' . base64_encode($jpeg),
                                    'detail' => 'high',
                                ],
                            ],
                        ],
                    ],
                ];
                $parsed = harmony_crm_finance_openai_chat_json($messages_vision);
                $method = 'openai_vision';
            }
        } catch (\Throwable $e) {
            $parsed = null;
        }
    }

    if ($parsed === null) {
        return null;
    }

    return [
        'suggestions' => harmony_crm_finance_suggestions_from_ai($parsed, $preferred_type),
        'method'      => $method,
    ];
}

function harmony_crm_finance_ajax_parse_pdf(): void
{
    harmony_crm_finance_assert_write_ajax();
    if (!isset($_FILES['pdf']) || !is_array($_FILES['pdf'])) {
        wp_send_json_error(['message' => __('Aucun fichier.', 'default')], 400);
    }
    $validated = harmony_crm_finance_validate_uploaded_pdf($_FILES['pdf']);
    if (isset($validated['error'])) {
        wp_send_json_error(['message' => (string) $validated['error']], 400);
    }
    $path = (string) $validated['path'];
    $preferred = sanitize_key((string) ($_POST['doc_type'] ?? 'quote'));
    $text = harmony_crm_finance_pdf_extract_text($path);

    $ai = harmony_crm_finance_openai_extract_from_pdf($path, $preferred);
    if ($ai !== null) {
        wp_send_json_success([
            'suggestions'        => $ai['suggestions'],
            'has_text'           => trim($text) !== '',
            'extraction_method'  => $ai['method'],
        ]);
    }

    if (harmony_crm_openai_api_key() === '') {
        wp_send_json_error([
            'message' => __('Extraction IA indisponible : configurez HARMONY_CRM_OPENAI_API_KEY ou OPENAI_API_KEY.', 'default'),
        ], 503);
    }

    wp_send_json_error([
        'message' => __('L’IA n’a pas pu analyser ce PDF. Renseignez les champs manuellement ou réessayez avec un autre fichier.', 'default'),
    ], 502);
}

add_action('wp_ajax_harmony_finances_parse_pdf', 'harmony_crm_finance_ajax_parse_pdf');