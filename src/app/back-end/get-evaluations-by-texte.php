<?php
$backendDir = __DIR__ . '/back-end/';
if (!file_exists($backendDir . 'config.php')) {
    $backendDir = __DIR__ . '/';
}
require_once $backendDir . 'config.php';
setCorsHeaders();

$db = getDB();

if (!isset($_GET['texte_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'texte_id requis']);
    exit;
}

$texte_id = (int)$_GET['texte_id'];

try {
    // Récupérer toutes les évaluations pour ce texte_id
    $stmt = $db->prepare("
        SELECT 
            e.id,
            e.texte_id,
            e.correcteur_id,
            u.prenom AS correcteur_prenom,
            u.nom AS correcteur_nom,
            e.pertinence,
            e.coherence,
            e.correction,
            e.presentation,
            e.note_totale,
            e.remarques,
            e.created_at
        FROM cp2i_evaluations e
        LEFT JOIN cp2i_users u ON e.correcteur_id = u.id
        WHERE e.texte_id = ? 
        ORDER BY e.created_at ASC
    ");
    
    $stmt->execute([$texte_id]);
    $evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($evaluations);
    
} catch(PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erreur lors de la récupération des évaluations']);
}
?>