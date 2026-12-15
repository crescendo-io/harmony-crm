#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Génère un fichier .mbox simulant des échanges bilatéraux avec des clients (import Harmony CRM).
 *
 * Usage:
 *   php bin/generate-sample-mbox.php [--clients=40] [--owner=b.vidal@crescendo-studio.io] [--out=fixtures/harmony-crm-demo-40-varied.mbox]
 */

$options = getopt('', ['clients:', 'owner:', 'out:', 'shuffle:']);
$client_count = isset($options['clients']) ? max(1, (int) $options['clients']) : 40;
$owner_email = isset($options['owner']) ? strtolower(trim((string) $options['owner'])) : 'b.vidal@crescendo-studio.io';
$shuffle = !isset($options['shuffle']) || (string) $options['shuffle'] !== '0';
$out_path = isset($options['out'])
    ? (string) $options['out']
    : __DIR__ . '/../fixtures/harmony-crm-demo-40-varied.mbox';

if (!filter_var($owner_email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Adresse --owner invalide.\n");
    exit(1);
}

$owner_name = 'Benoît Vidal';

$first_names = [
    'Martin', 'Sophie', 'Étienne', 'Camille', 'Denis', 'Marie', 'Lucas', 'Julie', 'Thomas', 'Nathalie',
    'Pierre', 'Claire', 'Antoine', 'Isabelle', 'Nicolas', 'Céline', 'Julien', 'Anne', 'François', 'Sarah',
    'Hugo', 'Laura', 'Maxime', 'Émilie', 'Benjamin', 'Charlotte', 'Alexandre', 'Pauline', 'Guillaume', 'Audrey',
    'Romain', 'Valérie', 'Sébastien', 'Caroline', 'David', 'Sandrine', 'Olivier', 'Catherine', 'Fabien', 'Mélanie',
];
$last_names = [
    'Ricomard', 'Cordier', 'Bourene', 'Morel', 'Garnier', 'Lefèvre', 'Dupont', 'Bernard', 'Petit', 'Durand',
    'Lambert', 'Fontaine', 'Rousseau', 'Vincent', 'Muller', 'Henry', 'Roux', 'Simon', 'Michel', 'Lefebvre',
    'Girard', 'Bonnet', 'Dumas', 'Lopez', 'Martinez', 'André', 'Robin', 'Blanc', 'Guerin', 'Masson',
    'Bourgeois', 'Chevalier', 'Renard', 'Colin', 'Aubert', 'Leclerc', 'Marchand', 'Perrin', 'Faure', 'Guyot',
];
$companies = [
    'Alliance Diesel Refit', 'Naval Tech', 'Bretagne Menuiserie', 'Atlantique Énergie', 'Loire Numérique',
    'Armor Industrie', 'Ouest BTP', 'Marée Consulting', 'Pays de la Loire RH', 'Saint-Nazaire Web',
    'Océan Data', 'Golfe Maintenance', 'Estuaire Logistique', 'Côte Création', 'Port Atlantique SARL',
    'Hydrotech Nantes', 'Aérocampus Ouest', 'Vignoble Anjou', 'Metal Bretagne', 'Solar Loire',
    'Clinique Vet Armor', 'Transports Estuaire', 'Imprimerie Dubreuil', 'Cabinet Rivière', 'Eco Habitat 44',
    'Piscines Atlantique', 'Garage Kerno', 'Boulangerie Le Gal', 'Optique Mer', 'Agro Sud',
    'Cyber Shield PME', 'Formation Pro 35', 'Menuiserie Hénaff', 'Electricité Morin', 'Plomberie Josselin',
    'Architecture Littoral', 'Events Loire Valley', 'Photo Aérea BZH', 'Assurances Mir', 'Traiteur Breton',
];

/**
 * @return list<array{slug: string, subject: string, bodies: list<array{dir: 'out'|'in', text: string}>}>
 */
function sample_mbox_scenarios(): array
{
    return [
        [
            'slug' => 'deferred_provider',
            'subject' => 'Votre site internet',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Bonjour, nous accompagnons les PME sur la refonte web. Une prestation clé en main démarre à 350 €/mois. Seriez-vous ouvert à un échange ?'],
                ['dir' => 'in', 'text' => 'Bonjour, nous sommes engagés avec un autre prestataire jusqu\'en septembre 2026. N\'hésitez pas à revenir vers nous un peu avant avec une proposition.'],
                ['dir' => 'out', 'text' => 'Merci, je reviendrai vers vous à la date convenue avec une proposition et un mini-audit PageSpeed.'],
            ],
        ],
        [
            'slug' => 'lost_not_interested',
            'subject' => 'Refonte site vitrine',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Bonjour, je me permets de vous écrire au sujet de la modernisation de votre site.'],
                ['dir' => 'in', 'text' => 'Bonjour, merci mais nous ne sommes pas intéressés. Cordialement.'],
            ],
        ],
        [
            'slug' => 'lost_budget',
            'subject' => 'Tarifs refonte',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Notre forfait refonte complète est à 9 800 € HT avec SEO de base.'],
                ['dir' => 'in', 'text' => 'C\'est au-dessus de notre budget, nous restons sur 4 000 € max. Sans suite de notre côté.'],
            ],
        ],
        [
            'slug' => 'lost_competitor',
            'subject' => 'Projet digital',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Avez-vous pu comparer notre proposition avec vos autres devis ?'],
                ['dir' => 'in', 'text' => 'Nous avons retenu un autre fournisseur sur critère prix. Merci pour votre temps.'],
            ],
        ],
        [
            'slug' => 'active_rdv_visio',
            'subject' => 'Demande de rendez-vous',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Pouvez-vous préciser vos priorités : vitrine, e-commerce ou les deux ?'],
                ['dir' => 'in', 'text' => 'Refonte vitrine pour le T2, intégration catalogue PDF. Disponible mardi 14h en visio ?'],
                ['dir' => 'out', 'text' => 'Mardi 14h me convient, invitation Teams envoyée.'],
                ['dir' => 'in', 'text' => 'Parfait, à mardi.'],
            ],
        ],
        [
            'slug' => 'active_rdv_phone',
            'subject' => 'Suite formulaire contact',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Bonjour, nous cherchons un partenaire pour refondre notre site et Google Business. Budget 12k.'],
                ['dir' => 'out', 'text' => 'Merci pour votre demande. Je vous propose un appel jeudi 10h ou 16h.'],
                ['dir' => 'in', 'text' => 'Jeudi 16h, appelez-moi au 02 40 00 00 00.'],
            ],
        ],
        [
            'slug' => 'won_install_codes',
            'subject' => 'Codes installation module',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Bonjour, voici les accès FTP et WordPress pour la recette.'],
                ['dir' => 'in', 'text' => 'Merci. Pouvez-vous renvoyer les codes d\'installation du module newsletter et confirmer la date de MEP ?'],
                ['dir' => 'out', 'text' => 'Codes en PJ, mise en production vendredi 18h si la recette est OK.'],
            ],
        ],
        [
            'slug' => 'won_modifs_prod',
            'subject' => 'Modifications page d\'accueil',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Le bandeau promo doit passer en « Soldes hiver » et le CTA pointer vers /promo.'],
                ['dir' => 'out', 'text' => 'C\'est noté, livraison demain en préprod pour validation.'],
                ['dir' => 'in', 'text' => 'Validé en préprod, vous pouvez pousser en prod.'],
            ],
        ],
        [
            'slug' => 'won_facturation',
            'subject' => 'Facture acompte 30%',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Bonjour, veuillez trouver la facture d\'acompte suite au bon de commande signé.'],
                ['dir' => 'in', 'text' => 'Virement effectué ce matin, merci de confirmer réception.'],
                ['dir' => 'out', 'text' => 'Paiement bien reçu, nous lançons la phase design.'],
            ],
        ],
        [
            'slug' => 'quote_under_review',
            'subject' => 'Proposition commerciale',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Comme convenu, ci-joint notre devis pour la refonte. Je reste disponible pour vos questions.'],
                ['dir' => 'in', 'text' => 'Bonjour, nous avons bien reçu le devis et allons l\'étudier en interne avec la direction.'],
                ['dir' => 'out', 'text' => 'Avez-vous eu le temps de regarder notre proposition ? Je peux ajuster le périmètre SEO si besoin.'],
            ],
        ],
        [
            'slug' => 'quote_questions',
            'subject' => 'Devis refonte e-commerce',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Devis 14 500 € HT : 80 produits, paiement Stripe, formation 2h incluse.'],
                ['dir' => 'in', 'text' => 'Le montant nous convient globalement. La maintenance annuelle est-elle obligatoire ? Délai de livraison réaliste ?'],
                ['dir' => 'out', 'text' => 'Maintenance optionnelle. Livraison 10 semaines après validation maquettes.'],
            ],
        ],
        [
            'slug' => 'relancer_silence',
            'subject' => 'Relance proposition',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Bonjour, je me permets de relancer concernant le devis envoyé le mois dernier.'],
                ['dir' => 'in', 'text' => 'Désolé pour le délai, le sujet est toujours d\'actualité. On en reparle la semaine prochaine ?'],
            ],
        ],
        [
            'slug' => 'relancer_no_reply',
            'subject' => 'Toujours d\'actualité ?',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Suite à notre visio, je vous ai transmis une proposition à 6 200 €. Avez-vous eu un retour en interne ?'],
                ['dir' => 'in', 'text' => 'Désolé pour le silence, le sujet est en pause faute de budget Q4. On reviendra vers vous au T1.'],
                ['dir' => 'out', 'text' => 'Merci pour votre transparence, je note une relance pour février.'],
            ],
        ],
        [
            'slug' => 'new_form_lead',
            'subject' => 'Demande via formulaire',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Nous voulons un site multilingue FR/EN, lancement prévu en mars.'],
                ['dir' => 'out', 'text' => 'Merci pour votre message. Quel budget et quels contenus avez-vous déjà prêts ?'],
                ['dir' => 'in', 'text' => 'Budget 15k, textes FR prêts, traduction EN à prévoir.'],
            ],
        ],
        [
            'slug' => 'negotiation_scope',
            'subject' => 'Négociation périmètre',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Proposition 4 200 € HT avec blog et SEO technique.'],
                ['dir' => 'in', 'text' => 'Pouvez-vous retirer le blog et renforcer le référencement local pour rester sous 3 800 € ?'],
                ['dir' => 'out', 'text' => 'Avenant à 3 750 € HT : pas de blog, pack SEO local renforcé.'],
            ],
        ],
        [
            'slug' => 'negotiation_payment',
            'subject' => 'Échéancier',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Nous validerions si paiement en 4 fois sans frais.'],
                ['dir' => 'out', 'text' => 'Possible : 30 % commande, 30 % maquettes, 30 % recette, 10 % mise en ligne.'],
                ['dir' => 'in', 'text' => 'OK pour nous, envoyez le bon de commande.'],
            ],
        ],
        [
            'slug' => 'deferred_january',
            'subject' => 'Suite échange téléphonique',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Comme promis, voici trois références dans votre secteur.'],
                ['dir' => 'in', 'text' => 'Merci. Recontactez-nous en janvier 2026, nous bouclons le plan marketing.'],
                ['dir' => 'out', 'text' => 'Noté, je vous écris début janvier 2026.'],
            ],
        ],
        [
            'slug' => 'deferred_q3',
            'subject' => 'Calendrier projet',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Projet intéressant mais démarrage seulement en septembre 2026, revenez vers nous en juillet.'],
                ['dir' => 'out', 'text' => 'Très bien, je programme une relance pour mi-juillet 2026.'],
            ],
        ],
        [
            'slug' => 'exchange_technical',
            'subject' => 'Questions techniques WordPress',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Votre stack est-elle compatible avec notre hébergeur o2switch et multisite ?'],
                ['dir' => 'out', 'text' => 'Oui, PHP 8.2, multisite possible, pas de dépendance propriétaire.'],
                ['dir' => 'in', 'text' => 'Parfait, on avance. Envoyez une proposition avec planning détaillé.'],
            ],
        ],
        [
            'slug' => 'exchange_branding',
            'subject' => 'Charte graphique',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Avez-vous une charte ou faut-il prévoir une déclinaison web ?'],
                ['dir' => 'in', 'text' => 'Nous avons un logo et couleurs Pantone, pas de maquettes. Besoin d\'accompagnement UX.'],
                ['dir' => 'out', 'text' => 'Je propose un atelier maquette ½ journée puis validation Figma.'],
            ],
        ],
        [
            'slug' => 'support_ticket',
            'subject' => 'Formulaire contact HS',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Depuis la mise à jour, le formulaire ne envoie plus les leads. Urgent.'],
                ['dir' => 'out', 'text' => 'Analyse en cours, correctif SMTP appliqué en prod à 11h.'],
                ['dir' => 'in', 'text' => 'Test OK de mon côté, merci pour la réactivité.'],
            ],
        ],
        [
            'slug' => 'sav_formation',
            'subject' => 'Formation back-office',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Pouvez-vous organiser une formation 1h pour notre alternante sur la mise à jour des actualités ?'],
                ['dir' => 'out', 'text' => 'Créneau proposé mercredi 11h en visio, enregistrement possible.'],
                ['dir' => 'in', 'text' => 'Merci, mercredi 11h convient.'],
            ],
        ],
        [
            'slug' => 'prospection_cold',
            'subject' => 'Vitrine Google PageSpeed',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Votre site affiche 42/100 mobile sur PageSpeed. Nous pouvons vous montrer un plan d\'action gratuit.'],
                ['dir' => 'in', 'text' => 'Envoyez le rapport, nous sommes curieux mais sans engagement.'],
            ],
        ],
        [
            'slug' => 'inbound_referral',
            'subject' => 'Recommandation cabinet comptable',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Le cabinet Dupuis nous a recommandé votre agence pour notre nouveau site associés.'],
                ['dir' => 'out', 'text' => 'Merci, ravi d\'échanger. Quel calendrier et quel budget envisagez-vous ?'],
                ['dir' => 'in', 'text' => 'Lancement Q1, enveloppe 20k, 6 pages + espace client léger.'],
            ],
        ],
        [
            'slug' => 'multithread_devis_sent',
            'subject' => 'Re: Re: Création devis',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Premier jet de chiffrage : 7 900 €.'],
                ['dir' => 'in', 'text' => 'Trop haut, retirez l\'intégration CRM.'],
                ['dir' => 'out', 'text' => 'Version allégée à 5 400 €, devis v2 joint.'],
                ['dir' => 'in', 'text' => 'On étudie la v2 en comité mercredi.'],
            ],
        ],
        [
            'slug' => 'english_thread',
            'subject' => 'Website redesign inquiry',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Hi, we need a bilingual corporate site, timeline Q2. Can you send a quote?'],
                ['dir' => 'out', 'text' => 'Thanks for reaching out. I\'ll send a proposal by Friday with options.'],
                ['dir' => 'in', 'text' => 'Great, looking forward to it.'],
            ],
        ],
        [
            'slug' => 'short_closed',
            'subject' => 'Partenariat',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Seriez-vous intéressés par une refonte progressive sur 6 mois ?'],
                ['dir' => 'in', 'text' => 'Non merci.'],
            ],
        ],
        [
            'slug' => 'interest_rdv_cancel',
            'subject' => 'Report rendez-vous',
            'bodies' => [
                ['dir' => 'out', 'text' => 'RDV confirmé vendredi 9h pour cadrage.'],
                ['dir' => 'in', 'text' => 'Imprévu, pouvez-vous décaler à lundi même heure ?'],
                ['dir' => 'out', 'text' => 'Lundi 9h, invitation mise à jour.'],
            ],
        ],
        [
            'slug' => 'content_delay',
            'subject' => 'Contenus manquants',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Il nous manque encore 4 fiches produits pour lancer l\'intégration.'],
                ['dir' => 'in', 'text' => 'Textes envoyés ce soir, photos demain. Désolé pour le retard.'],
                ['dir' => 'out', 'text' => 'Reçu, on reprend le planning dès demain matin.'],
            ],
        ],
        [
            'slug' => 'seo_audit_offer',
            'subject' => 'Audit SEO offert',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Voici 12 recommandations prioritaires extraites de votre Search Console.'],
                ['dir' => 'in', 'text' => 'Très utile. Combien coûte la mise en œuvre des 3 premiers points ?'],
                ['dir' => 'out', 'text' => 'Forfait quick-wins à 890 € HT, livraison 2 semaines.'],
            ],
        ],
        [
            'slug' => 'lost_internal_project',
            'subject' => 'Réponse interne',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Je reste à disposition si vous souhaitez avancer sur le devis.'],
                ['dir' => 'in', 'text' => 'Finalement nous internalisons avec notre stagiaire. Bonne continuation.'],
            ],
        ],
        [
            'slug' => 'won_signed_po',
            'subject' => 'Bon de commande signé',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Bon de commande signé en pièce jointe, devis accepté tel quel.'],
                ['dir' => 'out', 'text' => 'Merci ! Kick-off planifié mardi, accès analytics à envoyer quand possible.'],
            ],
        ],
        [
            'slug' => 'pre_quote_discovery',
            'subject' => 'Questionnaire découverte',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Pour affiner le devis, pouvez-vous compléter ce questionnaire (5 min) ?'],
                ['dir' => 'in', 'text' => 'Fait. Nous voulons surtout générer des leads B2B, pas de vente en ligne.'],
                ['dir' => 'out', 'text' => 'Parfait, je vous envoie deux scénarios de devis jeudi.'],
            ],
        ],
        [
            'slug' => 'relancer_events',
            'subject' => 'Salon Prodmont',
            'bodies' => [
                ['dir' => 'in', 'text' => 'On s\'est croisés au salon, vous m\'aviez parlé d\'un mini-site événement.'],
                ['dir' => 'out', 'text' => 'Oui ! Je peux vous proposer une landing 3 sections livrée en 10 jours.'],
                ['dir' => 'in', 'text' => 'Go, budget max 2 500 €.'],
            ],
        ],
        [
            'slug' => 'compliance_rgpd',
            'subject' => 'Bannière cookies',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Notre DPO demande une refonte du bandeau RGPD conforme CNIL 2025.'],
                ['dir' => 'out', 'text' => 'Audit gratuit + proposition 1 200 € pour CMP et politique à jour.'],
                ['dir' => 'in', 'text' => 'Validez si intervention possible avant le 28/02.'],
            ],
        ],
        [
            'slug' => 'accessibility',
            'subject' => 'Accessibilité RGAA',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Votre site est à environ 60 % RGAA. Voulez-vous un plan de mise en conformité ?'],
                ['dir' => 'in', 'text' => 'Oui, c\'est une exigence de notre appel d\'offres public. Devis sous 10 jours ?'],
            ],
        ],
        [
            'slug' => 'hosting_migration',
            'subject' => 'Migration hébergement',
            'bodies' => [
                ['dir' => 'in', 'text' => 'Notre hébergeur ferme fin mars. Pouvez-vous migrer WordPress + emails ?'],
                ['dir' => 'out', 'text' => 'Oui, forfait migration 650 €, zéro coupure si DNS anticipés.'],
                ['dir' => 'in', 'text' => 'Lancez, nous validons le devis oral.'],
            ],
        ],
        [
            'slug' => 'linkedin_outreach',
            'subject' => 'Message LinkedIn',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Suite à votre message LinkedIn : je vous partage notre plaquette services PME.'],
                ['dir' => 'in', 'text' => 'Merci, on compare 3 agences, retour d\'ici fin de mois.'],
            ],
        ],
        [
            'slug' => 'reactivation_old_client',
            'subject' => 'Mise à jour site 2023',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Cela fait 2 ans, souhaitez-vous un audit gratuit pour voir ce qui a changé côté Google ?'],
                ['dir' => 'in', 'text' => 'Pourquoi pas, nous pensons refaire la home cette année.'],
                ['dir' => 'out', 'text' => 'Je propose un call de 20 min pour prioriser.'],
            ],
        ],
        [
            'slug' => 'lost_timing',
            'subject' => 'Timing projet',
            'bodies' => [
                ['dir' => 'out', 'text' => 'Votre lancement était prévu en novembre, est-ce toujours d\'actualité ?'],
                ['dir' => 'in', 'text' => 'Projet reporté sine die, nous vous recontacterons si besoin.'],
            ],
        ],
    ];
}

