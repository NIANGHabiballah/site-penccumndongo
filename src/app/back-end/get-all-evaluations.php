<?php
$backendDir = __DIR__ . '/back-end/';
if (!file_exists($backendDir . 'config.php')) {
    $backendDir = __DIR__ . '/';
}
require_once $backendDir . 'config.php';
setCorsHeaders();

$db = getDB();

$edition_id = isset($_GET['edition_id']) ? (int)$_GET['edition_id'] : null;

try {
    if ($edition_id) {
        $stmt = $db->prepare("
            SELECT 
                e.id, e.texte_id, e.correcteur_id,
                u.prenom AS correcteur_prenom, u.nom AS correcteur_nom,
                e.pertinence, e.coherence, e.correction, e.presentation,
                e.note_totale, e.remarques, e.created_at
            FROM cp2i_evaluations e
            LEFT JOIN cp2i_users u ON e.correcteur_id = u.id
            INNER JOIN cp2i_textes t ON e.texte_id = t.id
            WHERE t.edition_id = ?
            ORDER BY e.texte_id ASC, e.created_at ASC
        ");
        $stmt->execute([$edition_id]);
    } else {
        $stmt = $db->prepare("
            SELECT 
                e.id, e.texte_id, e.correcteur_id,
                u.prenom AS correcteur_prenom, u.nom AS correcteur_nom,
                e.pertinence, e.coherence, e.correction, e.presentation,
                e.note_totale, e.remarques, e.created_at
            FROM cp2i_evaluations e
            LEFT JOIN cp2i_users u ON e.correcteur_id = u.id
            ORDER BY e.texte_id ASC, e.created_at ASC
        ");
        $stmt->execute();
    }

    $evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Grouper par texte_id pour faciliter le travail côté Angular
    $grouped = [];
    foreach ($evaluations as $eval) {
        $grouped[$eval['texte_id']][] = $eval;
    }

    echo json_encode(['evaluations' => $grouped]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erreur récupération évaluations']);
}
?>
