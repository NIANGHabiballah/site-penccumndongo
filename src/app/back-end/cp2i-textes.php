<?php
require_once 'config.php';
setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        $user = verifyToken();
        submitText($input, $user);
        break;
        
    case 'GET':
        $user = verifyToken();
        $editionId = isset($_GET['edition_id']) ? (int)$_GET['edition_id'] : null;
        if ($user['role'] === 'participant') {
            getUserTexts($user['user_id'], $editionId);
        } else {
            getAllTexts($editionId);
        }
        break;
        
    case 'PUT':
        $user = verifyToken();
        if ($user['role'] === 'correcteur') {
            updateTextStatus($input);
        } elseif ($user['role'] === 'admin') {
            updateAdminText($input, $user);
        } else {
            updateParticipantText($input, $user);
        }
        break;
        
    case 'DELETE':
        $user = verifyToken();
        if ($user['role'] === 'participant') {
            deleteParticipantText($user);
        }
        break;
}

function submitText($data, $user) {
    $db = getDB();
    
    $titre = $data['titre'] ?? '';
    $contenu = $data['contenu'] ?? '';
    $langue = $data['langue'] ?? 'francais';
    $theme = $data['theme'] ?? '';
    
    if (!$titre || !$contenu) {
        http_response_code(400);
        echo json_encode(['error' => 'Titre et contenu requis']);
        return;
    }
    
    // Soumissions ouvertes - pas de limite
    
    // Vérifier le nombre de vers (max 40)
    $verses = explode("\n", trim($contenu));
    $verseCount = count(array_filter($verses, 'trim'));
    
    if ($verseCount > 40) {
        http_response_code(400);
        echo json_encode(['error' => 'Maximum 40 vers autorisés']);
        return;
    }
    
    // Debug: afficher les données reçues
    error_log("Theme reçu: " . $theme);
    
    // Récupérer l'édition active si non fournie
    // Pour les nouveaux textes, stocker le numéro de l'édition (ex: 4) pas l'id (ex: 2)
    $editionNumero = $data['edition_id'] ?? null;
    if (!$editionNumero) {
        $stmtEd = $db->prepare("SELECT numero FROM cp2i_editions WHERE is_active = TRUE LIMIT 1");
        $stmtEd->execute();
        $activeEd = $stmtEd->fetch(PDO::FETCH_ASSOC);
        $editionNumero = $activeEd ? (int)$activeEd['numero'] : 4;
    }
    $editionId = $editionNumero;

    $stmt = $db->prepare("INSERT INTO cp2i_textes (user_id, titre, contenu, langue, theme, nb_vers, statut, edition_id, created_at) VALUES (?, ?, ?, ?, ?, ?, 'en_attente', ?, NOW())");
    
    error_log("Valeurs: user_id={$user['user_id']}, titre=$titre, langue=$langue, theme=$theme, nb_vers=$verseCount, edition_id=$editionId");
    
    if ($stmt->execute([$user['user_id'], $titre, $contenu, $langue, $theme, $verseCount, $editionId])) {
        // Enregistrer la soumission dans l'historique
        logAction($user['user_id'], 'text_submission', "Soumission du texte: $titre");
        
        echo json_encode([
            'success' => true,
            'message' => 'Texte soumis avec succès',
            'id' => $db->lastInsertId()
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur lors de la soumission']);
    }
}

function getUserTexts($userId, $editionId = null) {
    $db = getDB();

    // Récupérer le numéro de l'édition active
    $stmtEd = $db->prepare("SELECT numero FROM cp2i_editions WHERE is_active = TRUE LIMIT 1");
    $stmtEd->execute();
    $activeEd = $stmtEd->fetch(PDO::FETCH_ASSOC);
    $activeEditionNum = $activeEd ? (int)$activeEd['numero'] : 4;

    // edition_id reçu = numéro directement (3 ou 4), pas l'id de la table
    $editionNumero = $editionId ? (int)$editionId : $activeEditionNum;

    // Les textes stockent le numéro (3 ou 4) dans edition_id, pas l'id de la table
    $stmt = $db->prepare("
        SELECT 
            t.id, t.titre, t.contenu, t.langue, t.theme, t.nb_vers, t.statut, t.note, t.commentaire, t.created_at, t.edition_id,
            e.is_active as edition_active,
            CASE 
                WHEN EXISTS(SELECT 1 FROM cp2i_affectations a WHERE a.texte_id = t.id) THEN 0
                ELSE 1
            END as peut_modifier
        FROM cp2i_textes t
        LEFT JOIN cp2i_editions e ON t.edition_id = e.numero
        WHERE t.user_id = ? AND t.edition_id = ?
        ORDER BY t.created_at DESC
    ");
    $stmt->execute([$userId, $editionNumero]);
    $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['textes' => $textes, 'edition_id' => $editionId]);
}

function getAllTexts($editionId = null) {
    $db = getDB();

    if ($editionId === null) {
        // Retourner tous les textes de toutes éditions (pour stats multi-éditions)
        $stmt = $db->prepare("
            SELECT t.id, t.user_id, t.titre, t.contenu, t.langue, t.theme, t.nb_vers, t.statut, t.note, t.commentaire, t.created_at, t.edition_id,
                   u.nom, u.prenom, u.email,
                   (SELECT COUNT(*) FROM cp2i_evaluations e WHERE e.texte_id = t.id) AS nb_evaluations
            FROM cp2i_textes t
            JOIN cp2i_users u ON t.user_id = u.id
            ORDER BY t.edition_id ASC, t.created_at DESC
        ");
        $stmt->execute();
    } else {
        $stmt = $db->prepare("
            SELECT t.id, t.user_id, t.titre, t.contenu, t.langue, t.theme, t.nb_vers, t.statut, t.note, t.commentaire, t.created_at, t.edition_id,
                   u.nom, u.prenom, u.email,
                   (SELECT COUNT(*) FROM cp2i_evaluations e WHERE e.texte_id = t.id) AS nb_evaluations
            FROM cp2i_textes t
            JOIN cp2i_users u ON t.user_id = u.id
            WHERE t.edition_id = ?
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([(int)$editionId]);
    }

    $textes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['textes' => $textes, 'edition_id' => $editionId]);
}

function updateTextStatus($data) {
    $db = getDB();
    
    $id = $data['id'] ?? 0;
    $statut = $data['statut'] ?? '';
    $note = $data['note'] ?? null;
    $commentaire = $data['commentaire'] ?? '';
    
    if (!$id || !$statut) {
        http_response_code(400);
        echo json_encode(['error' => 'ID et statut requis']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE cp2i_textes SET statut = ?, note = ?, commentaire = ?, updated_at = NOW() WHERE id = ?");
    
    if ($stmt->execute([$statut, $note, $commentaire, $id])) {
        echo json_encode(['success' => true, 'message' => 'Statut mis à jour']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur lors de la mise à jour']);
    }
}

function updateParticipantText($data, $user) {
    $db = getDB();
    
    $id = $data['id'] ?? 0;
    $titre = $data['titre'] ?? '';
    $contenu = $data['contenu'] ?? '';
    $langue = $data['langue'] ?? 'francais';
    $theme = $data['theme'] ?? '';
    
    if (!$id || !$titre || !$contenu) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Données incomplètes']);
        return;
    }
    
    // Vérifier que le texte appartient au participant
    $stmt = $db->prepare("SELECT id FROM cp2i_textes WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $user['user_id']]);
    
    if (!$stmt->fetch()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Accès refusé']);
        return;
    }
    
    // Vérifier le nombre de vers
    $verses = explode("\n", trim($contenu));
    $verseCount = count(array_filter($verses, 'trim'));
    
    if ($verseCount > 40) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Maximum 40 vers autorisés']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE cp2i_textes SET titre = ?, contenu = ?, langue = ?, theme = ?, nb_vers = ? WHERE id = ? AND user_id = ?");
    
    if ($stmt->execute([$titre, $contenu, $langue, $theme, $verseCount, $id, $user['user_id']])) {
        echo json_encode(['success' => true, 'message' => 'Texte modifié avec succès']);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Erreur lors de la modification']);
    }
}

function updateAdminText($data, $user) {
    $db = getDB();
    
    $id = $data['id'] ?? 0;
    $titre = $data['titre'] ?? '';
    $contenu = $data['contenu'] ?? '';
    $langue = $data['langue'] ?? 'francais';
    $theme = $data['theme'] ?? '';
    
    if (!$id || !$titre || !$contenu) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Données incomplètes']);
        return;
    }
    
    // Vérifier que le texte existe
    $stmt = $db->prepare("SELECT id FROM cp2i_textes WHERE id = ?");
    $stmt->execute([$id]);
    
    if (!$stmt->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Texte non trouvé']);
        return;
    }
    
    // Vérifier le nombre de vers
    $verses = explode("\n", trim($contenu));
    $verseCount = count(array_filter($verses, 'trim'));
    
    if ($verseCount > 40) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Maximum 40 vers autorisés']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE cp2i_textes SET titre = ?, contenu = ?, langue = ?, theme = ?, nb_vers = ? WHERE id = ?");
    
    if ($stmt->execute([$titre, $contenu, $langue, $theme, $verseCount, $id])) {
        // Enregistrer la modification dans l'historique
        logAction($user['user_id'], 'admin_text_edit', "Modification admin du texte ID: $id - $titre");
        
        echo json_encode(['success' => true, 'message' => 'Texte modifié avec succès']);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Erreur lors de la modification']);
    }
}

function deleteParticipantText($user) {
    $db = getDB();
    
    $texteId = $_GET['id'] ?? 0;
    
    if (!$texteId) {
        http_response_code(400);
        echo json_encode(['error' => 'ID du texte requis']);
        return;
    }
    
    // Vérifier que le texte appartient au participant et peut être supprimé
    $stmt = $db->prepare("SELECT id, statut FROM cp2i_textes WHERE id = ? AND user_id = ?");
    $stmt->execute([$texteId, $user['user_id']]);
    $texte = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$texte) {
        http_response_code(403);
        echo json_encode(['error' => 'Texte non trouvé ou accès refusé']);
        return;
    }
    
    // Vérifier si le texte peut être supprimé (pas encore évalué)
    if ($texte['statut'] === 'accepte' || $texte['statut'] === 'refuse') {
        http_response_code(400);
        echo json_encode(['error' => 'Ce texte a déjà été évalué et ne peut plus être supprimé']);
        return;
    }
    
    // Supprimer le texte
    $stmt = $db->prepare("DELETE FROM cp2i_textes WHERE id = ? AND user_id = ?");
    
    if ($stmt->execute([$texteId, $user['user_id']])) {
        // Enregistrer la suppression dans l'historique
        logAction($user['user_id'], 'text_deletion', "Suppression du texte ID: $texteId");
        
        echo json_encode(['success' => true, 'message' => 'Texte supprimé avec succès']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur lors de la suppression']);
    }
}
?>