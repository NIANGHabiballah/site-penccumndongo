<?php
/**
 * RECALCUL NOTES FINALES
 * Met à jour cp2i_textes.note = moyenne réelle des évaluations des correcteurs
 * Pour tous les textes de l'édition 4 ayant au moins 1 évaluation
 */
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $db = getDB();

    // Récupérer tous les textes édition 4 avec leurs moyennes réelles
    $stmt = $db->prepare("
        SELECT 
            t.id,
            t.titre,
            t.note as note_actuelle,
            COUNT(e.id) as nb_evals,
            ROUND(AVG(e.note_totale), 2) as moyenne_reelle
        FROM cp2i_textes t
        INNER JOIN cp2i_evaluations e ON t.id = e.texte_id
        WHERE t.edition_id = 4
        GROUP BY t.id, t.titre, t.note
        HAVING COUNT(e.id) > 0
        ORDER BY t.id
    ");
    $stmt->execute();
    $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $mises_a_jour = [];
    $inchanges = [];

    foreach ($textes as $texte) {
        $nouvelle_note = (float)$texte['moyenne_reelle'];
        $ancienne_note = $texte['note_actuelle'] !== null ? (float)$texte['note_actuelle'] : null;

        if ($ancienne_note !== $nouvelle_note) {
            // Mettre à jour la note
            $stmt = $db->prepare("UPDATE cp2i_textes SET note = ? WHERE id = ?");
            $stmt->execute([$nouvelle_note, $texte['id']]);

            $mises_a_jour[] = [
                'texte_id'      => $texte['id'],
                'titre'         => $texte['titre'],
                'nb_evals'      => (int)$texte['nb_evals'],
                'ancienne_note' => $ancienne_note,
                'nouvelle_note' => $nouvelle_note
            ];
        } else {
            $inchanges[] = [
                'texte_id' => $texte['id'],
                'titre'    => $texte['titre'],
                'note'     => $nouvelle_note,
                'nb_evals' => (int)$texte['nb_evals']
            ];
        }
    }

    echo json_encode([
        'success'          => true,
        'total_textes'     => count($textes),
        'mises_a_jour'     => count($mises_a_jour),
        'inchanges'        => count($inchanges),
        'detail_maj'       => $mises_a_jour,
        'detail_inchanges' => $inchanges
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
