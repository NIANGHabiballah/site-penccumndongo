<?php
require_once 'config.php';
setCorsHeaders();

// Script de diagnostic — injection manuelle du token pour accès navigateur direct
// Le token peut être passé via ?token=xxx en GET (uniquement pour debug)
if (!empty($_GET['token'])) {
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $_GET['token'];
}

$user = verifyToken();
if (!$user || $user['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé — passez votre token via ?token=VOTRE_TOKEN']);
    exit;
}

$db = getDB();
$out = [];

// 1. Nombre total de textes par édition
$stmt = $db->query("SELECT edition_id, COUNT(*) as nb FROM cp2i_textes GROUP BY edition_id ORDER BY edition_id");
$out['textes_par_edition'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Participants par édition (via textes)
$stmt = $db->query("
    SELECT t.edition_id, COUNT(DISTINCT t.user_id) as nb_participants
    FROM cp2i_textes t
    JOIN cp2i_users u ON u.id = t.user_id
    WHERE u.role = 'participant'
    GROUP BY t.edition_id
    ORDER BY t.edition_id
");
$out['participants_par_edition_via_textes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Participants comptés par date d'inscription (méthode actuelle du dashboard)
$stmt = $db->query("
    SELECT
        COUNT(CASE WHEN created_at BETWEEN '2025-11-03' AND '2025-11-23' AND role='participant' THEN 1 END) as edition3,
        COUNT(CASE WHEN created_at BETWEEN '2026-11-02' AND '2026-11-25' AND role='participant' THEN 1 END) as edition4,
        COUNT(CASE WHEN role='participant' THEN 1 END) as tous
    FROM cp2i_users
");
$out['participants_par_date_inscription'] = $stmt->fetch(PDO::FETCH_ASSOC);

// 4. Plage réelle des dates d'inscription des participants ayant soumis un texte en edition 4
$stmt = $db->query("
    SELECT
        MIN(u.created_at) as premiere_inscription,
        MAX(u.created_at) as derniere_inscription,
        COUNT(DISTINCT u.id) as nb
    FROM cp2i_users u
    JOIN cp2i_textes t ON t.user_id = u.id
    WHERE t.edition_id = 4 AND u.role = 'participant'
");
$out['plage_inscriptions_edition4'] = $stmt->fetch(PDO::FETCH_ASSOC);

// 5. Correcteurs disponibles
$stmt = $db->query("SELECT COUNT(*) as nb FROM cp2i_users WHERE role = 'correcteur'");
$out['total_correcteurs'] = $stmt->fetchColumn();

// 6. Vérification : cp2i_editions existe-t-elle ?
$stmt = $db->query("SHOW TABLES LIKE 'cp2i_editions'");
$out['table_editions_existe'] = ($stmt->rowCount() > 0);

// 7. Contenu de cp2i_editions si elle existe
if ($out['table_editions_existe']) {
    $stmt = $db->query("SELECT * FROM cp2i_editions ORDER BY id");
    $out['editions'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

header('Content-Type: application/json');
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
