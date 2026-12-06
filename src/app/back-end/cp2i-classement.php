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

    $langue = isset($_GET['langue']) ? trim($_GET['langue']) : null;
    $theme  = isset($_GET['theme'])  ? trim($_GET['theme'])  : null;

    // Construction dynamique des filtres
    $whereExtra = '';
    $params = [];
    if ($editionNumero) {
        $whereExtra .= ' AND t.edition_id = ?';
        $params[] = $editionNumero;
    }
    if ($langue) {
        $whereExtra .= ' AND LOWER(t.langue) = LOWER(?)';
        $params[] = $langue;
    }
    if ($theme) {
        $whereExtra .= ' AND t.theme = ?';
        $params[] = $theme;
    }

    // Total participants dans ce groupe
    $sqlTotal = "SELECT COUNT(DISTINCT u.id)
        FROM cp2i_users u
        JOIN cp2i_textes t ON u.id = t.user_id
        WHERE u.role = 'participant'" . $whereExtra;
    $stmtTotal = $db->prepare($sqlTotal);
    $stmtTotal->execute($params);
    $totalParticipants = (int)$stmtTotal->fetchColumn();

    // Total textes (pour compatibilité)
    $sqlTotalTextes = "SELECT COUNT(*) FROM cp2i_textes t WHERE 1=1" . $whereExtra;
    $stmtTotalTextes = $db->prepare($sqlTotalTextes);
    $stmtTotalTextes->execute($params);
    $totalTextes = (int)$stmtTotalTextes->fetchColumn();

    $sql = "SELECT
                u.id as user_id,
                u.nom, u.prenom,
                COUNT(e.id) as nb_evaluations,
                AVG(e.note_totale) as note_moyenne
            FROM cp2i_users u
            JOIN cp2i_textes t ON u.id = t.user_id
            LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
            WHERE u.role = 'participant'" . $whereExtra . "
            GROUP BY u.id, u.nom, u.prenom
            ORDER BY AVG(e.note_totale) IS NULL ASC, AVG(e.note_totale) DESC, nb_evaluations DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'participants' => $participants,
        'total_textes' => $totalTextes,
        'total_participants' => $totalParticipants
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>