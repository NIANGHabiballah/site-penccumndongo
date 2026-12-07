<?php
require_once 'config.php';
setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $user = verifyToken();
    $action = $_GET['action'] ?? 'messages';
    
    if ($user['role'] !== 'participant') {
        http_response_code(403);
        echo json_encode(['error' => 'Accès refusé']);
        exit;
    }
    
    switch ($action) {
        case 'messages':
            getParticipantMessages($user);
            break;
        case 'history':
            getParticipantHistory($user);
            break;
        case 'evaluations':
            getDetailedEvaluations($user);
            break;
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Action non reconnue']);
    }
}

function getParticipantMessages($user) {
    $db = getDB();

    $edition_id = isset($_GET['edition_id']) ? (int)$_GET['edition_id'] : null;
    $edition_filter = $edition_id ? ' AND m.edition_id = ' . $edition_id : '';

    $stmt = $db->prepare("
        SELECT m.*, mr.read_at,
               u.prenom as sender_prenom, u.nom as sender_nom
        FROM cp2i_messages m
        JOIN cp2i_message_recipients mr ON m.id = mr.message_id
        LEFT JOIN cp2i_users u ON m.sender_id = u.id
        WHERE mr.recipient_id = ?
        $edition_filter
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$user['user_id']]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['messages' => $messages]);
}

function getParticipantHistory($user) {
    $db = getDB();
    
    // Historique des actions du participant
    $history = [];
    
    // Inscription
    $stmt = $db->prepare("SELECT created_at FROM cp2i_users WHERE id = ?");
    $stmt->execute([$user['user_id']]);
    $inscription = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($inscription) {
        $history[] = [
            'action' => 'Inscription',
            'description' => 'Inscription au concours CP2i 2025',
            'created_at' => $inscription['created_at']
        ];
    }
    
    // Soumissions de textes
    $stmt = $db->prepare("SELECT titre, created_at FROM cp2i_textes WHERE user_id = ? ORDER BY created_at");
    $stmt->execute([$user['user_id']]);
    $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($textes as $texte) {
        $history[] = [
            'action' => 'Soumission de texte',
            'description' => "Soumission du poème '{$texte['titre']}'",
            'created_at' => $texte['created_at']
        ];
    }
    
    // Évaluations reçues
    $stmt = $db->prepare("
        SELECT t.titre,
               ROUND(AVG(e.note_totale), 2) as note,
               t.updated_at 
        FROM cp2i_textes t
        LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
        WHERE t.user_id = ?
        GROUP BY t.id, t.titre, t.updated_at
        HAVING note IS NOT NULL
        ORDER BY t.updated_at
    ");
    $stmt->execute([$user['user_id']]);
    $evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($evaluations as $eval) {
        $history[] = [
            'action' => 'Évaluation reçue',
            'description' => "Évaluation du poème '{$eval['titre']}' - Note: {$eval['note']}/20",
            'created_at' => $eval['updated_at']
        ];
    }
    
    // Trier par date
    usort($history, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    
    echo json_encode(['history' => $history]);
}

function getDetailedEvaluations($user) {
    $db = getDB();
    
    // Récupérer les textes du participant avec leurs évaluations
    $stmt = $db->prepare("
        SELECT t.id, t.titre, t.statut,
               ROUND(AVG(e.note_totale), 2) as note_moyenne
        FROM cp2i_textes t
        LEFT JOIN cp2i_evaluations e ON t.id = e.texte_id
        WHERE t.user_id = ?
        GROUP BY t.id, t.titre, t.statut
        ORDER BY t.created_at DESC
    ");
    $stmt->execute([$user['user_id']]);
    $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $evaluations = [];
    
    foreach ($textes as $texte) {
        // Récupérer les évaluations sans dépendre de cp2i_affectations
        // note_totale recalculée en SQL pour être toujours exacte
        $stmt = $db->prepare("
            SELECT 
                (COALESCE(e.pertinence,0) + COALESCE(e.coherence,0) + COALESCE(e.correction,0) + COALESCE(e.presentation,0)) AS note_totale,
                e.pertinence, e.coherence, e.correction, e.presentation,
                e.remarques, e.created_at,
                e.correcteur_id,
                ROW_NUMBER() OVER (ORDER BY e.created_at) as correcteur_numero
            FROM cp2i_evaluations e
            WHERE e.texte_id = ?
            ORDER BY e.created_at
        ");
        $stmt->execute([$texte['id']]);
        $correcteurs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $evaluations[] = [
            'id' => $texte['id'],
            'titre' => $texte['titre'],
            'statut' => $texte['statut'],
            'note_moyenne' => $texte['note_moyenne'],
            'correcteurs' => $correcteurs
        ];
    }
    
    echo json_encode(['evaluations' => $evaluations]);
}
?>