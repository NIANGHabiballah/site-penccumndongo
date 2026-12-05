<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

try {
    $db = getDB();

    // edition_id reçu = numéro de l'édition (3 ou 4), identique à ce qui est stocké dans cp2i_textes.edition_id
    $editionNumero = isset($_GET['edition_id']) ? (int)$_GET['edition_id'] : null;

    // Si pas de paramètre, prendre l'édition active
    if (!$editionNumero) {
        $stmtEd = $db->prepare("SELECT numero FROM cp2i_editions WHERE is_active = TRUE LIMIT 1");
        $stmtEd->execute();
        $row = $stmtEd->fetch(PDO::FETCH_ASSOC);
        $editionNumero = $row ? (int)$row['numero'] : null;
    }

    // Classement filtré par édition (edition_id dans cp2i_textes = numéro)
    if ($editionNumero) {
        // Total textes soumis dans cette édition
        $stmtTotal = $db->prepare("SELECT COUNT(*) FROM cp2i_textes WHERE edition_id = ?");
        $stmtTotal->execute([$editionNumero]);
        $totalTextes = (int)$stmtTotal->fetchColumn();

        $stmt = $db->prepare("
            SELECT 
                u.id as user_id,
                u.nom, u.prenom,
                COUNT(e.id) as nb_evaluations,
                AVG(e.note_totale) as note_moyenne
            FROM cp2i_users u
            JOIN cp2i_textes t ON u.id = t.user_id AND t.edition_id = ?
            LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
            WHERE u.role = 'participant'
            GROUP BY u.id, u.nom, u.prenom
            ORDER BY AVG(e.note_totale) IS NULL ASC, AVG(e.note_totale) DESC, nb_evaluations DESC
        ");
        $stmt->execute([$editionNumero]);
    } else {
        $stmtTotal = $db->prepare("SELECT COUNT(*) FROM cp2i_textes");
        $stmtTotal->execute();
        $totalTextes = (int)$stmtTotal->fetchColumn();

        $stmt = $db->prepare("
            SELECT 
                u.id as user_id,
                u.nom, u.prenom,
                COUNT(e.id) as nb_evaluations,
                AVG(e.note_totale) as note_moyenne
            FROM cp2i_users u
            JOIN cp2i_textes t ON u.id = t.user_id
            LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
            WHERE u.role = 'participant'
            GROUP BY u.id, u.nom, u.prenom
            ORDER BY AVG(e.note_totale) IS NULL ASC, AVG(e.note_totale) DESC, nb_evaluations DESC
        ");
        $stmt->execute();
    }
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'participants' => $participants,
        'total_textes' => $totalTextes
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>