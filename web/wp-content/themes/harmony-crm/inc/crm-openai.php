<?php

declare(strict_types=1);

/**
 * Classement automatique des contacts importés dans une colonne du pipeline via l’API OpenAI.
 *
 * Configurez la clé dans wp-config.php :
 *   define('HARMONY_CRM_OPENAI_API_KEY', 'sk-…');
 * ou via la variable d’environnement OPENAI_API_KEY (Docker).
 */
const HARMONY_CRM_OPENAI_PIPELINE_MODEL_OPTION = 'harmony_crm_openai_pipeline_model';
const HARMONY_CRM_MBOX_AI_CREATE_CONTACTS_PER_BATCH = 4;
const HARMONY_CRM_OPENAI_PIPELINE_CONTEXT_MAX_CHARS = 18000;

function harmony_crm_openai_api_key(): string
{
    if (defined('HARMONY_CRM_OPENAI_API_KEY') && is_string(HARMONY_CRM_OPENAI_API_KEY)) {
        $key = trim(HARMONY_CRM_OPENAI_API_KEY);

        return $key !== '' ? $key : '';
    }

    $env = getenv('OPENAI_API_KEY');
    if (is_string($env) && trim($env) !== '') {
        return trim($env);
    }

    $stored = get_option('harmony_crm_openai_api_key', '');
    if (is_string($stored) && trim($stored) !== '') {
        return trim($stored);
    }

    return '';
}

function harmony_crm_openai_pipeline_model(): string
{
    $model = (string) get_option(HARMONY_CRM_OPENAI_PIPELINE_MODEL_OPTION, 'gpt-4o');
    $model = sanitize_text_field($model);

    return $model !== '' ? $model : 'gpt-4o';
}

function harmony_crm_openai_pipeline_classification_enabled(): bool
{
    return harmony_crm_openai_api_key() !== ''
        && !((bool) get_option('harmony_crm_openai_pipeline_disabled', false));
}

function harmony_crm_mbox_create_contacts_per_batch(array $state): int
{
    if (!empty($state['use_ai_classification'])) {
        return HARMONY_CRM_MBOX_AI_CREATE_CONTACTS_PER_BATCH;
    }

    return HARMONY_CRM_MBOX_CREATE_CONTACTS_PER_BATCH;
}

/**
 * Slugs « en amont » : ne doivent pas primer si les derniers mails sont clairement post-vente.
 *
 * @return list<string>
 */
function harmony_crm_openai_early_pipeline_slugs(): array
{
    return [
        'nouvelle_demande',
        'echange_en_cours',
        'creation_devis',
        'devis_a_relancer',
    ];
}

/**
 * Colonne la plus adaptée pour un projet gagné / post-vente selon les libellés du pipeline.
 */
function harmony_crm_openai_post_sale_stage_slug(array $stages): ?string
{
    $preferred_slugs = [
        'projet_gagne',
        'gagne',
        'gagné',
        'en_production',
        'production',
        'livre',
        'livré',
        'deploiement',
        'facturation',
    ];

    foreach ($preferred_slugs as $candidate) {
        $candidate = sanitize_key(str_replace('-', '_', $candidate));
        if ($candidate !== '' && isset($stages[$candidate])) {
            return $candidate;
        }
    }

    foreach ($stages as $slug => $label) {
        $blob = harmony_crm_openai_normalize_match_text($slug . ' ' . $label);
        if (preg_match('/\b(gagne|gagné|production|livre|livré|post.?vente|deploi|installation|en\s*cours\s*de\s*realisation)\b/u', $blob)) {
            return (string) $slug;
        }
    }

    return isset($stages['facturation']) ? 'facturation' : null;
}

/**
 * Colonne « perdu » selon slugs / libellés du pipeline.
 */
function harmony_crm_openai_lost_stage_slug(array $stages): ?string
{
    $preferred_slugs = [
        'projet_perdu',
        'perdu',
        'lost',
        'refuse',
        'refus',
        'abandon',
        'sans_suite',
    ];

    foreach ($preferred_slugs as $candidate) {
        $candidate = sanitize_key(str_replace('-', '_', $candidate));
        if ($candidate !== '' && isset($stages[$candidate])) {
            return $candidate;
        }
    }

    foreach ($stages as $slug => $label) {
        $blob = harmony_crm_openai_normalize_match_text($slug . ' ' . $label);
        if (preg_match('/\b(perdu|perdus|lost|refus|refusé|abandon|sans\s+suite|no\s+go|decline)\b/u', $blob)) {
            return (string) $slug;
        }
    }

    return null;
}

/**
 * Colonne « à relancer » (intérêt passé, relance à prévoir).
 */
function harmony_crm_openai_relancer_stage_slug(array $stages): ?string
{
    foreach ($stages as $slug => $label) {
        $blob = harmony_crm_openai_fold_accents((string) $label);
        if (preg_match('/\b(a\s+relancer|relancer|relance|follow\s+up|nurture|recontacter)\b/u', $blob)) {
            return (string) $slug;
        }
    }

    $preferred_slugs = [
        'a_relancer',
        'devis_a_relancer',
        'relancer',
    ];

    foreach ($preferred_slugs as $candidate) {
        $candidate = sanitize_key(str_replace('-', '_', $candidate));
        if ($candidate !== '' && isset($stages[$candidate])) {
            return $candidate;
        }
    }

    foreach ($stages as $slug => $label) {
        $blob = harmony_crm_openai_fold_accents((string) $slug . ' ' . (string) $label);
        if (preg_match('/\b(a\s+relancer|relancer|relance)\b/u', $blob)) {
            return (string) $slug;
        }
    }

    return null;
}

/**
 * @return array{
 *     total_messages: int,
 *     contact_messages: int,
 *     our_messages: int,
 *     threads: int,
 *     last_contact_preview: string,
 *     last_message_direction: string,
 *     last_contact_ts: int
 * }
 */
function harmony_crm_openai_collect_mail_exchange_stats(string $email): array
{
    $stats = [
        'total_messages'          => 0,
        'contact_messages'        => 0,
        'our_messages'            => 0,
        'threads'                 => 0,
        'last_contact_preview'    => '',
        'last_message_direction'  => '',
        'last_contact_ts'         => 0,
    ];

    $email = harmony_crm_normalize_import_email($email);
    if ($email === '' || !function_exists('harmony_crm_get_contact_mail_exchanges')) {
        return $stats;
    }

    $threads = harmony_crm_get_contact_mail_exchanges($email);
    $stats['threads'] = count($threads);
    $last_contact_ts = 0;
    $last_any_ts = 0;

    foreach ($threads as $thread) {
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }
            $stats['total_messages']++;
            $dir = (string) ($message['direction'] ?? '');
            $ts = harmony_crm_openai_message_timestamp($message);
            if ($ts >= $last_any_ts) {
                $last_any_ts = $ts;
                $stats['last_message_direction'] = $dir === 'out' ? 'out' : 'in';
            }
            if ($dir === 'out') {
                $stats['our_messages']++;
            } else {
                $stats['contact_messages']++;
                if ($ts >= $last_contact_ts) {
                    $last_contact_ts = $ts;
                    $stats['last_contact_ts'] = $ts;
                    $stats['last_contact_preview'] = trim((string) ($message['preview'] ?? ''));
                }
            }
        }
    }

    return $stats;
}

function harmony_crm_openai_normalize_match_text(string $text): string
{
    $text = wp_strip_all_tags($text);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }

    return strtolower($text);
}

function harmony_crm_openai_fold_accents(string $text): string
{
    $text = harmony_crm_openai_normalize_match_text($text);

    return remove_accents($text);
}

/**
 * Score de signaux « projet gagné / post-vente » dans un extrait (priorité aux derniers messages).
 */
function harmony_crm_openai_score_won_signals(string $text): int
{
    $text = harmony_crm_openai_normalize_match_text($text);
    if ($text === '') {
        return 0;
    }

    $patterns = [
        '/\b(modification|modifications|retouche|retouches|avenant|ajustement|changement\s+de\s+spec)\b/u',
        '/\b(code\s+d.?installation|codes?\s+d.?installation|licence|clé\s+de\s+licence|cle\s+de\s+licence|identifiants?|login|mot\s+de\s+passe|mdp)\b/u',
        '/\b(mise\s+en\s+production|mep|déploiement|deploiement|installation|paramétrage|parametrage|configuration)\b/u',
        '/\b(bon\s+de\s+commande|bc\s+sign|commande\s+valid|devis\s+accept|accord\s+sign|signé|signe|purchase\s+order|\bpo\b)\b/u',
        '/\b(projet\s+gagn|affaire\s+gagn|mission\s+lanc|contrat\s+sign|partenariat\s+confirm)\b/u',
        '/\b(facture|facturation|acompte|reglement|règlement|paiement\s+reçu|virement)\b/u',
        '/\b(merci\s+pour\s+(votre\s+)?commande|commande\s+enregistr)\b/u',
        '/\b(support|sav|ticket|incident|maintenance|formation\s+client|prise\s+en\s+main)\b/u',
        '/\b(accès\s+(ftp|ssh|vpn|admin)|url\s+de\s+connexion|environnement\s+(de\s+)?(prod|preprod))\b/u',
    ];

    $score = 0;
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches) && isset($matches[0])) {
            $score += min(3, count($matches[0]));
        }
    }

    return $score;
}