function mbox_escape_body(string $body): string
{
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $lines = explode("\n", $body);
    $out = [];
    foreach ($lines as $line) {
        if (str_starts_with($line, 'From ')) {
            $line = '>' . $line;
        }
        $out[] = $line;
    }

    return implode("\r\n", $out);
}

function rfc2822_date(int $timestamp): string
{
    return gmdate('D, d M Y H:i:s O', $timestamp);
}

function sample_mbox_ascii_slug(string $text, string $separator): string
{
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    }

    $text = strtolower($text);
    $text = (string) preg_replace('/[^a-z0-9]+/', $separator, $text);

    return trim($text, $separator);
}

function mbox_encode_subject(string $subject): string
{
    $subject = str_replace(["\xE2\x80\x94", "\xE2\x80\x93"], '-', $subject);
    if (function_exists('iconv')) {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $subject);
        if (is_string($ascii) && $ascii !== '') {
            $subject = $ascii;
        }
    }

    return preg_replace('/\s+/', ' ', trim($subject)) ?? trim($subject);
}

/**
 * @param array{slug: string, subject: string, bodies: list<array{dir: 'out'|'in', text: string}>} $scenario
 */
function append_thread_messages(
    string $path,
    string $owner_email,
    string $owner_name,
    string $contact_name,
    string $contact_email,
    string $thread_id,
    array $scenario,
    int $base_ts
): int {
    $written = 0;
    $subject = $scenario['subject'];

    $hour_offset = 0;
    foreach ($scenario['bodies'] as $idx => $row) {
        $is_out = ($row['dir'] ?? 'out') === 'out';
        $ts = $base_ts + $hour_offset * 3600 + $idx * 90;
        ++$hour_offset;
        if ($hour_offset === 1 && $is_out === false) {
            $hour_offset = 1;
        }

        $from_email = $is_out ? $owner_email : $contact_email;
        $from_name = $is_out ? $owner_name : $contact_name;
        $to_email = $is_out ? $contact_email : $owner_email;
        $to_name = $is_out ? $contact_name : $owner_name;

        $mbox_from = 'From ' . $from_email . ' ' . date('D M j H:i:s Y', $ts);
        $message_id = '<' . $thread_id . '-' . $idx . '@harmony-crm.demo>';

        $headers = [
            $mbox_from,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . sprintf('"%s" <%s>', addcslashes($from_name, '"'), $from_email),
            'To: ' . sprintf('"%s" <%s>', addcslashes($to_name, '"'), $to_email),
            'Subject: ' . mbox_encode_subject($subject),
            'Date: ' . rfc2822_date($ts),
            'Message-ID: ' . $message_id,
        ];

        $body = mbox_escape_body((string) $row['text']);
        $chunk = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n\r\n";
        file_put_contents($path, $chunk, FILE_APPEND | LOCK_EX);
        ++$written;
    }

    return $written;
}

