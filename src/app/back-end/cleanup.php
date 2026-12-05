<?php
$fichiers = [
    'audit-doublons.php',
    'verif-notes-doublons.php',
    'diag-evaluations.php',
    'recalcul-notes.php',
    'analyse-evals-doublons.php',
    'fusion-doublons.php',
];

$rapport = [];
foreach ($fichiers as $f) {
    $chemin = __DIR__ . '/' . $f;
    if (file_exists($chemin)) {
        unlink($chemin) ? $rapport[$f] = 'supprimé' : $rapport[$f] = 'erreur suppression';
    } else {
        $rapport[$f] = 'introuvable';
    }
}

// Se supprimer lui-même
unlink(__FILE__);

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['succes' => true, 'rapport' => $rapport], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>
