<?php
/**
 * AUDIT DOUBLONS - LECTURE SEULE
 * Analyse complète des textes en double pour édition 4
 * NE MODIFIE RIEN - uniquement SELECT
 */
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $db = getDB();

    // 1. Identifier tous les participants avec plusieurs textes en édition 4
    $stmt = $db->prepare("
        SELECT 
            t.user_id,
            CONCAT(u.prenom, ' ', u.nom) as participant_nom,
            u.email as participant_email,
            COUNT(t.id) as nb_textes,
            GROUP_CONCAT(t.id ORDER BY t.created_at ASC) as texte_ids,
            MIN(t.created_at) as premier_texte,
            MAX(t.created_at) as dernier_texte
        FROM cp2i_textes t
        JOIN cp2i_users u ON t.user_id = u.id
        WHERE t.edition_id = 4
        GROUP BY t.user_id
        HAVING COUNT(t.id) > 1
        ORDER BY COUNT(t.id) DESC
    ");
    $stmt->execute();
    $participants_doublons = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $rapport = [];

    foreach ($participants_doublons as $participant) {
        $user_id = $participant['user_id'];
        $ids = explode(',', $participant['texte_ids']);

        // 2. Détail complet de chaque texte doublon
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare("
            SELECT 
                t.id,
                t.titre,
                t.langue,
                t.theme,
                t.nb_vers,
                t.statut,
                t.note,
                t.commentaire,
                t.created_at,
                LEFT(t.contenu, 200) as contenu_extrait
            FROM cp2i_textes t
            WHERE t.id IN ($placeholders)
            ORDER BY t.created_at ASC
        ");
        $stmt->execute($ids);
        $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $textes_detail = [];
        foreach ($textes as $texte) {
            $tid = $texte['id'];

            // 3. Affectations pour ce texte
            $stmt2 = $db->prepare("
                SELECT 
                    a.id as affectation_id,
                    a.corrector_id,
                    CONCAT(c.prenom, ' ', c.nom) as correcteur_nom,
                    c.email as correcteur_email,
                    a.created_at as date_affectation
                FROM cp2i_affectations a
                JOIN cp2i_users c ON a.corrector_id = c.id
                WHERE a.texte_id = ?
                ORDER BY a.created_at ASC
            ");
            $stmt2->execute([$tid]);
            $affectations = $stmt2->fetchAll(PDO::FETCH_ASSOC);

            // 4. Évaluations pour ce texte
            $stmt3 = $db->prepare("
                SELECT 
                    e.id as evaluation_id,
                    e.correcteur_id,
                    CONCAT(c.prenom, ' ', c.nom) as correcteur_nom,
                    c.email as correcteur_email,
                    e.pertinence,
                    e.coherence,
                    e.correction,
                    e.presentation,
                    e.note_totale,
                    e.remarques,
                    e.created_at as date_evaluation,
                    e.updated_at as date_maj
                FROM cp2i_evaluations e
                JOIN cp2i_users c ON e.correcteur_id = c.id
                WHERE e.texte_id = ?
                ORDER BY e.created_at ASC
            ");
            $stmt3->execute([$tid]);
            $evaluations = $stmt3->fetchAll(PDO::FETCH_ASSOC);

            $textes_detail[] = [
                'texte_id'        => $tid,
                'titre'           => $texte['titre'],
                'langue'          => $texte['langue'],
                'theme'           => $texte['theme'],
                'nb_vers'         => $texte['nb_vers'],
                'statut'          => $texte['statut'],
                'note'            => $texte['note'],
                'commentaire'     => $texte['commentaire'],
                'created_at'      => $texte['created_at'],
                'contenu_extrait' => $texte['contenu_extrait'],
                'nb_affectations' => count($affectations),
                'nb_evaluations'  => count($evaluations),
                'affectations'    => $affectations,
                'evaluations'     => $evaluations,
                'est_evalue'      => count($evaluations) > 0,
                'est_affecte'     => count($affectations) > 0,
            ];
        }

        // 5. Identifier le texte le plus récent (candidat à garder)
        $plus_recent_id = max($ids);
        $plus_ancien_id = min($ids);

        // 6. Vérifier si le plus récent a des évaluations
        $plus_recent = array_filter($textes_detail, fn($t) => $t['texte_id'] == $plus_recent_id);
        $plus_recent = array_values($plus_recent)[0] ?? null;

        // 7. Résumé des risques
        $total_evaluations = array_sum(array_column($textes_detail, 'nb_evaluations'));
        $textes_evalues = array_filter($textes_detail, fn($t) => $t['est_evalue']);
        $textes_non_evalues = array_filter($textes_detail, fn($t) => !$t['est_evalue']);

        // 8. Conflits de notes (si plusieurs textes évalués avec notes différentes)
        $notes = array_filter(array_column($textes_detail, 'note'), fn($n) => $n !== null);
        $conflit_notes = count(array_unique($notes)) > 1;

        $rapport[] = [
            'participant' => [
                'user_id'   => $user_id,
                'nom'       => $participant['participant_nom'],
                'email'     => $participant['participant_email'],
                'nb_textes' => (int)$participant['nb_textes'],
            ],
            'textes'              => $textes_detail,
            'plus_recent_id'      => (int)$plus_recent_id,
            'plus_ancien_id'      => (int)$plus_ancien_id,
            'total_evaluations'   => $total_evaluations,
            'nb_textes_evalues'   => count($textes_evalues),
            'nb_textes_non_evalues' => count($textes_non_evalues),
            'conflit_notes'       => $conflit_notes,
            'notes_presentes'     => array_values($notes),
            'risque' => [
                'niveau'      => $total_evaluations > 0 ? ($conflit_notes ? 'CRITIQUE' : 'ELEVE') : 'FAIBLE',
                'description' => $total_evaluations === 0
                    ? 'Aucune évaluation — suppression anciens textes sans risque'
                    : ($conflit_notes
                        ? 'CONFLIT: plusieurs textes ont des notes différentes — décision manuelle requise'
                        : "Évaluations présentes mais cohérentes — transfert possible vers texte ID $plus_recent_id")
            ]
        ];
    }

    // 9. Résumé global
    $total_doublons = count($rapport);
    $total_textes_a_supprimer = array_sum(array_map(fn($r) => $r['participant']['nb_textes'] - 1, $rapport));
    $total_evals_impactees = array_sum(array_column($rapport, 'total_evaluations'));

    echo json_encode([
        'audit_date'              => date('Y-m-d H:i:s'),
        'edition'                 => 4,
        'lecture_seule'           => true,
        'resume' => [
            'participants_avec_doublons' => $total_doublons,
            'total_textes_en_trop'       => $total_textes_a_supprimer,
            'total_evaluations_impactees' => $total_evals_impactees,
        ],
        'participants'            => $rapport
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
