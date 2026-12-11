<?php
// Diagnostic cp2i-manuscrit.php — accessible via ?token=TON_TOKEN
require_once 'config.php';
if (!empty($_GET['token'])) {
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $_GET['token'];
}
$user = verifyToken();
if (!$user || $user['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé']);
    exit;
}

header('Content-Type: application/json');
$out = [];

// 1. Chemin réel du fichier sur le serveur
$fichier = __DIR__ . '/cp2i-manuscrit.php';
$out['chemin'] = $fichier;
$out['existe'] = file_exists($fichier);

if (!$out['existe']) {
    echo json_encode($out, JSON_PRETTY_PRINT);
    exit;
}

// 2. Taille et nombre de lignes
$contenu = file_get_contents($fichier);
$out['taille_octets'] = strlen($contenu);
$out['nb_lignes'] = substr_count($contenu, "\n");

// 3. Compter les balises PHP ouvrantes et fermantes
$out['nb_ouvertures_php'] = substr_count($contenu, '<?php');
$out['nb_fermetures_php'] = substr_count($contenu, '?>');

// 4. Vérifier la présence des constantes clés
$out['CP2I_VERS_TITRE_present']    = (strpos($contenu, "define('CP2I_VERS_TITRE'") !== false || strpos($contenu, 'define("CP2I_VERS_TITRE"') !== false);
$out['CP2I_ISBN_present']          = (strpos($contenu, 'CP2I_ISBN_LIGNE') !== false);
$out['CP2I_DEPOT_present']         = (strpos($contenu, 'CP2I_DEPOT_LEGAL_LIGNE') !== false);

// 5. Afficher les 20 premières et 20 dernières lignes
$lignes = explode("\n", $contenu);
$out['premieres_lignes'] = array_slice($lignes, 0, 20);
$out['dernieres_lignes'] = array_slice($lignes, -20);

// 6. Chercher où CP2I_VERS_TITRE est défini (numéro de ligne)
foreach ($lignes as $i => $ligne) {
    if (strpos($ligne, 'CP2I_VERS_TITRE') !== false) {
        $out['lignes_CP2I_VERS_TITRE'][] = ['ligne' => $i + 1, 'contenu' => trim($ligne)];
    }
}

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
