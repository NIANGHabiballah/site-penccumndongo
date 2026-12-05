<?php
/**
 * VÉRIFICATION NOTES DOUBLONS - LECTURE SEULE
 * État actuel des évaluations après saisie manuelle
 */
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

$textes_ids = [162, 163, 177, 192, 160, 165, 151, 183, 187, 189];

try {
    $db = getDB();
    $placeholders = implode(',', array_fill(0, count($textes_ids), '?'));

    $stmt = $db->prepare("
        SELECT 
            t.id as texte_id,
            t.titre,
            t.statut,
            t.note as note_finale,
            CONCAT(u.prenom, ' ', u.nom) as participant,
            COUNT(e.id) as nb_evaluations,
            GROUP_CONCAT(
                CONCAT(c.prenom, ' ', c.nom, ' → ', e.note_totale, '/20')
                ORDER BY e.created_at ASC
                SEPARATOR ' | '
            ) as detail_notes,
            AVG(e.note_totale) as moyenne_evaluations,
            MIN(e.note_totale) as note_min,
            MAX(e.note_totale) as note_max
        FROM cp2i_textes t
        JOIN cp2i_users u ON t.user_id = u.id
        LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
        LEFT JOIN cp2i_users c ON e.correcteur_id = c.id
        WHERE t.id IN ($placeholders)
        GROUP BY t.id, t.titre, t.statut, t.note, u.prenom, u.nom
        ORDER BY u.nom, t.created_at ASC
    ");
    $stmt->execute($textes_ids);
    $resultats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Grouper par participant
    $par_participant = [];
    foreach ($resultats as $r) {
        $par_participant[$r['participant']][] = $r;
    }

    echo json_encode([
        'verification_date' => date('Y-m-d H:i:s'),
        'par_participant'   => $par_participant
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>
