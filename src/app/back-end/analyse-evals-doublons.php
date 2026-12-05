<?php
/**
 * ANALYSE EVALUATIONS DOUBLONS
 * Pour chaque participant doublon, liste toutes ses évaluations
 * triées par complétude des remarques (longueur DESC)
 * LECTURE SEULE
 */
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

// Les 4 participants avec doublons et leurs textes
$participants = [
    ['user_id' => 314, 'nom' => 'Ndeye Fatou Seye',   'textes' => [162, 163, 177, 192]],
    ['user_id' => 38,  'nom' => 'Fatou Lama Diallo',   'textes' => [160, 165]],
    ['user_id' => 281, 'nom' => 'Salif Kourouma',      'textes' => [151, 183]],
    ['user_id' => 326, 'nom' => 'Xalima Xalima',       'textes' => [187, 189]],
];

try {
    $db = getDB();
    $rapport = [];

    foreach ($participants as $p) {
        $ids = $p['textes'];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // Toutes les évaluations pour ce participant, triées par longueur remarque DESC
        $stmt = $db->prepare("
            SELECT
                e.id          as eval_id,
                e.texte_id,
                t.titre,
                e.correcteur_id,
                CONCAT(c.prenom, ' ', c.nom) as correcteur_nom,
                e.pertinence,
                e.coherence,
                e.correction,
                e.presentation,
                e.note_totale,
                e.remarques,
                LENGTH(TRIM(COALESCE(e.remarques, ''))) as longueur_remarque,
                e.created_at
            FROM cp2i_evaluations e
            JOIN cp2i_textes t ON e.texte_id = t.id
            JOIN cp2i_users c ON e.correcteur_id = c.id
            WHERE e.texte_id IN ($placeholders)
            ORDER BY LENGTH(TRIM(COALESCE(e.remarques, ''))) DESC, e.note_totale DESC
        ");
        $stmt->execute($ids);
        $evals = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Marquer les 3 premières comme "à garder"
        foreach ($evals as $i => &$ev) {
            $ev['rang']       = $i + 1;
            $ev['a_garder']   = $i < 3;
            $ev['longueur_remarque'] = (int)$ev['longueur_remarque'];
        }
        unset($ev);

        $rapport[] = [
            'participant'     => $p['nom'],
            'user_id'         => $p['user_id'],
            'nb_evaluations'  => count($evals),
            'evaluations'     => $evals,
            'a_garder'        => array_slice($evals, 0, 3),
            'a_supprimer'     => array_slice($evals, 3),
        ];
    }

    echo json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