/**
 * Signaux de refus / opportunité perdue (priorité aux derniers messages).
 */
function harmony_crm_openai_score_lost_signals(string $text): int
{
    $text = harmony_crm_openai_fold_accents($text);
    if ($text === '') {
        return 0;
    }

    $patterns = [
        '/\b(pas\s+interesse|ne\s+suis\s+pas\s+interesse|non\s+merci|merci\s+mais\s+ne\s+suis\s+pas|merci\s+mais\s+non|je\s+ne\s+suis\s+pas\s+interesse)\b/u',
        '/\b(not\s+interested|no\s+thanks|thanks\s+but\s+no|we\s+will\s+pass|we\s+passed)\b/u',
        '/\b(refus|refuse|decline|rejet|rejete|hors\s+budget|trop\s+cher|pas\s+le\s+budget)\b/u',
        '/\b(sans\s+suite|ne\s+donnons?\s+pas\s+suite|pas\s+de\s+suite|on\s+laisse\s+tomber|on\s+renonce)\b/u',
        '/\b(abandon|annule|cancel|no\s+go|projet\s+abandonn)\b/u',
        '/\b(deja\s+un\s+prestataire|autre\s+fournisseur|partenaire\s+actuel|on\s+travaille\s+deja\s+avec)\b/u',
    ];

    $defer_relancer = harmony_crm_openai_contact_invites_later_follow_up($text);

    $score = 0;
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches) && isset($matches[0])) {
            $score += min(3, count($matches[0]));
        }
    }

    if ($defer_relancer) {
        $score = max(0, $score - 2);
    }

    return $score;
}

/**
 * Réponse contact très courte et fermée (ex. « non », « ok merci » sans suite).
 */
function harmony_crm_openai_is_closed_short_reply(string $text): bool
{
    $plain = harmony_crm_openai_normalize_match_text($text);
    if ($plain === '') {
        return false;
    }

    if (preg_match('/\bcontact\s*:\s*(.+)$/u', $plain, $m)) {
        $plain = trim((string) ($m[1] ?? $plain));
    }

    $len = function_exists('mb_strlen') ? mb_strlen($plain) : strlen($plain);
    if ($len > 120) {
        return false;
    }

    $folded = harmony_crm_openai_fold_accents($plain);
    if (preg_match(
        '/\b(rdv|rendez[- ]vous|visio|appel|creneau|vendredi|lundi|mardi|mercredi|jeudi|samedi|\d{1,2}h\d{0,2}|15h|16h|note\s+ce|je\s+note|disponib|echang|projet|refonte)\b/u',
        $folded
    )) {
        return false;
    }

    return (bool) preg_match(
        '/^(non|no|ok\s+merci|merci|bien\s+recu|noted|daccord|ca\s+marche|parfait\s+merci|sans\s+suite)\s*[.!]?$/u',
        $folded
    );
}

/**
 * Échange commercial actif (rdv, visio, projet en discussion) — exclut « perdu ».
 */
function harmony_crm_openai_score_active_exchange_signals(string $text): int
{
    $text = harmony_crm_openai_fold_accents($text);
    if ($text === '') {
        return 0;
    }

    $patterns = [
        '/\b(rdv|rendez[- ]vous|visio|call|appel|telephone|discuter|echange|echanger)\b/u',
        '/\b(creneau|dispo|disponib|vendredi|lundi|mardi|mercredi|jeudi|samedi|demain)\b/u',
        '/\b(\d{1,2}h\d{0,2}|\d{1,2}:\d{2})\b/u',
        '/\b(je\s+note|ok\s+je\s+note|note\s+ce|convient|a\s+15h|a\s+16h)\b/u',
        '/\b(projet|refonte|besoin|activite)\b/u',
        '/\b(devis|proposition|offre|chiffrage)\b/u',
        '/\b(etudier|etudier\s+en\s+interne|examen|retour\s+sur\s+(le\s+)?devis)\b/u',
        '/\b(regarder\s+notre\s+proposition|vos\s+questions|repondre\s+a\s+vos\s+questions)\b/u',
    ];

    $score = 0;
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches) && isset($matches[0])) {
            $score += min(2, count($matches[0]));
        }
    }

    return $score;
}

/**
 * Devis / proposition envoyé, réponse du contact (« nous l’étudions ») — pas un projet gagné.
 *
 * @param array{
 *     total_messages?: int,
 *     contact_messages?: int,
 *     last_message_direction?: string
 * } $stats
 */
function harmony_crm_openai_quote_still_in_discussion(
    string $full_context,
    string $recent_block,
    array $stats
): bool {
    $blob = harmony_crm_openai_fold_accents($recent_block . "\n" . $full_context);
    if ($blob === '') {
        return false;
    }

    if (!preg_match('/\b(devis|proposition\s+commerciale|proposition|offre|chiffrage)\b/u', $blob)) {
        return false;
    }

    if (preg_match(
        '/\b(devis\s+accept|bon\s+de\s+commande|commande\s+valid|signe|signé|codes?\s+d.?installation|mise\s+en\s+production|mep)\b/u',
        $blob
    )) {
        return false;
    }

    $contact_engaged = (bool) preg_match(
        '/\b(contact).{0,120}\b(devis|proposition)\b|\b(etudier|etudier\s+en\s+interne|examen|allons\s+l.?etudier|bien\s+recu\s+le\s+devis|recu\s+le\s+devis)\b/u',
        $blob
    );

    $we_follow_up_quote = (bool) preg_match(
        '/\b(nous).{0,80}\b(devis|proposition)|avez[- ]vous\s+eu\s+(le\s+)?temps|regarder\s+notre\s+proposition|repondre\s+a\s+vos\s+questions)\b/u',
        $blob
    );

    if (!$contact_engaged && !$we_follow_up_quote) {
        return false;
    }

    return (int) ($stats['contact_messages'] ?? 0) >= 1;
}

function harmony_crm_openai_extract_contact_lines_from_mail_context(string $context): string
{
    $lines = preg_split('/\r\n|\r|\n/', $context) ?: [];
    $contact_lines = [];
    foreach ($lines as $line) {
        if (preg_match('/\]\s*Contact\s*:/u', $line)) {
            $contact_lines[] = $line;
        }
    }

    return implode("\n", $contact_lines);
}

/**
 * Le contact invite à revenir plus tard (report, pas refus définitif).
 */
function harmony_crm_openai_contact_invites_later_follow_up(string $text): bool
{
    $text = harmony_crm_openai_fold_accents(trim($text));
    if ($text === '') {
        return false;
    }

    return (bool) preg_match(
        '/\b('
        . 'revenir\s+vers\s+(nous|vous)|'
        . 'n\s*[\x27’]?hesitez\s+pas\s+a\s+revenir|'
        . 'recontact|'
        . 'plus\s+tard|'
        . 'un\s+peu\s+avant|'
        . 'avant\s+cette\s+date|'
        . 'date\s+convenue|'
        . 'a\s+la\s+date\s+convenue|'
        . 'je\s+reviendrai\s+vers\s+vous|'
        . 'reviendrai\s+vers\s+vous|'
        . 'jusqu\s*[\'’]?\s*(en\s+)?(jan|fev|mar|avr|mai|juin|juil|aout|sep|oct|nov|dec|septembre|202[0-9])|'
        . 'engage[s]?\s+avec\s+un\s+autre\s+prestataire.*revenir|'
        . 'autre\s+prestataire.*(revenir|recontact|proposition)'
        . ')\b/us',
        $text
    );
}

/**
 * Refus explicite dans le dernier message du contact (prime sur tout le reste).
 */
function harmony_crm_openai_contact_has_explicit_refusal(string $preview): bool
{
    $preview = harmony_crm_openai_fold_accents(trim($preview));
    if ($preview === '') {
        return false;
    }

    if (harmony_crm_openai_contact_invites_later_follow_up($preview)) {
        return false;
    }

    return (bool) preg_match(
        '/\b(pas\s+interesse|ne\s+suis\s+pas\s+interesse|non\s+merci|merci\s+mais\s+ne\s+suis\s+pas|not\s+interested|sans\s+suite|refus|decline|hors\s+budget|trop\s+cher)\b/u',
        $preview
    );
}

/**
 * Report commercial → colonne « à relancer », pas « perdu ».
 */
function harmony_crm_openai_should_classify_deferred_relancer(
    string $contact_lines,
    string $last_contact_preview,
    string $full_context
): bool {
    $blob = harmony_crm_openai_fold_accents($contact_lines . "\n" . $last_contact_preview . "\n" . $full_context);

    if (harmony_crm_openai_contact_invites_later_follow_up($blob)) {
        if (harmony_crm_openai_contact_has_explicit_refusal($last_contact_preview)) {
            return false;
        }

        return true;
    }

    return false;
}

function harmony_crm_openai_active_exchange_stage_slug(array $stages): ?string
{
    $preferred = ['echange_en_cours', 'nouvelle_demande', 'creation_devis'];

    foreach ($preferred as $candidate) {
        if (isset($stages[$candidate])) {
            return $candidate;
        }
    }

    foreach ($stages as $slug => $label) {
        $blob = harmony_crm_openai_fold_accents((string) $label);
        if (preg_match('/\b(echange|echanger|en\s+cours|discussion|negociation)\b/u', $blob)) {
            return (string) $slug;
        }
    }

    return array_key_first($stages) !== null ? (string) array_key_first($stages) : null;
}

