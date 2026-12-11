<?php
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

$fichier = __DIR__ . '/cp2i-manuscrit.php';

if (function_exists('opcache_invalidate')) {
    $out['opcache_invalidate'] = opcache_invalidate($fichier, true);
    $out['opcache_reset']      = opcache_reset();
    $out['message'] = 'Cache OPcache vidé. Réessayez de télécharger le manuscrit.';
} else {
    $out['message'] = 'OPcache non disponible sur ce serveur.';
}

// Vérifier le statut OPcache
if (function_exists('opcache_get_status')) {
    $status = opcache_get_status(false);
    $out['opcache_enabled']    = $status['opcache_enabled'] ?? false;
    $out['opcache_full']       = $status['cache_full'] ?? false;
    $out['cached_scripts']     = $status['opcache_statistics']['num_cached_scripts'] ?? 'N/A';
}

echo json_encode($out, JSON_PRETTY_PRINT);
?>
