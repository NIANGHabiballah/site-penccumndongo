<?php
require_once 'config.php';
setCorsHeaders();

// Sécurité : admin uniquement
$user = verifyToken();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé']);
    exit;
}

$db = getDB();
$resultats = [];
$erreurs = [];

try {
    $db->beginTransaction();

    // Étape 1 : recalculer note_totale dans cp2i_evaluations
    // note_totale = pertinence + coherence + correction + presentation (chacun /5, total /20)
    $stmt = $db->prepare("
        UPDATE cp2i_evaluations
        SET note_totale = ROUND(
            COALESCE(pertinence, 0) +
            COALESCE(coherence, 0) +
            COALESCE(correction, 0) +
            COALESCE(presentation, 0),
        2)
        WHERE note_totale IS NOT NULL OR pertinence IS NOT NULL
    ");
    $stmt->execute();
    $resultats[] = "Étape 1 : " . $stmt->rowCount() . " note_totale recalculées dans cp2i_evaluations";

    // Étape 2 : recalculer cp2i_textes.note = AVG(note_totale) de tous les correcteurs
    $stmt = $db->prepare("
        UPDATE cp2i_textes t
        JOIN (
            SELECT texte_id, ROUND(AVG(note_totale), 2) as note_moyenne
            FROM cp2i_evaluations
            WHERE note_totale IS NOT NULL
            GROUP BY texte_id
        ) e ON t.id = e.texte_id
        SET t.note = e.note_moyenne
    ");
    $stmt->execute();
    $resultats[] = "Étape 2 : " . $stmt->rowCount() . " notes moyennes recalculées dans cp2i_textes";

    $db->commit();

    // Vérification : afficher quelques exemples
    $stmt = $db->query("
        SELECT t.id, t.titre, t.note as note_moyenne,
               COUNT(e.id) as nb_correcteurs,
               GROUP_CONCAT(ROUND(e.note_totale,2) ORDER BY e.created_at SEPARATOR ' | ') as notes_detail
        FROM cp2i_textes t
        LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
        WHERE t.note IS NOT NULL
        GROUP BY t.id
        ORDER BY t.id
        LIMIT 20
    ");
    $exemples = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'   => true,
        'resultats' => $resultats,
        'exemples'  => $exemples
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    $db->rollBack();
    echo json_encode(['error' => $e->getMessage()]);
}
?>