/**
 * @param array{
 *     total_messages: int,
 *     contact_messages: int,
 *     our_messages: int,
 *     threads: int,
 *     last_contact_preview: string
 * } $stats
 */
function harmony_crm_openai_should_force_lost_classification(
    string $recent_block,
    array $stats,
    int $lost_score_recent,
    int $won_score_recent,
    int $interest_score = 0
): bool {
    if ($won_score_recent >= 2) {
        return false;
    }

    $has_explicit_refusal = (bool) preg_match(
        '/\b(pas\s+interesse|pas\s+int[ée]ress[ée]|non\s+merci|sans\s+suite|refus|not\s+interested|no\s+thanks|hors\s+budget|trop\s+cher)\b/u',
        harmony_crm_openai_fold_accents($recent_block)
    );

    if ($lost_score_recent >= 2 && $has_explicit_refusal) {
        return true;
    }

    if ($lost_score_recent >= 3) {
        return true;
    }

    $active_exchange = harmony_crm_openai_score_active_exchange_signals($recent_block);

    if ($active_exchange >= 2) {
        return false;
    }

    if (($interest_score >= 1 || $active_exchange >= 1) && !$has_explicit_refusal) {
        return false;
    }

    $minimal_exchange = (int) $stats['total_messages'] <= 5
        && (int) $stats['contact_messages'] <= 2
        && (int) $stats['our_messages'] <= 3;

    if ($lost_score_recent >= 2 && $minimal_exchange && $has_explicit_refusal) {
        return true;
    }

    $last_preview = trim((string) ($stats['last_contact_preview'] ?? ''));
    if (
        $last_preview !== ''
        && harmony_crm_openai_is_closed_short_reply($last_preview)
        && $has_explicit_refusal
        && $interest_score === 0
    ) {
        return true;
    }

    if (
        (int) $stats['contact_messages'] === 1
        && (int) $stats['total_messages'] <= 3
        && $interest_score === 0
        && ($has_explicit_refusal || $lost_score_recent >= 2)
    ) {
        return true;
    }

    return false;
}

/**
 * Intérêt commercial passé (devis, rdv, « on étudie », etc.).
 */
function harmony_crm_openai_score_interest_signals(string $text): int
{
    $text = harmony_crm_openai_normalize_match_text($text);
    if ($text === '') {
        return 0;
    }

    $text = harmony_crm_openai_fold_accents($text);

    $patterns = [
        '/\b(interesse|interessement|curieux|motive|chaud|pourrait\s+nous\s+convenir|ca\s+m|ca\s+m\'interesse)\b/u',
        '/\b(devis|proposition|offre|tarif|prix|budget|chiffrage|estimation|quote|cotation)\b/u',
        '/\b(rdv|rendez[- ]vous|visio|call|appel|echanger|en\s+savoir\s+plus|discuter|echange)\b/u',
        '/\b(etudier|reflechir|on\s+regarde|on\s+se\s+pench|bientot|prochainement|dans\s+quelques)\b/u',
        '/\b(revenir\s+vers|vous\s+recontact|faire\s+un\s+point|suite\s+a\s+votre|votre\s+email|votre\s+message)\b/u',
        '/\b(maquette|presentation|demo|demonstration|besoin|projet|mission|refonte|site\s+web|prestation)\b/u',
        '/\b(merci\s+pour|questions?|precisions?|disponibilite|creneau|calendrier|planning)\b/u',
        '/\b(possible\s+de|seriez[- ]vous|pourriez[- ]vous|souhaite|souhaiterait|envoyer|transmettre)\b/u',
    ];

    $score = 0;
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $text, $matches) && isset($matches[0])) {
            $score += min(3, count($matches[0]));
        }
    }

    return $score;
}

/**
 * Relance / attente de réponse (souvent dernier message côté « nous »).
 */
function harmony_crm_openai_score_follow_up_stall_signals(string $text): int
{
    $text = harmony_crm_openai_normalize_match_text($text);
    if ($text === '') {
        return 0;
    }

    $patterns = [
        '/\b(relance|relancer|toujours\s+d.?actualit|avez[- ]vous\s+eu\s+(le\s+)?temps|sans\s+retour|pas\s+de\s+retour)\b/u',
        '/\b(en\s+attente|waiting|follow\s+up|je\s+me\s+permets\s+de\s+relancer)\b/u',
        '/\b(nous|envoy[ée])\s*:\s.*(devis|proposition|offre)/u',
    ];

    $score = 0;
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $text)) {
            $score += 2;
        }
    }

    return $score;
}

/**
 * @param array{
 *     total_messages: int,
 *     contact_messages: int,
 *     our_messages: int,
 *     threads: int,
 *     last_contact_preview: string,
 *     last_message_direction: string,
 *     last_contact_ts: int
 * } $stats
 */
function harmony_crm_openai_should_force_relancer_classification(
    string $full_context,
    string $recent_block,
    array $stats,
    int $interest_score,
    int $lost_score_recent,
    int $won_score_recent,
    int $active_exchange_score = 0
): bool {
    if ($won_score_recent >= 2 || $active_exchange_score >= 2) {
        return false;
    }

    if ($lost_score_recent >= 2 && (bool) preg_match(
        '/\b(pas\s+interesse|non\s+merci|sans\s+suite|refus|not\s+interested)\b/u',
        harmony_crm_openai_fold_accents($recent_block)
    )) {
        return false;
    }

    if ((int) $stats['contact_messages'] < 1 || (int) $stats['total_messages'] < 2) {
        return false;
    }

    $stall_score = harmony_crm_openai_score_follow_up_stall_signals($recent_block);
    $last_from_us = (string) ($stats['last_message_direction'] ?? '') === 'out';
    $we_sent_more = (int) $stats['our_messages'] >= (int) $stats['contact_messages'];
    $folded_full = harmony_crm_openai_fold_accents($full_context);

    if ($stall_score >= 1) {
        return true;
    }

    if ($interest_score >= 1 && $last_from_us) {
        return true;
    }

    if ($interest_score >= 1 && (int) $stats['total_messages'] >= 3) {
        return true;
    }

    if (
        $interest_score >= 1
        && preg_match('/\b(on\s+etudie|reflech|revenir\s+vers|prochainement|dans\s+quelques|merci\s+pour)\b/u', $folded_full)
    ) {
        return true;
    }

    if (
        (int) $stats['total_messages'] >= 4
        && (int) $stats['contact_messages'] >= 2
        && $lost_score_recent <= 1
        && $won_score_recent === 0
        && ($last_from_us || $we_sent_more)
    ) {
        return true;
    }

    return false;
}

/**
 * L’IA a classé trop tôt (nouvelle demande / échange) alors que le fil mérite une relance.
 */
function harmony_crm_openai_should_nudge_ai_slug_to_relancer(
    string $ai_slug,
    int $interest_score,
    array $stats,
    int $lost_score_recent,
    int $won_score_recent,
    int $active_exchange_score = 0
): bool {
    if ($won_score_recent >= 2 || $lost_score_recent >= 2 || $active_exchange_score >= 2) {
        return false;
    }

    if (!in_array($ai_slug, harmony_crm_openai_early_pipeline_slugs(), true) && $ai_slug !== 'negociation') {
        return false;
    }

    if ($interest_score >= 1) {
        return true;
    }

    return (int) $stats['total_messages'] >= 3
        && (int) $stats['contact_messages'] >= 1
        && (string) ($stats['last_message_direction'] ?? '') === 'out';
}

/**
 * @return array{
 *     stage: string,
 *     via_ai: bool,
 *     reason: string,
 *     tasks: list<array{title: string, due_date: string, comment: string}>
 * }
 */
