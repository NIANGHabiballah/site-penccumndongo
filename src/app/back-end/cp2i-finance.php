<?php
require_once 'config.php';
setCorsHeaders();

$user = verifyToken();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès réservé aux administrateurs']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Auto-migration : créer les tables si elles n'existent pas
function ensureFinanceTables($db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS cp2i_finance_entrees (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            categorie ENUM('parrain','sponsor','soutien','coordination','autre') NOT NULL,
            libelle VARCHAR(255) NOT NULL,
            montant DECIMAL(12,0) NOT NULL DEFAULT 0,
            statut ENUM('promesse','encaisse','annule') NOT NULL DEFAULT 'promesse',
            date_entree DATE DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $db->exec("
        CREATE TABLE IF NOT EXISTS cp2i_finance_depenses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            edition_id INT NOT NULL,
            categorie ENUM('prestations','photo_video','trophees','restauration','impression','transport','logistique','prix_financiers','divers') NOT NULL,
            libelle VARCHAR(255) NOT NULL,
            montant_prevu DECIMAL(12,0) NOT NULL DEFAULT 0,
            montant_reel DECIMAL(12,0) DEFAULT NULL,
            statut ENUM('prevu','paye','annule') NOT NULL DEFAULT 'prevu',
            date_depense DATE DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

$db = getDB();
ensureFinanceTables($db);

switch ($method) {
    case 'GET':
        if ($action === 'dashboard') getDashboard($db);
        elseif ($action === 'entrees') getEntrees($db);
        elseif ($action === 'depenses') getDepenses($db);
        else echo json_encode(['error' => 'Action inconnue']);
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        if ($action === 'entree') saveEntree($db, $data, null);
        elseif ($action === 'depense') saveDepense($db, $data, null);
        else echo json_encode(['error' => 'Action inconnue']);
        break;

    case 'PUT':
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($_GET['id'] ?? 0);
        if ($action === 'entree') saveEntree($db, $data, $id);
        elseif ($action === 'depense') saveDepense($db, $data, $id);
        else echo json_encode(['error' => 'Action inconnue']);
        break;

    case 'DELETE':
        $id = (int)($_GET['id'] ?? 0);
        if ($action === 'entree') deleteRow($db, 'cp2i_finance_entrees', $id);
        elseif ($action === 'depense') deleteRow($db, 'cp2i_finance_depenses', $id);
        else echo json_encode(['error' => 'Action inconnue']);
        break;

    default:
        echo json_encode(['error' => 'Méthode non supportée']);
}

// ─── DASHBOARD ────────────────────────────────────────────────────────────────
function getDashboard($db) {
    $editionId = (int)($_GET['edition_id'] ?? 0);
    $where = $editionId ? 'WHERE edition_id = ?' : 'WHERE 1=1';
    $params = $editionId ? [$editionId] : [];

    // Entrées
    $stmt = $db->prepare("SELECT
        COALESCE(SUM(CASE WHEN statut='encaisse' THEN montant ELSE 0 END), 0) AS total_encaisse,
        COALESCE(SUM(CASE WHEN statut='promesse' THEN montant ELSE 0 END), 0) AS total_promesses,
        COALESCE(SUM(CASE WHEN statut='annule'   THEN montant ELSE 0 END), 0) AS total_annule_entrees,
        COALESCE(SUM(montant), 0) AS total_entrees_brut
        FROM cp2i_finance_entrees $where");
    $stmt->execute($params);
    $entreeStats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Dépenses
    $stmt = $db->prepare("SELECT
        COALESCE(SUM(montant_prevu), 0)                                                    AS budget_total,
        COALESCE(SUM(CASE WHEN statut='paye'   THEN COALESCE(montant_reel, montant_prevu) ELSE 0 END), 0) AS total_depense,
        COALESCE(SUM(CASE WHEN statut='prevu'  THEN montant_prevu ELSE 0 END), 0)          AS total_engage,
        COALESCE(SUM(CASE WHEN statut='annule' THEN montant_prevu ELSE 0 END), 0)          AS total_annule_depenses
        FROM cp2i_finance_depenses $where");
    $stmt->execute($params);
    $depenseStats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Entrées par catégorie
    $stmt = $db->prepare("SELECT categorie,
        SUM(CASE WHEN statut='encaisse' THEN montant ELSE 0 END) AS encaisse,
        SUM(CASE WHEN statut='promesse' THEN montant ELSE 0 END) AS promesse,
        COUNT(*) AS nb
        FROM cp2i_finance_entrees $where GROUP BY categorie ORDER BY encaisse DESC");
    $stmt->execute($params);
    $entreesParCategorie = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Dépenses par catégorie
    $stmt = $db->prepare("SELECT categorie,
        SUM(montant_prevu) AS prevu,
        SUM(CASE WHEN statut='paye' THEN COALESCE(montant_reel, montant_prevu) ELSE 0 END) AS reel,
        COUNT(*) AS nb
        FROM cp2i_finance_depenses $where GROUP BY categorie ORDER BY prevu DESC");
    $stmt->execute($params);
    $depensesParCategorie = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $encaisse    = (float)$entreeStats['total_encaisse'];
    $depense     = (float)$depenseStats['total_depense'];
    $promesses   = (float)$entreeStats['total_promesses'];
    $budget      = (float)$depenseStats['budget_total'];
    $disponible  = $encaisse - $depense;
    $creances    = $promesses; // argent promis mais pas encore encaissé

    echo json_encode([
        'success' => true,
        'kpis' => [
            'total_encaisse'  => $encaisse,
            'total_depense'   => $depense,
            'disponible'      => $disponible,
            'creances'        => $creances,
            'budget_prevu'    => $budget,
            'total_promesses' => $promesses,
            'ecart_budget'    => $budget - $depense,
            'taux_realisation'=> $budget > 0 ? round(($depense / $budget) * 100, 1) : 0,
        ],
        'entrees_par_categorie'  => $entreesParCategorie,
        'depenses_par_categorie' => $depensesParCategorie,
    ]);
}

// ─── ENTRÉES ──────────────────────────────────────────────────────────────────
function getEntrees($db) {
    $editionId = (int)($_GET['edition_id'] ?? 0);
    $where = $editionId ? 'WHERE edition_id = ?' : 'WHERE 1=1';
    $params = $editionId ? [$editionId] : [];
    $stmt = $db->prepare("SELECT * FROM cp2i_finance_entrees $where ORDER BY created_at DESC");
    $stmt->execute($params);
    echo json_encode(['success' => true, 'entrees' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function saveEntree($db, $data, $id) {
    $required = ['edition_id', 'categorie', 'libelle', 'montant', 'statut'];
    foreach ($required as $f) {
        if (!isset($data[$f])) { echo json_encode(['error' => "Champ manquant: $f"]); return; }
    }
    if ($id) {
        $stmt = $db->prepare("UPDATE cp2i_finance_entrees SET
            edition_id=?, categorie=?, libelle=?, montant=?, statut=?, date_entree=?, notes=?
            WHERE id=?");
        $stmt->execute([$data['edition_id'], $data['categorie'], $data['libelle'],
            $data['montant'], $data['statut'], $data['date_entree'] ?? null, $data['notes'] ?? null, $id]);
        echo json_encode(['success' => true, 'message' => 'Entrée mise à jour']);
    } else {
        $stmt = $db->prepare("INSERT INTO cp2i_finance_entrees
            (edition_id, categorie, libelle, montant, statut, date_entree, notes)
            VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$data['edition_id'], $data['categorie'], $data['libelle'],
            $data['montant'], $data['statut'], $data['date_entree'] ?? null, $data['notes'] ?? null]);
        echo json_encode(['success' => true, 'id' => $db->lastInsertId(), 'message' => 'Entrée créée']);
    }
}

// ─── DÉPENSES ─────────────────────────────────────────────────────────────────
function getDepenses($db) {
    $editionId = (int)($_GET['edition_id'] ?? 0);
    $where = $editionId ? 'WHERE edition_id = ?' : 'WHERE 1=1';
    $params = $editionId ? [$editionId] : [];
    $stmt = $db->prepare("SELECT * FROM cp2i_finance_depenses $where ORDER BY categorie, created_at DESC");
    $stmt->execute($params);
    echo json_encode(['success' => true, 'depenses' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
}

function saveDepense($db, $data, $id) {
    $required = ['edition_id', 'categorie', 'libelle', 'montant_prevu', 'statut'];
    foreach ($required as $f) {
        if (!isset($data[$f])) { echo json_encode(['error' => "Champ manquant: $f"]); return; }
    }
    if ($id) {
        $stmt = $db->prepare("UPDATE cp2i_finance_depenses SET
            edition_id=?, categorie=?, libelle=?, montant_prevu=?, montant_reel=?, statut=?, date_depense=?, notes=?
            WHERE id=?");
        $stmt->execute([$data['edition_id'], $data['categorie'], $data['libelle'],
            $data['montant_prevu'], $data['montant_reel'] ?? null, $data['statut'],
            $data['date_depense'] ?? null, $data['notes'] ?? null, $id]);
        echo json_encode(['success' => true, 'message' => 'Dépense mise à jour']);
    } else {
        $stmt = $db->prepare("INSERT INTO cp2i_finance_depenses
            (edition_id, categorie, libelle, montant_prevu, montant_reel, statut, date_depense, notes)
            VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$data['edition_id'], $data['categorie'], $data['libelle'],
            $data['montant_prevu'], $data['montant_reel'] ?? null, $data['statut'],
            $data['date_depense'] ?? null, $data['notes'] ?? null]);
        echo json_encode(['success' => true, 'id' => $db->lastInsertId(), 'message' => 'Dépense créée']);
    }
}

// ─── DELETE ───────────────────────────────────────────────────────────────────
function deleteRow($db, $table, $id) {
    if (!$id) { echo json_encode(['error' => 'ID manquant']); return; }
    $stmt = $db->prepare("DELETE FROM $table WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Supprimé']);
}
?>
