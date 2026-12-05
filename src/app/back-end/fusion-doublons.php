<?php
/**
 * FUSION DOUBLONS - SCRIPT DE NETTOYAGE
 * 
 * Pour chaque participant doublon :
 * 1. Garde le texte le plus récent comme texte officiel
 * 2. Rattache les 3 meilleures évaluations (remarques les plus complètes) à ce texte
 * 3. Supprime les évaluations en trop
 * 4. Supprime les textes doublons + leurs affectations
 * 5. Recalcule la note finale = moyenne des 3 évaluations retenues
 * 
 * TOUT EST DANS UNE TRANSACTION — rollback automatique si erreur
 */
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

// Données issues de analyse-evals-doublons.php
// texte_retenu = le plus récent (ORDER BY created_at DESC)
// evals_a_garder = les 3 eval_id avec remarques les plus complètes
$plan = [
    [
        'participant'    => 'Ndeye Fatou Seye',
        'user_id'        => 314,
        'texte_retenu'   => 192,   // le plus récent (22 nov)
        'textes_a_suppr' => [162, 163, 177],
        'evals_a_garder' => [459, 576, 488], // eval_ids à rattacher au texte 192
        // correcteurs : 343 (El Hadji Malick SALL), 342 (Alboury LOUM), 72 (Maodo SIBY)
    ],
    [
        'participant'    => 'Fatou Lama Diallo',
        'user_id'        => 38,
        'texte_retenu'   => 165,   // le plus récent (16 nov)
        'textes_a_suppr' => [160],
        'evals_a_garder' => [631, 636, 635], // remarques les plus complètes : Idy Ousmane SARR(16), El Hadji Malick SALL(11), Sada KANE(10)
        // correcteurs : 95 (Idy Ousmane SARR), 343 (El Hadji Malick SALL), 341 (Sada KANE)
    ],
    [
        'participant'    => 'Salif Kourouma',
        'user_id'        => 281,
        'texte_retenu'   => 183,   // le plus récent (21 nov)
        'textes_a_suppr' => [151],
        'evals_a_garder' => [633, 463, 538], // eval_ids à rattacher au texte 183
        // correcteurs : 65 (Ousmane GAYE), 66 (Serigne Oumar NIANG), 71 (Fatimata NIANG)
    ],
    [
        'participant'    => 'Xalima Xalima',
        'user_id'        => 326,
        'texte_retenu'   => 189,   // le plus récent (22 nov 13h39)
        'textes_a_suppr' => [187],
        'evals_a_garder' => [632, 455, 539], // eval_ids à rattacher au texte 189
        // correcteurs : 65 (Ousmane GAYE), 72 (Maodo SIBY), 67 (AbouL AziZ NDIAYE)
    ],
];