function harmony_crm_openai_resolve_pipeline_stage_for_import(
    string $email,
    string $contact_name,
    string $fallback_stage
): array {
    $fallback_stage = harmony_crm_normalize_import_pipeline_stage($fallback_stage);
    $result = [
        'stage'   => $fallback_stage,
        'via_ai'  => false,
        'reason'  => '',
        'tasks'   => [],
    ];

    if (!harmony_crm_openai_pipeline_classification_enabled()) {
        return $result;
    }

    $context = harmony_crm_openai_build_pipeline_mail_context($email);
    if ($context === '') {
        return $result;
    }

    $stages = harmony_crm_get_contact_pipeline_stages();
    $ai = harmony_crm_openai_request_pipeline_stage([
        'email'          => $email,
        'contact_name'   => $contact_name,
        'mail_context'   => $context,
        'stages'         => $stages,
        'fallback_stage' => $fallback_stage,
    ]);

    $result['tasks'] = harmony_crm_openai_build_import_tasks($context, $contact_name, $ai);

    if ($ai === null) {
        return $result;
    }

    $slug = harmony_crm_normalize_import_pipeline_stage((string) ($ai['stage_slug'] ?? ''));
    if (!isset($stages[$slug])) {
        return $result;
    }

    $confidence = (float) ($ai['confidence'] ?? 0);
    $reason = sanitize_text_field((string) ($ai['reason'] ?? ''));
    $commercial_status = sanitize_key((string) ($ai['commercial_status'] ?? ''));

    $recent_block = harmony_crm_openai_extract_recent_block_from_context($context);
    $exchange_stats = harmony_crm_openai_collect_mail_exchange_stats($email);
    $interest_score = harmony_crm_openai_score_interest_signals($context);
    $contact_lines_context = harmony_crm_openai_extract_contact_lines_from_mail_context($recent_block);
    if ($contact_lines_context === '') {
        $contact_lines_context = harmony_crm_openai_extract_contact_lines_from_mail_context($context);
    }
    $active_exchange_score = harmony_crm_openai_score_active_exchange_signals($contact_lines_context);
    $last_contact_refusal = harmony_crm_openai_contact_has_explicit_refusal(
        (string) ($exchange_stats['last_contact_preview'] ?? '')
    );
    $lost_score_recent = harmony_crm_openai_score_lost_signals($recent_block);
    if ($last_contact_refusal) {
        $lost_score_recent = max($lost_score_recent, 3);
    }
    $won_score_recent = harmony_crm_openai_score_won_signals($recent_block);
    $won_score_all = harmony_crm_openai_score_won_signals($context);
    $lost_slug = harmony_crm_openai_lost_stage_slug($stages);
    $won_slug = harmony_crm_openai_post_sale_stage_slug($stages);
    $exchange_slug = harmony_crm_openai_active_exchange_stage_slug($stages);
    $relancer_slug = harmony_crm_openai_relancer_stage_slug($stages);
    $deferred_relancer = harmony_crm_openai_should_classify_deferred_relancer(
        $contact_lines_context,
        (string) ($exchange_stats['last_contact_preview'] ?? ''),
        $context
    );

    if ($deferred_relancer && $relancer_slug !== null && $won_score_recent < 2) {
        $result['stage'] = $relancer_slug;
        $result['via_ai'] = true;
        $result['reason'] = __('À relancer : le contact propose un report ou demande d’être recontacté plus tard.', 'default');

        return $result;
    }

    $ai_says_lost = in_array($commercial_status, ['lost', 'declined', 'not_interested', 'closed', 'rejected'], true);
    $ai_picked_lost_slug = $lost_slug !== null && $slug === $lost_slug;

    if ($last_contact_refusal && $lost_slug !== null && $won_score_recent < 2) {
        $result['stage'] = $lost_slug;
        $result['via_ai'] = true;
        $result['reason'] = __('Refus explicite du contact dans le dernier message.', 'default');

        return $result;
    }

    $should_mark_lost = $lost_slug !== null && !$deferred_relancer && (
        ($ai_says_lost && !$deferred_relancer)
        || harmony_crm_openai_should_force_lost_classification(
            $recent_block,
            $exchange_stats,
            $lost_score_recent,
            $won_score_recent,
            $interest_score
        )
    );

    if (
        $should_mark_lost
        && !$last_contact_refusal
        && $active_exchange_score >= 2
        && $exchange_slug !== null
        && $won_score_recent < 2
        && $lost_score_recent < 2
    ) {
        $slug = $exchange_slug;
        $should_mark_lost = false;
        $reason = __('Échange en cours : discussion active ou rendez-vous prévu.', 'default')
            . ($reason !== '' ? ' ' . $reason : '');
    }

    if ($should_mark_lost) {
        $result['stage'] = $lost_slug;
        $result['via_ai'] = true;
        if ($reason !== '') {
            $result['reason'] = __('Opportunité perdue (refus ou échange clos).', 'default') . ' ' . $reason;
        } else {
            $result['reason'] = __('Opportunité perdue : refus, pas intéressé ou échange unique sans suite.', 'default');
        }

        return $result;
    }

    $ai_says_relancer = in_array($commercial_status, ['follow_up', 'to_relaunch', 'nurture', 'stale', 'quoting_stale', 'quoting', 'deferred'], true);

    $should_relancer = $relancer_slug !== null && (
        $ai_says_relancer
        || harmony_crm_openai_should_force_relancer_classification(
            $context,
            $recent_block,
            $exchange_stats,
            $interest_score,
            $lost_score_recent,
            $won_score_recent,
            $active_exchange_score
        )
        || harmony_crm_openai_should_nudge_ai_slug_to_relancer(
            $slug,
            $interest_score,
            $exchange_stats,
            $lost_score_recent,
            $won_score_recent,
            $active_exchange_score
        )
    );

    if (
        $should_relancer
        && $active_exchange_score >= 2
        && $exchange_slug !== null
        && $relancer_slug !== null
        && $slug !== $exchange_slug
    ) {
        $slug = $exchange_slug;
        $reason = __('Échange en cours : discussion ou rendez-vous actif.', 'default');
        $should_relancer = false;
    }

    if ($should_relancer) {
        $slug = $relancer_slug;
        if ($reason !== '') {
            $reason = __('À relancer : intérêt passé sans suite récente.', 'default') . ' ' . $reason;
        } else {
            $reason = __('À relancer : intérêt manifesté mais relance nécessaire.', 'default');
        }
    }

    if (
        !$last_contact_refusal
        && $active_exchange_score >= 2
        && $exchange_slug !== null
        && $won_score_recent < 2
        && $lost_score_recent < 2
        && $slug !== $exchange_slug
        && ($slug === $lost_slug || in_array($slug, harmony_crm_openai_early_pipeline_slugs(), true))
    ) {
        $slug = $exchange_slug;
        $reason = __('Échange en cours : projet discuté ou rendez-vous convenu.', 'default');
    }

    $quote_in_discussion = harmony_crm_openai_quote_still_in_discussion($context, $recent_block, $exchange_stats);

    $ai_says_won = in_array($commercial_status, ['won', 'post_sale', 'billing'], true);
    $should_boost_won = !$quote_in_discussion && $won_slug !== null && (
        $ai_says_won
        || $won_score_recent >= 2
        || ($won_score_all >= 4 && $won_score_recent >= 1)
    );

    if (
        $should_boost_won
        && (
            in_array($slug, harmony_crm_openai_early_pipeline_slugs(), true)
            || ($slug === 'negociation' && $won_score_recent >= 2)
            || $confidence < 0.82
        )
    ) {
        $slug = $won_slug;
        if ($reason !== '') {
            $reason = __('Projet considéré comme gagné / post-vente (derniers échanges).', 'default') . ' ' . $reason;
        } else {
            $reason = __('Projet considéré comme gagné / post-vente selon les derniers échanges.', 'default');
        }
    }

    if (
        $quote_in_discussion
        && $exchange_slug !== null
        && $won_slug !== null
        && ($slug === $won_slug || $ai_says_won)
    ) {
        $slug = $exchange_slug;
        $reason = __('Échange en cours : devis ou proposition en cours d’étude chez le client.', 'default');
    }

    $result['stage'] = $slug;
    $result['via_ai'] = true;
    $result['reason'] = $reason;

    return $result;
}

function harmony_crm_openai_extract_recent_block_from_context(string $context): string
{
    $marker = '=== DERNIERS ÉCHANGES';
    $pos = strpos($context, $marker);
    if ($pos === false) {
        return $context;
    }

    return substr($context, $pos);
}

function harmony_crm_normalize_import_pipeline_stage(string $stage): string
{
    $stages = array_keys(harmony_crm_get_contact_pipeline_stages());
    $stage = sanitize_key($stage);
    if (in_array($stage, $stages, true)) {
        return $stage;
    }

    return harmony_crm_get_first_pipeline_stage_slug();
}

/**
 * @return list<array{slug: string, label: string, guidance: string}>
 */
function harmony_crm_openai_pipeline_stage_definitions(array $stages): array
{
    $builtin = [
        'nouvelle_demande' => 'Premier contact, demande d’information, brief initial, pas encore de devis ni d’engagement clair.',
        'echange_en_cours' => 'Discussion active pour comprendre le besoin, échanges exploratoires, rendez-vous, questions/réponses, avant devis formel.',
        'creation_devis'   => 'Préparation ou envoi d’un devis / proposition commerciale en cours, attente de retour sur l’offre.',
        'devis_a_relancer' => 'À relancer : le contact a montré de l’intérêt (demande, devis, rdv, « on étudie », budget…) mais n’a pas donné suite ; silence après ta proposition ; tu dois le relancer. Ni refus net (→ perdu) ni projet acté (→ gagné).',
        'a_relancer'       => 'Même logique que « à relancer » : intérêt passé, relance commerciale à planifier.',
        'negociation'      => 'Négociation sur prix, scope, délais ou conditions AVANT accord ferme (pas encore livraison / prod).',
        'projet_gagne'     => 'Affaire gagnée ou en réalisation : commande validée, production, modifications sur projet en cours, codes d’installation, accès, paramétrage, MEP, SAV — même si le mot « devis » apparaît encore.',
        'facturation'      => 'Facturation, paiement, acompte, clôture administrative ; à utiliser si aucune colonne « projet gagné » n’existe mais que la relation est clairement post-commande.',
        'projet_perdu'     => 'Opportunité abandonnée : refus explicite, pas intéressé, hors budget, autre prestataire retenu, échange unique très court qui se conclut par un non ou une politesse de clôture sans projet.',
    ];

    $out = [];
    foreach ($stages as $slug => $label) {
        $guidance = (string) ($builtin[$slug] ?? '');
        if ($guidance === '') {
            $guidance = sprintf(
                'Colonne personnalisée « %s » : interprète le libellé dans le contexte commercial global et les derniers e-mails.',
                $label
            );
        }
        $out[] = [
            'slug'     => (string) $slug,
            'label'    => (string) $label,
            'guidance' => $guidance,
        ];
    }

    return $out;
}