$dir = dirname($out_path);
if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
    fwrite(STDERR, "Impossible de créer le dossier : {$dir}\n");
    exit(1);
}

file_put_contents($out_path, '');

$scenarios = sample_mbox_scenarios();
if ($shuffle) {
    shuffle($scenarios);
}

$total_messages = 0;
$base_day = strtotime('2025-03-10 08:30:00');

for ($i = 0; $i < $client_count; ++$i) {
    $fn = $first_names[$i % count($first_names)];
    $ln = $last_names[$i % count($last_names)];
    $contact_name = $fn . ' ' . $ln;
    $company_slug = sample_mbox_ascii_slug($companies[$i % count($companies)], '-');
    if ($company_slug === '') {
        $company_slug = 'client-' . sprintf('%03d', $i + 1);
    }
    $local = sample_mbox_ascii_slug($fn . '.' . $ln, '.');
    if ($local === '') {
        $local = 'contact';
    }
    $contact_email = $local . '.' . sprintf('%03d', $i + 1) . '@' . $company_slug . '.demo';

    $scenario = $scenarios[$i % count($scenarios)];
    $thread_id = 'varied-' . sprintf('%03d', $i + 1);
    $base_ts = $base_day + ($i * 86400 * 3) + ($i % 7) * 3600;

    $total_messages += append_thread_messages(
        $out_path,
        $owner_email,
        $owner_name,
        $contact_name,
        $contact_email,
        $thread_id,
        $scenario,
        $base_ts
    );
}

$size = filesize($out_path);
$size_kb = $size !== false ? round($size / 1024, 1) : 0;

echo "Fichier : {$out_path}\n";
echo "Clients : {$client_count}\n";
echo "Scénarios distincts : " . min($client_count, count(sample_mbox_scenarios())) . "\n";
echo "Messages : {$total_messages}\n";
echo "Taille : {$size_kb} Ko\n";
echo "Owner : {$owner_email}\n";