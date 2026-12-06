<?php
require_once 'config.php';
setCorsHeaders();

// Sécurité minimale : clé secrète dans l'URL
$secret = $_GET['secret'] ?? '';
if ($secret !== 'penccum2026recalcul') {
    http_response_code(403);
    echo json_encode(['error' => 'Accès refusé']);
    exit;
}

$db = getDB();

// Récupérer tous les textes qui ont au moins une évaluation
$stmt = $db->prepare("
    SELECT t.id, t.note as note_actuelle,
           AVG(e.note_totale) as note_moyenne_reelle,
           COUNT(e.id) as nb_evaluations
    FROM cp2i_textes t
    JOIN cp2i_evaluations e ON e.texte_id = t.id
    WHERE e.note_totale IS NOT NULL AND e.note_totale > 0
    GROUP BY t.id
");
$stmt->execute();
$textes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$updated = 0;
$details = [];

foreach ($textes as $texte) {
    $note_correcte = round((float)$texte['note_moyenne_reelle'], 2);
    $note_actuelle = round((float)$texte['note_actuelle'], 2);

    // Mettre à jour même si identique pour s'assurer de la cohérence
    $stmt = $db->prepare("UPDATE cp2i_textes SET note = ? WHERE id = ?");
    $stmt->execute([$note_correcte, $texte['id']]);
    $updated++;

    $details[] = [
        'texte_id'      => $texte['id'],
        'nb_evals'      => $texte['nb_evaluations'],
        'note_avant'    => $note_actuelle,
        'note_apres'    => $note_correcte,
        'corrige'       => $note_actuelle !== $note_correcte
    ];
}

echo json_encode([
    'success'       => true,
    'textes_traites'=> $updated,
    'details'       => $details,
    'message'       => "$updated textes recalculés avec la vraie moyenne des évaluations"
]);
?>