/**
 * @param array<string, mixed> $message
 */
function harmony_crm_openai_message_timestamp(array $message): int
{
    $raw = (string) ($message['date'] ?? '');
    if ($raw !== '') {
        $ts = strtotime($raw);
        if ($ts !== false) {
            return $ts;
        }
    }

    return 0;
}

function harmony_crm_openai_format_message_line(array $message): string
{
    $dir = (string) ($message['direction'] ?? '') === 'out' ? 'Nous' : 'Contact';
    $date = (string) ($message['date_display'] ?? '');
    $subject = trim((string) ($message['subject'] ?? ''));
    $preview = trim((string) ($message['preview'] ?? ''));
    if ($preview === '') {
        return '';
    }
    $preview = preg_replace('/\s+/', ' ', $preview) ?? $preview;
    if (function_exists('mb_strlen') && mb_strlen($preview) > 900) {
        $preview = mb_substr($preview, 0, 900) . '…';
    } elseif (strlen($preview) > 900) {
        $preview = substr($preview, 0, 900) . '…';
    }
    $subject_bit = $subject !== '' ? ' | objet: ' . $subject : '';

    return sprintf('[%s] %s%s : %s', $date, $dir, $subject_bit, $preview);
}

function harmony_crm_openai_build_pipeline_mail_context(string $email): string
{
    $email = harmony_crm_normalize_import_email($email);
    if ($email === '' || !function_exists('harmony_crm_get_contact_mail_exchanges')) {
        return '';
    }

    $threads = harmony_crm_get_contact_mail_exchanges($email);
    if ($threads === []) {
        return '';
    }

    $flat = [];
    foreach (array_slice($threads, 0, 6) as $thread) {
        $thread_subject = trim((string) ($thread['subject'] ?? ''));
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        if ($messages === []) {
            continue;
        }
        $tail = array_slice($messages, -12);
        foreach ($tail as $message) {
            if (!is_array($message)) {
                continue;
            }
            $ts = harmony_crm_openai_message_timestamp($message);
            if ($thread_subject !== '' && !isset($message['subject'])) {
                $message['subject'] = $thread_subject;
            }
            $line = harmony_crm_openai_format_message_line($message);
            if ($line === '') {
                continue;
            }
            $flat[] = [
                'ts'   => $ts,
                'line' => $line,
            ];
        }
    }

    usort($flat, static function (array $a, array $b): int {
        return ($b['ts'] ?? 0) <=> ($a['ts'] ?? 0);
    });

    $stats = harmony_crm_openai_collect_mail_exchange_stats($email);

    $lines = [];
    $lines[] = '=== SYNTHÈSE VOLUMÉTRIE ===';
    $lines[] = sprintf(
        'Fils : %d | Messages total : %d (nous : %d, contact : %d)',
        (int) $stats['threads'],
        (int) $stats['total_messages'],
        (int) $stats['our_messages'],
        (int) $stats['contact_messages']
    );
    if ((string) $stats['last_contact_preview'] !== '') {
        $lines[] = 'Dernier extrait côté contact : ' . preg_replace('/\s+/', ' ', (string) $stats['last_contact_preview']);
    }
    $last_dir = (string) ($stats['last_message_direction'] ?? '');
    if ($last_dir !== '') {
        $lines[] = 'Dernier message du fil : ' . ($last_dir === 'out' ? 'nous (relance souvent nécessaire)' : 'contact');
    }
    $lines[] = '';
    $lines[] = '=== DERNIERS ÉCHANGES (ordre anti-chronologique — c’est la section la plus importante pour la décision) ===';
    foreach (array_slice($flat, 0, 18) as $row) {
        $lines[] = (string) $row['line'];
    }

    $lines[] = '';
    $lines[] = '=== Fils complets (messages récents de chaque conversation) ===';

    foreach (array_slice($threads, 0, 5) as $thread) {
        $subject = trim((string) ($thread['subject'] ?? ''));
        if ($subject === '') {
            $subject = '(sans objet)';
        }
        $lines[] = '--- Fil : ' . $subject . ' (dernier contact : ' . (string) ($thread['last_date_display'] ?? '') . ')';
        $messages = is_array($thread['messages'] ?? null) ? $thread['messages'] : [];
        foreach (array_slice($messages, -10) as $message) {
            if (!is_array($message)) {
                continue;
            }
            $message['subject'] = $subject;
            $line = harmony_crm_openai_format_message_line($message);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
    }

    $text = implode("\n", $lines);
    $max = HARMONY_CRM_OPENAI_PIPELINE_CONTEXT_MAX_CHARS;
    if (function_exists('mb_strlen') && mb_strlen($text) > $max) {
        return mb_substr($text, 0, $max) . "\n…";
    }
    if (strlen($text) > $max) {
        return substr($text, 0, $max) . "\n…";
    }

    return $text;
}

/**
 * @param array<string, mixed> $payload
 * @return array{stage_slug: string, reason: string, confidence: float, commercial_status: string}|null
 */
function harmony_crm_openai_request_pipeline_stage(array $payload): ?array
{
    $api_key = harmony_crm_openai_api_key();
    if ($api_key === '') {
        return null;
    }

    /** @var array<string, string> $stages */
    $stages = is_array($payload['stages'] ?? null) ? $payload['stages'] : [];
    $columns = harmony_crm_openai_pipeline_stage_definitions($stages);

    $system = <<<'PROMPT'
Tu es un expert CRM B2B francophone. Tu dois classer un contact dans UNE colonne du pipeline en t’appuyant surtout sur les DERNIERS échanges e-mail (section « DERNIERS ÉCHANGES »).

Méthode :
1. Lis d’abord les messages les plus récents : l’état ACTUEL de la relation prime sur l’historique ancien.
2. Distingue clairement :
   - AVANT-VENTE : découverte, devis, relance, négociation du prix/scope sans engagement ferme.
   - PROJET GAGNÉ / POST-VENTE : commande ou mission validée, réalisation en cours, livraison, installation, codes d’accès ou d’installation, identifiants, paramétrage, modifications sur un projet déjà vendu, MEP, support, SAV, facturation d’un travail accepté.
3. Indices forts de projet GAGNÉ (même sans le mot « gagné ») :
   - demandes de modifications / retouches / avenants sur une prestation déjà lancée ;
   - envoi ou demande de codes d’installation, licences, logins, accès techniques ;
   - mise en production, déploiement, configuration, recette, formation utilisateur ;
   - bon de commande signé, devis accepté, « merci pour votre commande », planning de livraison ;
   - facturation ou paiement pour une mission déjà actée.
   « Nous avons bien reçu le devis et allons l’étudier » n’est PAS un projet gagné → plutôt échange en cours (ou à relancer si silence prolongé).
4. Ne classe PAS en « nouvelle demande » ou « échange en cours » si les derniers mails montrent déjà une relation client active (codes, modifs, prod).
5. Utilise « projet_gagne » (ou colonne équivalente « gagné / production ») plutôt que « négociation » quand la relation est clairement post-accord.
6. Réserve « facturation » aux échanges centrés sur facture/paiement si une colonne « projet gagné » existe déjà pour la phase de réalisation.
7. PROJET PERDU — classe en « projet_perdu » (ou colonne équivalente) si :
   - refus clair : pas intéressé, non merci, trop cher, autre prestataire, sans suite ;
   - très peu d’échanges (souvent 1 aller-retour ou presque) et dernière réponse du contact fermée (« non », « ok merci », politesse sans projet) ;
   - le fil se termine sans engagement ni suite concrète malgré ta proposition.
   En cas de doute entre « à relancer » et « perdu » :
   - « perdu » si refus définitif (pas intéressé, non merci, sans suite).
   - « à relancer » si le contact reporte : autre prestataire jusqu’à une date, « revenez vers nous », « n’hésitez pas à revenir », proposition à refaire plus tard — ce n’est PAS un perdu.
   Si le DERNIER message du contact contient « pas intéressé » sans invitation à revenir → « perdu ».
   Ne classe pas en « échange en cours » après un refus définitif ; réserve « échange en cours » aux fils où le contact engage encore la discussion (questions, rdv, suite).
8. À RELANCER — classe en « devis_a_relancer » / « a_relancer » (colonne « À relancer ») si :
   - intérêt visible à un moment (devis, tarifs, rdv, questions sérieuses, « on étudie ») ;
   - plus de nouvelles ou dernier message envoyé par nous sans réponse ;
   - ce n’est PAS un refus explicite et PAS un projet gagné en cours.

9. TÂCHES DE SUIVI — si les mails mentionnent une action à planifier, une date future de recontact, un délai (« jusqu’en septembre 2026 », « revenez en janvier »), un rendez-vous à caler, ou un engagement explicite (« je reviendrai vers vous à la date convenue »), renseigne follow_up_tasks (sinon liste vide).
   - Ne propose pas de tâche pour un projet déjà perdu sans date de reprise.
   - due_date OBLIGATOIRE au format YYYY-MM-DD dès qu’une tâche est proposée (jamais de chaîne vide). Interprète la demande du mail (report, RDV, « avant le 28/02 », « en janvier », « mi-juillet », « semaine prochaine »).
   - title : intitulé CONCRET (max ~100 car.), verbe + objet métier tiré des mails. INTERDIT : « Recontacter », « Relancer le client », « Suivi » sans précision. Exemples valides :
     « Relancer après étude du devis refonte vitrine » · « Renvoyer proposition avant sept. 2026 (fin contrat prestataire) » · « Tenir RDV visio cadrage T2 » · « Envoyer avenant devis SEO 3 750 € HT » · « Relance proposition — budget Q4 en pause ».
   - comment : contexte tiré du mail (max 400 caractères).

Réponds UNIQUEMENT en JSON valide avec :
- stage_slug (string, slug exact parmi ceux fournis)
- commercial_status (string : prospect | quoting | negotiation | follow_up | to_relaunch | nurture | stale | won | post_sale | billing | lost | not_interested | declined | unknown)
- confidence (nombre 0 à 1)
- reason (phrase courte en français, max 220 caractères, cite le signal décisif des derniers mails)
- follow_up_tasks (array, 0 à 3 éléments) : chaque élément { "title": string, "due_date": "YYYY-MM-DD" ou "", "comment": string }
PROMPT;

    $user_parts = [
        'Colonnes du pipeline (slug, libellé, quand les utiliser) :',
        wp_json_encode($columns, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        '',
        'Contact : ' . sanitize_text_field((string) ($payload['contact_name'] ?? ''))
            . ' <' . harmony_crm_normalize_import_email((string) ($payload['email'] ?? '')) . '>',
        '',
        (string) ($payload['mail_context'] ?? ''),
        '',
        'Slug de repli si vraiment indécidable : '
        . sanitize_key((string) ($payload['fallback_stage'] ?? '')),
    ];

    $user = implode("\n", $user_parts);
    $user = apply_filters('harmony_crm_openai_pipeline_user_prompt', $user, $payload);

    $body = [
        'model'           => harmony_crm_openai_pipeline_model(),
        'temperature'     => 0.25,
        'response_format' => ['type' => 'json_object'],
        'messages'        => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
    ];

    $response = wp_remote_post(
        'https://api.openai.com/v1/chat/completions',
        [
            'timeout' => 55,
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

    $content = (string) ($raw['choices'][0]['message']['content'] ?? '');
    $parsed = json_decode($content, true);
    if (!is_array($parsed)) {
        return null;
    }

    $follow_up_tasks = [];
    if (isset($parsed['follow_up_tasks']) && is_array($parsed['follow_up_tasks'])) {
        foreach ($parsed['follow_up_tasks'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $follow_up_tasks[] = [
                'title'     => (string) ($row['title'] ?? ''),
                'due_date'  => (string) ($row['due_date'] ?? ''),
                'comment'   => (string) ($row['comment'] ?? ''),
            ];
        }
    }

    return [
        'stage_slug'         => (string) ($parsed['stage_slug'] ?? ''),
        'reason'             => (string) ($parsed['reason'] ?? ''),
        'confidence'         => (float) ($parsed['confidence'] ?? 0),
        'commercial_status'  => (string) ($parsed['commercial_status'] ?? 'unknown'),
        'follow_up_tasks'    => $follow_up_tasks,
    ];
}

/**
 * @param array<string, mixed>|null $ai
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_today_ymd(): string
{
    if (function_exists('wp_date')) {
        return wp_date('Y-m-d');
    }

    return gmdate('Y-m-d');
}

function harmony_crm_openai_parse_due_date_string(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
        $dt = date_create_from_format('Y-m-d', $raw);

        return $dt instanceof DateTimeInterface ? $dt->format('Y-m-d') : '';
    }

    foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'j/n/Y'] as $format) {
        $dt = date_create_from_format($format, $raw);
        if ($dt instanceof DateTimeInterface) {
            return $dt->format('Y-m-d');
        }
    }

    return harmony_crm_openai_guess_follow_up_due_date_from_text($raw);
}

function harmony_crm_openai_build_import_tasks(string $context, string $contact_name, ?array $ai): array
{
    $raw_tasks = is_array($ai) && is_array($ai['follow_up_tasks'] ?? null) ? $ai['follow_up_tasks'] : [];
    $from_ai = harmony_crm_openai_normalize_import_task_suggestions($raw_tasks);
    $from_heuristic = harmony_crm_openai_heuristic_import_tasks($context, $contact_name);

    $tasks = harmony_crm_openai_merge_import_task_suggestions($from_ai, $from_heuristic);
    $tasks = harmony_crm_openai_enrich_import_task_titles($tasks, $context, $contact_name);

    return harmony_crm_openai_enrich_import_tasks_due_dates($tasks, $context);
}

function harmony_crm_openai_sanitize_readable_task_text(string $text): string
{
    if (function_exists('harmony_crm_sanitize_mail_derived_label')) {
        return harmony_crm_sanitize_mail_derived_label($text);
    }

    return trim($text);
}

function harmony_crm_openai_clip_import_task_title(string $title): string
{
    $title = harmony_crm_openai_sanitize_readable_task_text($title);
    if ($title === '') {
        return '';
    }
    if (function_exists('mb_strlen') && mb_strlen($title) > 110) {
        return mb_substr($title, 0, 107) . '…';
    }
    if (strlen($title) > 110) {
        return substr($title, 0, 107) . '…';
    }

    return $title;
}

function harmony_crm_openai_is_generic_import_task_title(string $title): bool
{
    $fold = harmony_crm_openai_fold_accents(strtolower(trim($title)));
    if ($fold === '') {
        return true;
    }

    if (preg_match(
        '/^(recontacter|relancer(\s+le\s+client)?|suivi(\s+client)?|rappeler|follow[- ]?up|faire\s+un\s+suivi)\b/u',
        $fold
    )) {
        return true;
    }

    if (preg_match('/^recontacter\s+\p{L}[\p{L}\s\-]{0,40}$/u', $fold)) {
        return true;
    }

    $len = function_exists('mb_strlen') ? mb_strlen($fold) : strlen($fold);

    return $len < 18;
}

function harmony_crm_openai_extract_mail_subject_hint(string $context): string
{
    $subject = '';
    if (preg_match_all('/\|\s*objet:\s*(.+?)\s*:\s/u', $context, $matches)) {
        $subject = trim((string) ($matches[1][0] ?? ''));
    }

    if ($subject === '' || $subject === '(sans objet)') {
        return '';
    }

    if (function_exists('harmony_crm_decode_mime_header_value')) {
        $subject = harmony_crm_decode_mime_header_value($subject);
    }
    $subject = harmony_crm_openai_sanitize_readable_task_text($subject);
    $subject = preg_replace('/\s+[\x{2013}\x{2014}\-]\s+[\p{L}][\p{L}\s\'-.]{1,35}$/u', '', $subject) ?? $subject;
    $subject = harmony_crm_openai_sanitize_readable_task_text($subject);

    if ($subject === '' || str_contains($subject, '=?')) {
        return '';
    }

    return harmony_crm_openai_clip_import_task_title($subject);
}

function harmony_crm_openai_format_month_year_label(string $blob): string
{
    $months = [
        'janvier' => 'janv.', 'fevrier' => 'févr.', 'mars' => 'mars', 'avril' => 'avr.', 'mai' => 'mai',
        'juin' => 'juin', 'juillet' => 'juil.', 'aout' => 'août', 'septembre' => 'sept.', 'octobre' => 'oct.',
        'novembre' => 'nov.', 'decembre' => 'déc.',
    ];
    if (preg_match(
        '/\b(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre)\s*[\s\/.-]*(\d{4})\b/u',
        $blob,
        $m
    )) {
        $key = strtolower((string) $m[1]);
        $label = $months[$key] ?? (string) $m[1];

        return $label . ' ' . (string) $m[2];
    }

    return '';
}

function harmony_crm_openai_append_subject_to_task_title(string $base, string $subject): string
{
    $base = trim($base);
    $subject = trim($subject);
    if ($base === '') {
        return harmony_crm_openai_clip_import_task_title($subject);
    }
    if ($subject === '') {
        return harmony_crm_openai_clip_import_task_title($base);
    }

    $fold_base = harmony_crm_openai_fold_accents(strtolower($base));
    $fold_subject = harmony_crm_openai_fold_accents(strtolower($subject));
    if (str_contains($fold_base, $fold_subject)) {
        return harmony_crm_openai_clip_import_task_title($base);
    }

    return harmony_crm_openai_clip_import_task_title($base . ' - ' . $subject);
}

function harmony_crm_openai_infer_import_task_title(string $context, string $contact_name): string
{
    $blob = harmony_crm_openai_fold_accents($context);
    $subject = harmony_crm_openai_extract_mail_subject_hint($context);
    $month_year = harmony_crm_openai_format_month_year_label($blob);

    $with_subject = static function (string $base) use ($subject): string {
        return harmony_crm_openai_append_subject_to_task_title($base, $subject);
    };

    if (preg_match('/\bautre\s+prestataire\b/u', $blob) && preg_match('/\b(septembre|octobre|novembre|decembre)\s+(\d{4})\b/u', $blob, $m)) {
        return harmony_crm_openai_clip_import_task_title(sprintf(
            __('Renvoyer proposition avant %1$s %2$s (fin contrat prestataire)', 'default'),
            (string) $m[1],
            (string) $m[2]
        ));
    }

    if (preg_match('/\brecontact|revenir\s+vers|revenir\s+en\b/u', $blob) && $month_year !== '') {
        return $with_subject(sprintf(
            /* translators: %s: month and year, e.g. janv. 2026 */
            __('Reprendre contact - échéance %s', 'default'),
            $month_year
        ));
    }

    if (preg_match('/\b(mi[- ]juillet|mi[- ]aout|mi[- ]septembre)\s+(\d{4})\b/u', $blob, $m)) {
        return $with_subject(sprintf(
            __('Relance commerciale %1$s %2$s', 'default'),
            str_replace('mi ', 'mi-', (string) $m[1]),
            (string) $m[2]
        ));
    }

    if (preg_match('/\b(visio|rendez[- ]vous|rdv|appel)\b/u', $blob) && preg_match('/\b(mardi|mercredi|jeudi|vendredi|lundi|\d{1,2}h)\b/u', $blob)) {
        return $with_subject(__('Tenir le RDV / visio convenu', 'default'));
    }

    if (preg_match('/\b(devis|proposition|offre)\b/u', $blob) && preg_match('/\b(etudier|etudier\s+en\s+interne|examen|retour\s+interne)\b/u', $blob)) {
        return $with_subject(__('Relancer après étude du devis / proposition', 'default'));
    }

    if (preg_match('/\b(devis|proposition)\b/u', $blob) && preg_match('/\b(avez[- ]vous\s+eu\s+(le\s+)?temps|regarder\s+notre\s+proposition|sans\s+retour)\b/u', $blob)) {
        return $with_subject(__('Relancer sur proposition envoyée (attente retour)', 'default'));
    }

    if (preg_match('/\b(budget|périmètre|perimetre|seo|avenant|3800|3750)\b/u', $blob) && preg_match('/\b(devis|proposition|negoci)\b/u', $blob)) {
        return $with_subject(__('Envoyer devis révisé (négociation périmètre / budget)', 'default'));
    }

    if (preg_match('/\b(bon\s+de\s+commande|devis\s+accept)\b/u', $blob)) {
        return $with_subject(__('Organiser kick-off projet (BC / devis accepté)', 'default'));
    }

    if (preg_match('/\b(codes?\s+d.?installation|mise\s+en\s+production|mep)\b/u', $blob)) {
        return $with_subject(__('Suivi MEP et codes d\'installation', 'default'));
    }

    if (preg_match('/\b(facture|acompte|virement)\b/u', $blob)) {
        return $with_subject(__('Confirmer réception paiement / facture', 'default'));
    }

    if (preg_match('/\b(formation|prise\s+en\s+main)\b/u', $blob)) {
        return $with_subject(__('Planifier formation back-office', 'default'));
    }

    if (preg_match('/\b(rgpd|cookies|bannière|cnil)\b/u', $blob)) {
        return $with_subject(__('Envoyer proposition conformité RGPD / cookies', 'default'));
    }

    if (preg_match('/\b(migrat|hebergeur|o2switch)\b/u', $blob)) {
        return $with_subject(__('Devis migration hébergement - avant échéance', 'default'));
    }

    if (preg_match('/\b(pagespeed|audit|search\s+console)\b/u', $blob)) {
        return $with_subject(__('Envoyer audit perf / SEO et devis correctifs', 'default'));
    }

    if (preg_match('/\b(salon|landing|evenement)\b/u', $blob)) {
        return $with_subject(__('Chiffrer landing / mini-site événement', 'default'));
    }

    if (preg_match('/\b(budget\s+q4|t1|report|pause)\b/u', $blob)) {
        return $with_subject(__('Relance projet reporté (budget / calendrier)', 'default'));
    }

    if ($month_year !== '') {
        return $with_subject(sprintf(
            __('Action planifiée - %s', 'default'),
            $month_year
        ));
    }

    if ($subject !== '') {
        return harmony_crm_openai_clip_import_task_title(sprintf(
            __('Suivi commercial : %s', 'default'),
            $subject
        ));
    }

    $name = trim($contact_name) !== '' ? trim($contact_name) : __('le contact', 'default');

    return harmony_crm_openai_clip_import_task_title(sprintf(
        __('Poursuivre le fil commercial avec %s', 'default'),
        $name
    ));
}

/**
 * @param list<array{title: string, due_date: string, comment: string}> $tasks
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_enrich_import_task_titles(array $tasks, string $context, string $contact_name): array
{
    if ($tasks === []) {
        return [];
    }

    $inferred = harmony_crm_openai_infer_import_task_title($context, $contact_name);

    foreach ($tasks as $index => $task) {
        $title = trim((string) ($task['title'] ?? ''));
        if (!harmony_crm_openai_is_generic_import_task_title($title)) {
            $tasks[$index]['title'] = harmony_crm_openai_clip_import_task_title($title);
            continue;
        }

        $tasks[$index]['title'] = $inferred;

        if (trim((string) ($task['comment'] ?? '')) === '' && $title !== '' && $title !== $inferred) {
            $tasks[$index]['comment'] = sprintf(
                __('Intitulé IA d’origine : %s', 'default'),
                $title
            );
        }
    }

    return $tasks;
}

/**
 * @param list<array{title: string, due_date: string, comment: string}> $primary
 * @param list<array{title: string, due_date: string, comment: string}> $fallback
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_merge_import_task_suggestions(array $primary, array $fallback): array
{
    if ($primary === []) {
        return $fallback;
    }
    if ($fallback === []) {
        return $primary;
    }

    $out = $primary;
    $titles = [];
    foreach ($primary as $task) {
        $titles[strtolower(trim($task['title'] ?? ''))] = true;
    }

    foreach ($fallback as $task) {
        $key = strtolower(trim($task['title'] ?? ''));
        if ($key === '' || isset($titles[$key])) {
            continue;
        }
        $out[] = $task;
        $titles[$key] = true;
    }

    return array_slice($out, 0, 3);
}

/**
 * @param list<array{title: string, due_date: string, comment: string}> $tasks
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_enrich_import_tasks_due_dates(array $tasks, string $context): array
{
    if ($tasks === []) {
        return [];
    }

    $blob = harmony_crm_openai_fold_accents($context);
    $today = harmony_crm_openai_today_ymd();

    foreach ($tasks as $index => $task) {
        $due = trim((string) ($task['due_date'] ?? ''));
        if ($due !== '' && $due >= $today) {
            continue;
        }

        $local_text = harmony_crm_openai_fold_accents(
            trim((string) ($task['title'] ?? '')) . "\n" . trim((string) ($task['comment'] ?? ''))
        );
        $due = harmony_crm_openai_guess_follow_up_due_date_from_text($local_text);
        if ($due === '' || $due < $today) {
            $due = harmony_crm_openai_guess_follow_up_due_date_from_text($blob);
        }
        if ($due === '' || $due < $today) {
            $due = harmony_crm_openai_default_due_date_from_task_context($local_text, $blob);
        }

        if ($due === '' || $due < $today) {
            $base_ts = strtotime($today . ' 12:00:00 UTC');
            if ($base_ts !== false) {
                $due = gmdate('Y-m-d', $base_ts + 7 * DAY_IN_SECONDS);
            }
        }

        if ($due !== '' && $due >= $today) {
            $tasks[$index]['due_date'] = $due;
        }
    }

    return $tasks;
}

function harmony_crm_openai_default_due_date_from_task_context(string $local_text, string $full_blob): string
{
    $text = $local_text . "\n" . $full_blob;
    $text = harmony_crm_openai_fold_accents($text);
    $today = harmony_crm_openai_today_ymd();

    $base_ts = strtotime($today . ' 12:00:00 UTC');
    if ($base_ts === false) {
        return '';
    }

    if (preg_match('/\b(rdv|rendez[- ]vous|visio|appel)\b/u', $text)) {
        return gmdate('Y-m-d', $base_ts + 2 * DAY_IN_SECONDS);
    }

    if (preg_match('/\b(devis|proposition|relance|relancer|recontacter|suivi)\b/u', $text)) {
        return gmdate('Y-m-d', $base_ts + 7 * DAY_IN_SECONDS);
    }

    if (harmony_crm_openai_contact_invites_later_follow_up($text)) {
        return gmdate('Y-m-d', $base_ts + 14 * DAY_IN_SECONDS);
    }

    return '';
}

/**
 * @param array<int, mixed> $raw_tasks
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_normalize_import_task_suggestions(array $raw_tasks): array
{
    $out = [];
    $today = harmony_crm_openai_today_ymd();

    foreach (array_slice($raw_tasks, 0, 3) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $title = harmony_crm_repair_unicode_escape_text(
            sanitize_text_field(trim((string) ($row['title'] ?? '')))
        );
        if ($title === '') {
            continue;
        }

        $due_date = harmony_crm_openai_parse_due_date_string((string) ($row['due_date'] ?? ''));
        if ($due_date !== '' && $due_date < $today) {
            $due_date = '';
        }

        $comment = harmony_crm_repair_unicode_escape_text(
            sanitize_textarea_field((string) ($row['comment'] ?? ''))
        );
        if (function_exists('mb_strlen') && mb_strlen($comment) > 400) {
            $comment = mb_substr($comment, 0, 400) . '…';
        } elseif (strlen($comment) > 400) {
            $comment = substr($comment, 0, 400) . '…';
        }

        $out[] = [
            'title'     => harmony_crm_openai_clip_import_task_title($title),
            'due_date'  => $due_date,
            'comment'   => $comment,
        ];
    }

    return $out;
}

/**
 * @return list<array{title: string, due_date: string, comment: string}>
 */
function harmony_crm_openai_heuristic_import_tasks(string $context, string $contact_name): array
{
    $blob = harmony_crm_openai_fold_accents($context);
    if ($blob === '') {
        return [];
    }

    $needs_follow_up = harmony_crm_openai_contact_invites_later_follow_up($blob)
        || (bool) preg_match(
            '/\b(je\s+reviendrai|date\s+convenue|revenir\s+vers|recontact|relance|programme\s+une|note\s+une|'
            . 'a\s+planifier|prendre\s+rendez|rdv\s+a|retour\s+d.?ici|fin\s+de\s+mois|semaine\s+prochaine|'
            . 'avant\s+le|mi[- ](janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre)|'
            . 'en\s+(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre))\b/u',
            $blob
        );

    $due_date = harmony_crm_openai_guess_follow_up_due_date_from_text($blob);
    if (!$needs_follow_up && $due_date === '') {
        return [];
    }
    if ($due_date === '') {
        $due_date = harmony_crm_openai_default_due_date_from_task_context($blob, $blob);
    }

    $title = harmony_crm_openai_infer_import_task_title($context, $contact_name);

    $snippet = '';
    if (preg_match('/Dernier extrait côté contact\s*:\s*(.+)/u', $context, $match)) {
        $snippet = trim((string) ($match[1] ?? ''));
    }
    if ($snippet === '' && preg_match('/\[Contact\][^\n]{10,200}/u', $context, $match)) {
        $snippet = trim((string) ($match[0] ?? ''));
    }
    $comment = $snippet !== ''
        ? sprintf(__('Repère extrait du mail : %s', 'default'), $snippet)
        : __('Reprise commerciale suggérée d’après une date ou un engagement dans l’historique e-mail.', 'default');

    return [[
        'title'     => $title,
        'due_date'  => $due_date,
        'comment'   => $comment,
    ]];
}

function harmony_crm_openai_guess_follow_up_due_date_from_text(string $text): string
{
    $text = harmony_crm_openai_fold_accents($text);
    $today = harmony_crm_openai_today_ymd();
    $year_now = (int) substr($today, 0, 4);
    $months = [
        'janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12,
        'janv' => 1, 'fevr' => 2, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    $accept = static function (int $year, int $month, int $day) use ($today): string {
        if (!checkdate($month, $day, $year)) {
            return '';
        }
        $candidate = sprintf('%04d-%02d-%02d', $year, $month, $day);

        return $candidate >= $today ? $candidate : '';
    };

    if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m)) {
        return $accept((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})\b/', $text, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
        if ($year < 100) {
            $year += 2000;
        }

        return $accept($year, $month, $day);
    }

    if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})\b(?!\.?\d)/', $text, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = $year_now;
        $candidate = $accept($year, $month, $day);
        if ($candidate !== '') {
            return $candidate;
        }

        return $accept($year + 1, $month, $day);
    }

    if (preg_match('/\bsemaine\s+prochaine\b/u', $text)) {
        $base = strtotime($today . ' 12:00:00 UTC');

        return $base !== false ? gmdate('Y-m-d', $base + 7 * DAY_IN_SECONDS) : '';
    }

    if (preg_match('/\bfin\s+de\s+mois\b/u', $text)) {
        $base = strtotime($today . ' 12:00:00 UTC');
        if ($base === false) {
            return '';
        }

        return gmdate('Y-m-t', $base);
    }

    if (preg_match('/\bT1\b/i', $text)) {
        return $accept($year_now, 3, 15) ?: $accept($year_now + 1, 1, 15);
    }

    if (preg_match('/\bQ1\b/i', $text)) {
        return $accept($year_now, 3, 20) ?: $accept($year_now + 1, 1, 20);
    }

    $month_pattern = 'janvier|fevrier|fevr|mars|avril|mai|juin|juillet|aout|septembre|sept|octobre|oct|novembre|nov|decembre|dec';

    if (preg_match(
        '/\b(?:en|debut|début|deb)\s+(' . $month_pattern . ')\s*[\s\/.-]*(\d{4})\b/u',
        $text,
        $m
    )) {
        $month = $months[strtolower((string) $m[1])] ?? 0;
        $year = (int) $m[2];
        if ($month > 0) {
            return $accept($year, $month, 5);
        }
    }

    if (preg_match(
        '/\bmi[- ]\s?(' . $month_pattern . ')\s*[\s\/.-]*(\d{4})\b/u',
        $text,
        $m
    )) {
        $month = $months[strtolower((string) $m[1])] ?? 0;
        $year = (int) $m[2];
        if ($month > 0) {
            return $accept($year, $month, 15);
        }
    }

    if (preg_match(
        '/\b(?:avant\s+(?:le|fin)|jusqu.?au?)\s*(\d{1,2})[\/\-.](\d{1,2})(?:[\/\-.](\d{2,4}))?\b/u',
        $text,
        $m
    )) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $year_now;
        if ($year < 100) {
            $year += 2000;
        }
        $candidate = $accept($year, $month, $day);
        if ($candidate !== '') {
            $ts = strtotime($candidate . ' 12:00:00 UTC');
            if ($ts !== false) {
                return gmdate('Y-m-d', $ts - 3 * DAY_IN_SECONDS);
            }
        }
    }

    if (preg_match(
        '/\b(' . $month_pattern . ')\s*[\s\/.-]*(\d{4})\b/u',
        $text,
        $m
    )) {
        $month = $months[strtolower((string) $m[1])] ?? 0;
        $year = (int) $m[2];
        if ($month > 0 && $year >= $year_now) {
            $before = (bool) preg_match('/\b(un\s+peu\s+avant|avant\s+cette\s+date|quelques\s+semaines\s+avant|avant\s+fin)\b/u', $text);
            $target_month = $month;
            $target_year = $year;
            $day = 1;
            if ($before) {
                $day = 15;
                if ($month === 1) {
                    $target_month = 12;
                    --$target_year;
                } else {
                    --$target_month;
                }
            }

            return $accept($target_year, $target_month, $day);
        }
    }

    return '';
}

