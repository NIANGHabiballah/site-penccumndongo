<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

require_once 'config.php';
setCorsHeaders();

$user = verifyToken();
if (!$user || $user['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé']);
    exit;
}

$edition_id = isset($_GET['edition_id']) ? (int)$_GET['edition_id'] : null;
$ef     = $edition_id ? 'WHERE edition_id = ' . $edition_id : '';
$ef_and = $edition_id ? 'AND t.edition_id = ' . $edition_id : '';

try {
    $db = getDB();

    // Statistiques générales
    $stmt = $db->prepare("
        SELECT
            COUNT(*) as total_textes,
            SUM(CASE WHEN statut = 'accepte' THEN 1 ELSE 0 END) as textes_acceptes,
            SUM(CASE WHEN statut = 'refuse'  THEN 1 ELSE 0 END) as textes_refuses,
            SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END) as textes_en_attente,
            AVG(CASE WHEN note IS NOT NULL AND note > 0 THEN note ELSE NULL END) as note_moyenne
        FROM cp2i_textes $ef
    ");
    $stmt->execute();
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Statistiques d'affectation
    $stmt = $db->prepare("
        SELECT
            (SELECT COUNT(*) FROM cp2i_affectations a JOIN cp2i_textes t ON a.texte_id = t.id WHERE 1=1 $ef_and) as total_affectations,
            (SELECT COUNT(*) FROM cp2i_affectations a JOIN cp2i_textes t ON a.texte_id = t.id WHERE t.statut IN ('accepte','refuse') $ef_and) as affectations_terminees,
            (SELECT COUNT(*) FROM cp2i_affectations a JOIN cp2i_textes t ON a.texte_id = t.id WHERE t.statut = 'en_attente' $ef_and) as affectations_restantes
    ");
    $stmt->execute();
    $affectation_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats = array_merge($stats, $affectation_stats);

    // Stats par correcteur (Assignés / Terminés / En attente)
    $ed_join_aff  = $edition_id
        ? 'INNER JOIN cp2i_textes t ON a.texte_id = t.id AND t.edition_id = ' . $edition_id
        : 'INNER JOIN cp2i_textes t ON a.texte_id = t.id';
    $ed_join_eval = $edition_id
        ? 'INNER JOIN cp2i_textes t ON e.texte_id = t.id AND t.edition_id = ' . $edition_id
        : 'INNER JOIN cp2i_textes t ON e.texte_id = t.id';

    $stmt = $db->prepare("SELECT id, prenom, nom, email FROM cp2i_users WHERE role = 'correcteur' ORDER BY nom");
    $stmt->execute();
    $correcteurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $correcteurs_stats = [];
    foreach ($correcteurs as $c) {
        $stmt = $db->prepare("SELECT COUNT(DISTINCT a.texte_id) FROM cp2i_affectations a $ed_join_aff WHERE a.corrector_id = ?");
        $stmt->execute([$c['id']]);
        $assignes = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT COUNT(DISTINCT e.texte_id)
            FROM cp2i_evaluations e
            $ed_join_eval
            INNER JOIN cp2i_affectations a ON e.texte_id = a.texte_id AND a.corrector_id = e.correcteur_id
            WHERE e.correcteur_id = ?
        ");
        $stmt->execute([$c['id']]);
        $corriges = (int)$stmt->fetchColumn();

        $correcteurs_stats[] = [
            'id'                     => $c['id'],
            'correcteur_nom_complet' => $c['prenom'] . ' ' . $c['nom'],
            'correcteur_email'       => $c['email'],
            'textes_assignes'        => $assignes,
            'textes_corriges'        => $corriges,
            'textes_restants'        => $assignes - $corriges
        ];
    }

    echo json_encode([
        'success'           => true,
        'stats'             => $stats,
        'correcteurs_stats' => $correcteurs_stats
    ]);

} catch (Exception $e) {
    error_log('Erreur admin stats: ' . $e->getMessage());
    echo json_encode([
        'success'           => true,
        'stats'             => [
            'total_textes' => 0, 'textes_acceptes' => 0, 'textes_refuses' => 0,
            'textes_en_attente' => 0, 'note_moyenne' => null,
            'total_affectations' => 0, 'affectations_terminees' => 0, 'affectations_restantes' => 0
        ],
        'correcteurs_stats' => []
    ]);
}
?>
