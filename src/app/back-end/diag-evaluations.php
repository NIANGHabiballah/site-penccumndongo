<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $db = getDB();

    // 1. Structure exacte de la table cp2i_evaluations
    $stmt = $db->query("DESCRIBE cp2i_evaluations");
    $structure = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Toutes les évaluations pour nos textes concernés — sans JOIN
    $stmt = $db->query("
        SELECT * FROM cp2i_evaluations 
        WHERE texte_id IN (151, 160, 163, 165, 183, 187)
        ORDER BY texte_id, created_at ASC
    ");
    $evals_brutes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Compter par texte
    $stmt = $db->query("
        SELECT texte_id, COUNT(*) as nb
        FROM cp2i_evaluations
        WHERE texte_id IN (151, 160, 163, 165, 183, 187)
        GROUP BY texte_id
    ");
    $comptage = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'structure_table'  => $structure,
        'comptage_par_texte' => $comptage,
        'evaluations_brutes' => $evals_brutes
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
