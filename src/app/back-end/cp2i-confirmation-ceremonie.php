<?php
// ─── CORS ────────────────────────────────────────────────────────────────────
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['http://localhost:4200', 'https://penccumndongo.com', 'http://penccumndongo.com'];
if (in_array($origin, $allowed)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header("Access-Control-Allow-Origin: *");
}
header('Content-Type: application/json; charset=utf-8');
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

// ─── CONNEXION DB ─────────────────────────────────────────────────────────────
try {
    $pdo = new PDO(
        'mysql:host=localhost;dbname=u122559880_form_contact;charset=utf8mb4',
        'u122559880_root',
        'Tafsir#27',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données.']);
    exit;
}

// ─── CRÉATION TABLE (auto) ────────────────────────────────────────────────────
$pdo->exec("
    CREATE TABLE IF NOT EXISTS cp2i_confirmations_ceremonie (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        edition_id      INT          NOT NULL DEFAULT 4,
        nom             VARCHAR(100) NOT NULL,
        prenom          VARCHAR(100) NOT NULL,
        email           VARCHAR(255) NOT NULL,
        telephone       VARCHAR(30)  NOT NULL,
        whatsapp        VARCHAR(30)  NULL,
        present         TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=présent, 0=représenté',
        representant_nom    VARCHAR(200) NULL COMMENT 'Nom complet du représentant si absent',
        representant_tel    VARCHAR(30)  NULL,
        mode_reception  ENUM('physique','email','whatsapp') NOT NULL DEFAULT 'physique',
        commentaire     TEXT         NULL,
        ip_address      VARCHAR(45)  NULL,
        created_at      DATETIME     DEFAULT CURRENT_TIMESTAMP,
        updated_at      DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_email_edition (email, edition_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$ADMIN_KEY = 'CP2iCeremonie2026';

// ════════════════════════════════════════════════════════════════════════════
// POST ?action=confirmer — Soumettre une confirmation
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'POST' && $action === 'confirmer') {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    $nom             = trim($data['nom']             ?? '');
    $prenom          = trim($data['prenom']          ?? '');
    $email           = strtolower(trim($data['email'] ?? ''));
    $telephone       = trim($data['telephone']       ?? '');
    $whatsapp        = trim($data['whatsapp']        ?? '');
    $present         = isset($data['present']) ? (int)(bool)$data['present'] : 1;
    $representant_nom = trim($data['representant_nom'] ?? '');
    $representant_tel = trim($data['representant_tel'] ?? '');
    $mode_reception  = in_array($data['mode_reception'] ?? '', ['physique', 'email', 'whatsapp'])
                       ? $data['mode_reception'] : 'physique';
    $commentaire     = trim($data['commentaire'] ?? '');
    $ip              = $_SERVER['REMOTE_ADDR'] ?? null;

    // ── Validations ──
    if (!$nom || !$prenom) {
        echo json_encode(['success' => false, 'message' => 'Le nom et le prénom sont requis.']);
        exit;
    }
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Adresse email invalide.']);
        exit;
    }
    if (!$telephone) {
        echo json_encode(['success' => false, 'message' => 'Le numéro de téléphone est requis.']);
        exit;
    }
    if (!$present && !$representant_nom) {
        echo json_encode(['success' => false, 'message' => 'Le nom du représentant est requis si vous ne pouvez pas vous déplacer.']);
        exit;
    }

    // ── Vérifier que cet email appartient à un participant de l'édition 4 ──
    $check = $pdo->prepare("
        SELECT u.id FROM cp2i_users u
        JOIN cp2i_textes t ON t.user_id = u.id
        WHERE LOWER(TRIM(u.email)) = LOWER(?) AND t.edition_id = 4
        LIMIT 1
    ");
    $check->execute([$email]);
    if (!$check->fetch()) {
        echo json_encode([
            'success' => false,
            'message' => "Votre adresse email ne correspond pas à un participant de la 4e édition du CP2i. Vérifiez l'adresse utilisée lors de votre inscription."
        ]);
        exit;
    }

    // ── Vérifier doublon ──
    $dup = $pdo->prepare("SELECT id, present FROM cp2i_confirmations_ceremonie WHERE LOWER(email) = LOWER(?) AND edition_id = 4");
    $dup->execute([$email]);
    $existing = $dup->fetch();
    if ($existing) {
        echo json_encode([
            'success'   => false,
            'duplicate' => true,
            'message'   => "Vous avez déjà soumis une confirmation. Utilisez le formulaire de modification si vous souhaitez mettre à jour votre réponse."
        ]);
        exit;
    }

    // ── INSERT ──
    $stmt = $pdo->prepare("
        INSERT INTO cp2i_confirmations_ceremonie
            (edition_id, nom, prenom, email, telephone, whatsapp, present,
             representant_nom, representant_tel, mode_reception, commentaire, ip_address)
        VALUES (4, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $nom, $prenom, $email, $telephone,
        $whatsapp ?: null,
        $present,
        $present ? null : ($representant_nom ?: null),
        $present ? null : ($representant_tel ?: null),
        $mode_reception,
        $commentaire ?: null,
        $ip
    ]);

    $nomComplet = $prenom . ' ' . strtoupper($nom);
    if ($present) {
        $msg = "Merci $nomComplet ! Votre présence à la cérémonie du dimanche 27 décembre 2026 à 09h00 à la Maison de l'Île de Saint-Louis est bien enregistrée. Votre attestation de participation vous sera remise sur place.";
    } else {
        $msg = "Merci $nomComplet ! Votre confirmation a été enregistrée. Votre attestation de participation vous sera transmise par $mode_reception.";
    }

    echo json_encode(['success' => true, 'message' => $msg]);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// PUT ?action=modifier — Modifier une confirmation existante
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'PUT' && $action === 'modifier') {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    $email           = strtolower(trim($data['email'] ?? ''));
    $present         = isset($data['present']) ? (int)(bool)$data['present'] : 1;
    $representant_nom = trim($data['representant_nom'] ?? '');
    $representant_tel = trim($data['representant_tel'] ?? '');
    $mode_reception  = in_array($data['mode_reception'] ?? '', ['physique', 'email', 'whatsapp'])
                       ? $data['mode_reception'] : 'physique';
    $commentaire     = trim($data['commentaire'] ?? '');

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Email invalide.']);
        exit;
    }
    if (!$present && !$representant_nom) {
        echo json_encode(['success' => false, 'message' => 'Le nom du représentant est requis.']);
        exit;
    }

    $stmt = $pdo->prepare("
        UPDATE cp2i_confirmations_ceremonie
        SET present = ?, representant_nom = ?, representant_tel = ?,
            mode_reception = ?, commentaire = ?, updated_at = NOW()
        WHERE LOWER(email) = LOWER(?) AND edition_id = 4
    ");
    $stmt->execute([
        $present,
        $present ? null : ($representant_nom ?: null),
        $present ? null : ($representant_tel ?: null),
        $mode_reception,
        $commentaire ?: null,
        $email
    ]);

    if ($stmt->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Aucune confirmation trouvée pour cet email.']);
        exit;
    }

    echo json_encode(['success' => true, 'message' => 'Votre confirmation a bien été mise à jour.']);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// GET ?action=check&email=xxx — Vérifier si déjà confirmé (par l'utilisateur)
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'GET' && $action === 'check') {
    $email = strtolower(trim($_GET['email'] ?? ''));
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['found' => false, 'valid_participant' => false]);
        exit;
    }

    // Vérifier que cet email appartient à un participant de l'édition 4
    $check = $pdo->prepare("
        SELECT u.id, u.nom, u.prenom, u.telephone, u.whatsapp
        FROM cp2i_users u
        JOIN cp2i_textes t ON t.user_id = u.id
        WHERE LOWER(TRIM(u.email)) = LOWER(?) AND t.edition_id = 4
        LIMIT 1
    ");
    $check->execute([$email]);
    $participant = $check->fetch();

    if (!$participant) {
        echo json_encode([
            'found'             => false,
            'valid_participant' => false,
            'message'           => "Cette adresse email ne correspond à aucun participant de la 4e édition du CP2i. Vérifiez l'adresse utilisée lors de votre inscription."
        ]);
        exit;
    }

    // Vérifier si déjà confirmé
    $stmt = $pdo->prepare("SELECT id, present, representant_nom, representant_tel, mode_reception, commentaire FROM cp2i_confirmations_ceremonie WHERE LOWER(email) = LOWER(?) AND edition_id = 4");
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    echo json_encode([
        'found'             => (bool)$row,
        'valid_participant' => true,
        'participant'       => [
            'nom'       => $participant['nom'],
            'prenom'    => $participant['prenom'],
            'telephone' => $participant['telephone'] ?? '',
            'whatsapp'  => $participant['whatsapp']  ?? '',
        ],
        'data' => $row ?: null
    ]);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// GET ?action=stats&admin_key=xxx — Statistiques pour l'admin
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'GET' && $action === 'stats') {
    if (($_GET['admin_key'] ?? '') !== $ADMIN_KEY) {
        http_response_code(403);
        echo json_encode(['error' => 'Accès refusé']);
        exit;
    }

    $total      = (int)$pdo->query("SELECT COUNT(*) FROM cp2i_confirmations_ceremonie WHERE edition_id = 4")->fetchColumn();
    $presents   = (int)$pdo->query("SELECT COUNT(*) FROM cp2i_confirmations_ceremonie WHERE edition_id = 4 AND present = 1")->fetchColumn();
    $absents    = (int)$pdo->query("SELECT COUNT(*) FROM cp2i_confirmations_ceremonie WHERE edition_id = 4 AND present = 0")->fetchColumn();

    $modes = $pdo->query("
        SELECT mode_reception, COUNT(*) as nb
        FROM cp2i_confirmations_ceremonie
        WHERE edition_id = 4
        GROUP BY mode_reception
    ")->fetchAll();

    $totalParticipants = (int)$pdo->query("
        SELECT COUNT(DISTINCT u.id) FROM cp2i_users u
        JOIN cp2i_textes t ON t.user_id = u.id
        WHERE t.edition_id = 4
    ")->fetchColumn();

    echo json_encode([
        'success'           => true,
        'total_participants' => $totalParticipants,
        'total_confirmations' => $total,
        'presents'          => $presents,
        'absents'           => $absents,
        'non_confirmes'     => $totalParticipants - $total,
        'modes_reception'   => $modes
    ]);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// GET ?action=liste&admin_key=xxx — Liste complète pour l'admin
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'GET' && $action === 'liste') {
    if (($_GET['admin_key'] ?? '') !== $ADMIN_KEY) {
        http_response_code(403);
        echo json_encode(['error' => 'Accès refusé']);
        exit;
    }

    $filtre  = $_GET['filtre']  ?? 'tous'; // tous | presents | absents
    $search  = '%' . trim($_GET['search'] ?? '') . '%';

    $where   = "WHERE edition_id = 4";
    $params  = [];
    if ($filtre === 'presents') { $where .= " AND present = 1"; }
    if ($filtre === 'absents')  { $where .= " AND present = 0"; }
    if (trim($_GET['search'] ?? '')) {
        $where .= " AND (nom LIKE ? OR prenom LIKE ? OR email LIKE ?)";
        $params[] = $search; $params[] = $search; $params[] = $search;
    }

    $stmt = $pdo->prepare("
        SELECT id, nom, prenom, email, telephone, whatsapp,
               present, representant_nom, representant_tel,
               mode_reception, commentaire, created_at
        FROM cp2i_confirmations_ceremonie
        $where
        ORDER BY present DESC, nom ASC, prenom ASC
    ");
    $stmt->execute($params);
    $liste = $stmt->fetchAll();

    echo json_encode(['success' => true, 'confirmations' => $liste, 'total' => count($liste)]);
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// DELETE ?admin_key=xxx&id=X — Suppression admin
// ════════════════════════════════════════════════════════════════════════════
if ($method === 'DELETE') {
    if (($_GET['admin_key'] ?? '') !== $ADMIN_KEY) {
        http_response_code(403);
        echo json_encode(['error' => 'Accès refusé']);
        exit;
    }
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) { echo json_encode(['success' => false, 'message' => 'ID invalide']); exit; }
    $pdo->prepare("DELETE FROM cp2i_confirmations_ceremonie WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Action inconnue.']);