try {
    $db = getDB();
    $db->beginTransaction();

    $rapport = [];

    foreach ($plan as $p) {
        $log = [
            'participant'  => $p['participant'],
            'texte_retenu' => $p['texte_retenu'],
            'actions'      => [],
        ];

        // 1. Récupérer toutes les évaluations des textes doublons de ce participant
        $tous_textes = array_merge([$p['texte_retenu']], $p['textes_a_suppr']);
        $ph = implode(',', array_fill(0, count($tous_textes), '?'));
        $stmt = $db->prepare("SELECT id FROM cp2i_evaluations WHERE texte_id IN ($ph)");
        $stmt->execute($tous_textes);
        $toutes_evals = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'id');

        // 2. Identifier les évaluations à supprimer (toutes sauf les 3 à garder)
        $evals_a_suppr = array_values(array_diff($toutes_evals, $p['evals_a_garder']));

        // 3. Rattacher les 3 évaluations retenues au texte officiel
        // Avant chaque UPDATE, supprimer toute éval existante du même correcteur sur le texte retenu
        // pour éviter la violation de contrainte unique (texte_id + correcteur_id)
        foreach ($p['evals_a_garder'] as $eval_id) {
            // Récupérer le correcteur_id de cette éval
            $stmt = $db->prepare("SELECT correcteur_id FROM cp2i_evaluations WHERE id = ?");
            $stmt->execute([$eval_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) continue;
            $corr_id = $row['correcteur_id'];

            // Supprimer toute éval existante de ce correcteur sur le texte retenu (sauf l'éval elle-même)
            $stmt = $db->prepare("DELETE FROM cp2i_evaluations WHERE texte_id = ? AND correcteur_id = ? AND id != ?");
            $stmt->execute([$p['texte_retenu'], $corr_id, $eval_id]);
            $deleted = $stmt->rowCount();
            if ($deleted > 0) {
                $log['actions'][] = "doublon éval supprimé : correcteur $corr_id sur texte {$p['texte_retenu']}";
            }

            // Rattacher l'éval au texte retenu
            $stmt = $db->prepare("UPDATE cp2i_evaluations SET texte_id = ? WHERE id = ?");
            $stmt->execute([$p['texte_retenu'], $eval_id]);
            $log['actions'][] = "eval $eval_id rattachée au texte {$p['texte_retenu']}";
        }

        // 4. Supprimer les évaluations en trop
        if (!empty($evals_a_suppr)) {
            $ph2 = implode(',', array_fill(0, count($evals_a_suppr), '?'));
            $stmt = $db->prepare("DELETE FROM cp2i_evaluations WHERE id IN ($ph2)");
            $stmt->execute($evals_a_suppr);
            $log['actions'][] = count($evals_a_suppr) . " évaluation(s) supprimée(s) : " . implode(', ', $evals_a_suppr);
        }

        // 5. Supprimer les affectations des textes doublons
        foreach ($p['textes_a_suppr'] as $texte_id) {
            $stmt = $db->prepare("DELETE FROM cp2i_affectations WHERE texte_id = ?");
            $stmt->execute([$texte_id]);
            $log['actions'][] = "affectations du texte $texte_id supprimées";
        }

        // 6. Supprimer les textes doublons
        foreach ($p['textes_a_suppr'] as $texte_id) {
            $stmt = $db->prepare("DELETE FROM cp2i_textes WHERE id = ?");
            $stmt->execute([$texte_id]);
            $log['actions'][] = "texte $texte_id supprimé";
        }

        // 7. Recalculer la note finale du texte retenu = moyenne des 3 évaluations
        $stmt = $db->prepare("
            SELECT ROUND(AVG(note_totale), 2) as nouvelle_note
            FROM cp2i_evaluations
            WHERE texte_id = ?
        ");
        $stmt->execute([$p['texte_retenu']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $nouvelle_note = $row['nouvelle_note'];

        $stmt = $db->prepare("UPDATE cp2i_textes SET note = ?, statut = 'accepte' WHERE id = ?");
        $stmt->execute([$nouvelle_note, $p['texte_retenu']]);
        $log['actions'][] = "note du texte {$p['texte_retenu']} mise à jour : $nouvelle_note/20";
        $log['note_finale'] = $nouvelle_note;

        // 8. Mettre à jour les affectations du texte retenu pour correspondre aux correcteurs retenus
        // Récupérer les correcteur_id des 3 évaluations retenues
        $ph3 = implode(',', array_fill(0, count($p['evals_a_garder']), '?'));
        $stmt = $db->prepare("SELECT correcteur_id FROM cp2i_evaluations WHERE id IN ($ph3)");
        $stmt->execute($p['evals_a_garder']);
        $correcteurs_retenus = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'correcteur_id');

        // Supprimer les affectations du texte retenu qui ne correspondent pas aux correcteurs retenus
        $ph4 = implode(',', array_fill(0, count($correcteurs_retenus), '?'));
        $params = array_merge([$p['texte_retenu']], $correcteurs_retenus);
        $stmt = $db->prepare("DELETE FROM cp2i_affectations WHERE texte_id = ? AND corrector_id NOT IN ($ph4)");
        $stmt->execute($params);
        $deleted = $stmt->rowCount();
        if ($deleted > 0) {
            $log['actions'][] = "$deleted affectation(s) hors-correcteurs supprimée(s) du texte {$p['texte_retenu']}";
        }

        // Ajouter les affectations manquantes pour les correcteurs retenus
        foreach ($correcteurs_retenus as $corr_id) {
            $stmt = $db->prepare("SELECT id FROM cp2i_affectations WHERE texte_id = ? AND corrector_id = ?");
            $stmt->execute([$p['texte_retenu'], $corr_id]);
            if (!$stmt->fetch()) {
                $stmt = $db->prepare("INSERT INTO cp2i_affectations (texte_id, corrector_id) VALUES (?, ?)");
                $stmt->execute([$p['texte_retenu'], $corr_id]);
                $log['actions'][] = "affectation ajoutée : texte {$p['texte_retenu']} → correcteur $corr_id";
            }
        }

        $rapport[] = $log;
    }

    $db->commit();

    echo json_encode([
        'succes'    => true,
        'message'   => 'Fusion terminée avec succès. Transaction validée.',
        'rapport'   => $rapport,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'succes'  => false,
        'erreur'  => $e->getMessage(),
        'message' => 'Transaction annulée — aucune modification effectuée.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