/**
 * Crée des tâches sur la fiche contact (import mbox + IA).
 *
 * @param list<array{title: string, due_date: string, comment: string}> $suggestions
 */
function harmony_crm_openai_apply_import_tasks_to_contact(int $post_id, array $suggestions, int $assignee_user_id = 0): int
{
    if ($post_id <= 0 || get_post_type($post_id) !== HARMONY_CRM_CONTACT_POST_TYPE || $suggestions === []) {
        return 0;
    }

    if ($assignee_user_id > 0 && function_exists('harmony_crm_user_can_be_task_assignee')) {
        $user = get_userdata($assignee_user_id);
        if (!$user instanceof WP_User || !harmony_crm_user_can_be_task_assignee($user)) {
            $assignee_user_id = 0;
        }
    } else {
        $assignee_user_id = 0;
    }

    $existing = harmony_crm_get_contact_tasks_for_post($post_id);
    $existing_keys = [];
    foreach ($existing as $task) {
        if (!is_array($task)) {
            continue;
        }
        $key = strtolower(trim((string) ($task['title'] ?? ''))) . '|' . (string) ($task['due_date'] ?? '');
        $existing_keys[$key] = true;
    }

    $added = 0;
    foreach ($suggestions as $suggestion) {
        if (!is_array($suggestion)) {
            continue;
        }
        $title_raw = (string) ($suggestion['title'] ?? '');
        if (function_exists('harmony_crm_sanitize_mail_derived_label')) {
            $title_raw = harmony_crm_sanitize_mail_derived_label($title_raw);
        }

        $normalized = harmony_crm_normalize_contact_task([
            'title'       => $title_raw,
            'due_date'    => $suggestion['due_date'] ?? '',
            'comment'     => $suggestion['comment'] ?? '',
            'assignee_id' => $assignee_user_id,
            'done'        => false,
        ]);
        if ($normalized['title'] === '') {
            continue;
        }

        $key = strtolower($normalized['title']) . '|' . $normalized['due_date'];
        if (isset($existing_keys[$key])) {
            continue;
        }
        $existing_keys[$key] = true;

        $existing[] = harmony_crm_format_task_for_api($normalized);
        ++$added;
    }

    if ($added === 0) {
        return 0;
    }

    harmony_crm_save_contact_tasks($post_id, $existing);
    harmony_crm_bump_board_revision();
    update_post_meta(
        $post_id,
        '_harmony_import_ai_tasks_note',
        sprintf(
            /* translators: %d: number of tasks */
            __('%d tâche(s) créée(s) automatiquement depuis l’historique e-mail (IA).', 'default'),
            $added
        )
    );

    return $added;
}