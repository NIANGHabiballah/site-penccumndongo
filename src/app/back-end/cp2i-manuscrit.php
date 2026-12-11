<?php

require_once 'config.php';

// CORS manuel (ne pas appeler setCorsHeaders qui force application/json)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = ['http://localhost:4200', 'https://penccumndongo.com', 'http://penccumndongo.com'];
if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header("Access-Control-Allow-Origin: *");
}
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Credentials: true");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'preview';
    $user = verifyToken();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Accès refusé']);
        exit;
    }
    if ($action === 'preview') {
        getManuscritPreview();
    } elseif ($action === 'generate') {
        generateManuscritWord();
    }
}

// ─── MENTIONS OFFICIELLES (à reproduire EXACTEMENT, ne pas reformuler) ──────────
// ISBN : lu sur le code-barres fourni (9782494714489).
// Dépôt légal : le texte exact n'a pas encore été fourni. Remplacer UNIQUEMENT la
// valeur ci-dessous par le texte exact du document officiel. Utilisé sur la page
// de copyright et au colophon.
define('CP2I_ISBN_LIGNE',        'ISBN : 978-2-494714-48-9');
define('CP2I_DEPOT_LEGAL_LIGNE', 'Dépôt légal : [texte exact à renseigner]');

function getMembreJury4eEdition() {
    $db = getDB();
    // Les correcteurs de l'édition 4 : via cp2i_affectations(texte_id, corrector_id)
    $stmt = $db->prepare("
        SELECT DISTINCT u.nom, u.prenom
        FROM cp2i_users u
        JOIN cp2i_affectations a ON a.corrector_id = u.id
        JOIN cp2i_textes t ON t.id = a.texte_id
        WHERE t.edition_id = 4
          AND u.role = 'correcteur'
        ORDER BY u.nom ASC, u.prenom ASC
    ");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getTextes4eEdition() {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT t.id, t.titre, t.contenu, t.langue, t.theme, t.statut,
               u.nom, u.prenom, u.ville
        FROM cp2i_textes t
        JOIN cp2i_users u ON t.user_id = u.id
        WHERE t.edition_id = 4
          AND NOT (UPPER(TRIM(u.prenom)) = 'USER' AND UPPER(TRIM(u.nom)) = 'TEST')
        ORDER BY t.theme ASC, u.nom ASC, u.prenom ASC
    ");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getThemeLabel($theme) {
    $themes = [
        'mots_silence'      => "Les mots du silence",
        'taaru_senegal'     => "La beauté du Sénégal",
        'flicage_couple'    => "Le flicage au sein du couple",
        'pression_sociale'  => "Pression sociale et influence ruineuse",
        'emprise_ecrans'    => "Sous l'emprise des écrans",
    ];
    return $themes[$theme] ?? ucfirst(str_replace('_', ' ', $theme));
}

/**
 * Nom de famille (clé de tri) = dernier mot du champ nom,
 * en ignorant un surnom final entre parenthèses.
 * ex. "AHMED TIDIANY DIENG" -> "DIENG", "JUNIOR CISSOKHO" -> "CISSOKHO",
 *     "Diouf (EHD)" -> "DIOUF" (l'affichage, lui, ne change pas)
 */
function nomFamille($nom) {
    $parts = preg_split('/\s+/', trim($nom));
    while (count($parts) > 1 && preg_match('/^\(.*\)$/u', end($parts))) {
        array_pop($parts);
    }
    return strtoupper(count($parts) ? end($parts) : '');
}

/**
 * Affichage auteur : Prénom + prénoms composés en casse normale + NOM DE FAMILLE en majuscules
 * ex. prenom="Serigne", nom="MOUSTAPHA MBENGUE"   -> "Serigne Moustapha MBENGUE"
 *     prenom="Zakaria", nom="MALEME NDAO"          -> "Zakaria Maleme NDAO"
 *     prenom="Emmanuel", nom="N. SADIO"            -> "Emmanuel N. SADIO"
 *     prenom="Aïda", nom="DIOP"                    -> "Aïda DIOP"
 */
function formatAuteurRecueil($prenom, $nom) {
    $tokens = preg_split('/\s+/', trim($nom));
    if (empty($tokens) || $tokens === ['']) {
        return trim($prenom);
    }
    $famille = strtoupper(array_pop($tokens));
    foreach ($tokens as &$t) {
        $t = mb_convert_case($t, MB_CASE_TITLE, 'UTF-8');
    }
    unset($t);
    $prenomNorm = mb_convert_case(trim($prenom), MB_CASE_TITLE, 'UTF-8');
    $parts = array_filter(array_merge([$prenomNorm], $tokens, [$famille]));
    return implode(' ', $parts);
}

function groupByTheme($textes) {
    // Ordre des chapitres voulu (emprise_ecrans exclu car vide en édition 4)
    $ordreChapitres = ['flicage_couple', 'mots_silence', 'pression_sociale', 'taaru_senegal'];

    $grouped = [];
    foreach ($textes as $t) {
        $theme = $t['theme'] ?: 'non_specifie';
        if (!in_array($theme, $ordreChapitres)) continue;
        $grouped[$theme][] = $t;
    }
    foreach ($grouped as &$group) {
        usort($group, function($a, $b) {
            $cmp = strcasecmp(nomFamille($a['nom']), nomFamille($b['nom']));
            if ($cmp !== 0) return $cmp;
            $cmp = strcasecmp($a['prenom'], $b['prenom']);
            if ($cmp !== 0) return $cmp;
            return strcasecmp($a['nom'], $b['nom']);
        });
    }
    unset($group);
    $ordered = [];
    foreach ($ordreChapitres as $key) {
        if (isset($grouped[$key])) {
            $ordered[$key] = $grouped[$key];
        }
    }
    return $ordered;
}

function getManuscritPreview() {
    header('Content-Type: application/json');
    $textes = getTextes4eEdition();
    $grouped = groupByTheme($textes);

    $summary = [];
    $totalTextes = 0;
    foreach ($grouped as $theme => $items) {
        $summary[] = [
            'theme'  => $theme,
            'label'  => getThemeLabel($theme),
            'count'  => count($items),
            'auteurs'=> array_map(fn($t) => formatAuteurRecueil($t['prenom'], $t['nom']), $items)
        ];
        $totalTextes += count($items);
    }

    echo json_encode([
        'success'      => true,
        'total_textes' => $totalTextes,
        'themes'       => $summary,
        'titre_recueil'=> 'LES MOTS DU SILENCE',
        'sous_titre'   => 'Quand la plume défie l\'algorithme',
        'edition'      => '4e Édition CP2i — 2026'
    ]);
}

function generateManuscritWord() {
    $textes = getTextes4eEdition();
    $grouped = groupByTheme($textes);

    $rtf = generateRTF($grouped);

    header('Content-Type: application/rtf');
    header('Content-Disposition: attachment; filename="Manuscrit_Les_Mots_du_Silence_CP2i_4e_Edition.rtf"');
    header('Content-Length: ' . strlen($rtf));
    header('Cache-Control: no-cache');
    echo $rtf;
    exit;
}

function rtfEscape($text) {
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);

    $chars = [
        'à'=>'\\\'e0','â'=>'\\\'e2','ä'=>'\\\'e4',
        'é'=>'\\\'e9','è'=>'\\\'e8','ê'=>'\\\'ea','ë'=>'\\\'eb',
        'î'=>'\\\'ee','ï'=>'\\\'ef',
        'ô'=>'\\\'f4','ö'=>'\\\'f6',
        'ù'=>'\\\'f9','û'=>'\\\'fb','ü'=>'\\\'fc',
        'ç'=>'\\\'e7','ñ'=>'\\\'f1',
        'À'=>'\\\'c0','Â'=>'\\\'c2',
        'É'=>'\\\'c9','È'=>'\\\'c8','Ê'=>'\\\'ca',
        'Î'=>'\\\'ce','Ï'=>'\\\'cf',
        'Ô'=>'\\\'d4',
        'Ù'=>'\\\'d9','Û'=>'\\\'db',
        'Ç'=>'\\\'c7',
        '«'=>'\\\'ab','»'=>'\\\'bb',
        '\u2019'=>'\\\'92',
        '\u2018'=>'\\\'91',
        '\u201c'=>'\\\'93',
        '\u201d'=>'\\\'94',
        '\u2013'=>'\\\'96',
        '\u2014'=>'\\\'97',
        '…'=>'\\\'85',
        '·'=>'\\\'b7',
        '•'=>'\\\'95',
    ];

    $result = '';
    $len = mb_strlen($text, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $char = mb_substr($text, $i, 1, 'UTF-8');
        $ord = mb_ord($char, 'UTF-8');
        if ($ord < 128) {
            $result .= $char;
        } elseif (isset($chars[$char])) {
            $result .= $chars[$char];
        } elseif ($ord <= 255) {
            $result .= "\\'" . sprintf('%02x', $ord);
        } else {
            $result .= "\\u" . $ord . "?";
        }
    }
    return $result;
}

function rtfParagraph($text, $bold = false, $italic = false, $fontSize = 24, $align = 'left', $spaceAfter = 120, $rtl = false) {
    $alignCode = ['left'=>'\\ql','center'=>'\\qc','right'=>'\\qr','justify'=>'\\qj'];
    $al = $alignCode[$align] ?? '\\ql';
    $rtlCode = $rtl ? '\\rtlpar\\rtlch ' : '';
    $b    = $bold   ? '\\b '  : '';
    $i    = $italic ? '\\i '  : '';
    $bEnd = $bold   ? '\\b0 ' : '';
    $iEnd = $italic ? '\\i0 ' : '';
    $fs = "\\fs" . ($fontSize * 2);
    $sa = "\\sa" . $spaceAfter;
    return "{\\pard $al $rtlCode $sa $fs $b$i " . rtfEscape($text) . "$bEnd$iEnd\\par}\n";
}

function rtfPageBreak() {
    return "{\\pard\\pagebb\\par}\n";
}

function rtfSectionTitle($text) {
    $escaped = rtfEscape(strtoupper($text));
    return
        "{\\pard\\qc\\sb480\\sa120\\fs40\\b\\cf2 " . $escaped . "\\b0\\par}\n" .
        "{\\pard\\qc\\sa240\\fs20\\cf2 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
}

// ─── OUTILS RTF ────────────────────────────────────────────────────────────────

function rtfIsArabic($s) {
    return (bool) preg_match('/\p{Arabic}/u', (string) $s);
}

function rtfRunText($text, $fs) {
    $e = rtfEscape($text);
    if (rtfIsArabic($text)) {
        return '{\\rtlch\\af0\\afs' . $fs . '\\fs' . $fs . ' ' . $e . '}';
    }
    return $e;
}

function rtfTocLine($texte) {
    $auteur = formatAuteurRecueil($texte['prenom'], $texte['nom']);
    return "{\\pard\\plain\\f0\\ql\\li360\\fi-360\\tqr\\tldot\\tx8306\\sl276\\slmult1\\sa30\\fs28 "
        . rtfEscape($auteur . ' : ') . rtfRunText($texte['titre'], 28)
        . "\\tab {\\field\\flddirty{\\*\\fldinst{ PAGEREF poem_" . (int) $texte['id'] . " \\\\h }}{\\fldrslt 0}}\\par}\n";
}

function rtfHeaderFooter($chapitre, $avecEnTete = true) {
    if ($avecEnTete) {
        // Même en-tête sur toutes les pages : "Chapitre N : titre du chapitre"
        $h  = "{\\headerl\\pard\\plain\\f0\\qc\\i\\fs22\\cf3 " . rtfEscape($chapitre) . "\\par}";
        $h .= "{\\headerr\\pard\\plain\\f0\\qc\\i\\fs22\\cf3 " . rtfEscape($chapitre) . "\\par}";
    } else {
        $h  = "{\\headerl\\pard\\plain\\par}{\\headerr\\pard\\plain\\par}";
    }
    $h .= "{\\headerf\\pard\\plain\\par}";
    foreach (['l', 'r', 'f'] as $k) {
        $h .= "{\\footer" . $k . "\\pard\\plain\\f0\\qc\\fs24{\\field{\\*\\fldinst PAGE}{\\fldrslt 1}}\\par}";
    }
    return $h . "\n";
}

function rtfCompareTextes($a, $b) {
    $cmp = strcasecmp(nomFamille($a['nom']), nomFamille($b['nom']));
    if ($cmp !== 0) return $cmp;
    $cmp = strcasecmp($a['prenom'], $b['prenom']);
    if ($cmp !== 0) return $cmp;
    return strcasecmp($a['nom'], $b['nom']);
}

// ─── POÈMES ────────────────────────────────────────────────────────────────────

function rtfPoemTitle($titre, $langue, $id = null) {
    $rtl = ($langue === 'arabe');
    $bs = ($id !== null) ? "{\\*\\bkmkstart poem_" . (int) $id . "}" : '';
    $be = ($id !== null) ? "{\\*\\bkmkend poem_" . (int) $id . "}" : '';
    if ($rtl) {
        return "{\\pard\\plain\\f0\\rtlpar\\qc\\sb360\\sa120\\keepn\\pagebb\\fs36\\b\\cf1 $bs\\rtlch\\ab\\af0\\afs36\\fs36 "
            . rtfEscape($titre) . "$be\\par}\n";
    }
    return "{\\pard\\plain\\f0\\qc\\sb360\\sa120\\keepn\\pagebb\\fs36\\b\\cf1 $bs" . rtfEscape($titre) . "$be\\par}\n";
}

function rtfPoemContent($contenu, $langue) {
    $rtl = ($langue === 'arabe');
    $lines = explode("\n", $contenu);
    $out = '';
    $premier = true;
    foreach ($lines as $line) {
        $line = rtrim($line);
        if ($rtl) {
            $txt = ($line === '') ? '' : "\\rtlch\\af0\\afs32\\fs32 " . rtfEscape($line);
            $out .= "{\\pard\\plain\\f0\\rtlpar\\qr\\sl276\\slmult1\\sa60\\fs32 $txt\\par}\n";
        } elseif ($line === '') {
            $out .= "{\\pard\\plain\\f0\\ql\\sl276\\slmult1\\sa60\\fs32\\par}\n";
        } else {
            $keep = $premier ? '\\keepn' : '';
            $out .= "{\\pard\\plain\\f0\\ql\\li360\\fi-360\\sl276\\slmult1\\sa60\\fs32$keep " . rtfEscape($line) . "\\par}\n";
            $premier = false;
        }
    }
    return $out;
}

function rtfAuthorLine($prenom, $nom, $ville = '') {
    $author = formatAuteurRecueil($prenom, $nom);
    if ($ville) $author .= ', ' . $ville;
    return "{\\pard\\plain\\f0\\qr\\sb120\\sa240\\fs28\\i\\cf3 " . rtfEscape($author) . "\\par}\n";
}

// ─── DOCUMENT ──────────────────────────────────────────────────────────────────

function generateRTF($grouped) {
    $rtf  = "{\\rtf1\\ansi\\ansicpg1252\\deff0\\uc1\n";
    $rtf .= "{\\fonttbl{\\f0\\froman\\fcharset0 Times New Roman;}{\\f1\\fswiss\\fcharset0 Arial;}{\\f2\\fmodern\\fcharset0 Courier New;}}\n";
    // Palette de couleurs (charte Penccum Ndongo) :
    //   1 = bleu #0081c1, 2 = orange #fe7a12, 3 = gris #666666
    $rtf .= "{\\colortbl ;\\red0\\green129\\blue193;\\red254\\green122\\blue18;\\red102\\green102\\blue102;\\red0\\green0\\blue0;}\n";
    $rtf .= "\\paperw11906\\paperh16838\\margl1800\\margr1800\\margt1440\\margb1440\n";
    $rtf .= "\\widowctrl\\hyphauto\\facingp\n";

    // ═══ SECTION 1 : COUVERTURE + 4e DE COUVERTURE (sans numéro, sans en-tête) ═══
    $rtf .= "\\sectd\\sbkpage\n";

    // ─── PAGE DE COUVERTURE ───────────────────────────────────────────────────
    $rtf .= "{\\pard\\qc\\sb2880\\sa120\\fs72\\b\\cf2 " . rtfEscape("LES MOTS DU SILENCE") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs28\\i\\cf1 " . rtfEscape("Quand la plume défie l'algorithme") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa480\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs24 " . rtfEscape("Recueil de Poèmes") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs28\\b " . rtfEscape("QUATRIÈME ÉDITION CP2i — 2026") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\cf3 " . rtfEscape("Concours de Poésie Inédit & Innovant") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\b " . rtfEscape("Penccum Ndongo") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\cf3 " . rtfEscape("En partenariat avec") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs24\\b " . rtfEscape("Ganndàl Afrik Éditions") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa2880\\fs20\\cf3 " . rtfEscape("Thème central : L'humain face à l'intelligence artificielle :") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs20\\i\\cf3 " . rtfEscape("la poésie a-t-elle encore une âme ?") . "\\i0\\par}\n";
    $rtf .= rtfPageBreak();

    // ─── QUATRIÈME DE COUVERTURE (page 2) ────────────────────────────────────
    $rtf .= "{\\pard\\qc\\sb480\\sa240\\fs36\\b\\cf2 " . rtfEscape("LES MOTS DU SILENCE") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa360\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

    $q4 = [
        "C'est une traversée de voix, un carrefour d'émotions et de convictions, porté par des plumes jeunes, audacieuses et profondément engagées.",
        "Né de la quatrième édition du Concours de Poésie Inédit & Innovant (CP2i), initié par Penccum Ndongo, ce recueil rassemble des textes écrits par de jeunes auteur·e·s venu·e·s de divers horizons du continent africain et d'ailleurs. Tous réunis par un même désir : dire le monde, le questionner et, surtout, l'habiter par la poésie.",
        "Face à l'intelligence artificielle qui redessine nos horizons, ces poètes posent la question essentielle : la poésie a-t-elle encore une âme ? Leurs réponses, plurielles, intimes et universelles, résonnent comme autant de cris du cœur.",
        "Cette œuvre a vu le jour grâce à l'engagement de Ganndàl Afrik Éditions, partenaire du concours, qui a fait le pari de donner matière et écho à ces voix émergentes.",
        "À la croisée des vers et des algorithmes, Les Mots du Silence est une invitation à lire autrement, à ressentir intensément, à réfléchir ensemble.",
    ];
    foreach ($q4 as $para) {
        $rtf .= "{\\pard\\qj\\sb120\\sa180\\fs22 " . rtfEscape($para) . "\\par}\n";
    }
    $rtf .= "{\\pard\\ql\\sb360\\sa120\\fs22\\i " . rtfEscape("Un espace d'expression libre.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\ql\\sa120\\fs22\\i " . rtfEscape("Un souffle poétique inédit.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\ql\\sa360\\fs22\\i " . rtfEscape("La preuve éclatante que la jeunesse africaine a beaucoup à dire. Et à faire entendre.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs20\\b " . rtfEscape("Ganndàl Afrik Éditions") . "\\b0\\par}\n";
    $rtf .= "\\sect\n";

    // ═══ SECTION 2 : REMERCIEMENTS, COPYRIGHT, AVANT-PROPOS, SOMMAIRE ═══════
    $rtf .= "\\sectd\\sbkpage\n" . rtfHeaderFooter('', false);

    // ─── PAGE DE REMERCIEMENTS ────────────────────────────────────────────────
    $jury  = getMembreJury4eEdition();
    $corps = "\\sl276\\slmult1\\fs32";

    $rtf .= "{\\pard\\qc\\sb720\\sa240\\fs36\\b\\cf2 " . rtfEscape("REMERCIEMENTS") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa360\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

    $intro = "Penccum Ndongo et l'ensemble de l'équipe du Concours de Poésie Inédit & Innovant (CP2i) adressent leurs sincères remerciements et leur profonde gratitude à toutes celles et tous ceux qui ont contribué, de près ou de loin, à la réalisation de ce recueil.";
    $rtf .= "{\\pard\\plain\\f0\\qj\\sb120\\sa240$corps " . rtfEscape($intro) . "\\par}\n";

    if (!empty($jury)) {
        $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60$corps\\b " . rtfEscape("Membres du jury") . "\\par}\n";
        foreach ($jury as $membre) {
            $nom = formatAuteurRecueil($membre['prenom'], $membre['nom']);
            $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps " . rtfEscape($nom) . "\\par}\n";
        }
    }

    $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60$corps\\b " . rtfEscape("Nos sponsors") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps\\i\\cf3 " . rtfEscape("— À renseigner —") . "\\par}\n";

    $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60$corps\\b " . rtfEscape("Parrains & marraines") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps\\i\\cf3 " . rtfEscape("— À renseigner —") . "\\par}\n";

    $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60$corps\\b " . rtfEscape("Partenaires") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps " . rtfEscape("Ganndàl Afrik Éditions") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps\\i\\cf3 " . rtfEscape("— Autres partenaires à renseigner —") . "\\par}\n";

    $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60$corps\\b " . rtfEscape("Soutiens") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa30$corps\\i\\cf3 " . rtfEscape("— À renseigner —") . "\\par}\n";

    $closing = "À tous les poètes participants, pour leur courage d'avoir mis leurs mots en lumière. Ce recueil est le vôtre.";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb360\\sa120$corps\\i " . rtfEscape($closing) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120$corps\\b " . rtfEscape("L'équipe Penccum Ndongo") . "\\par}\n";

    // ─── PAGE DE TITRE OFFICIELLE + COPYRIGHT ─────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb1440\\sa120\\fs72\\b\\cf2 " . rtfEscape("LES MOTS DU SILENCE") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28\\i\\cf1 " . rtfEscape("Quand la plume défie l'algorithme") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa480\\fs24 " . rtfEscape("Recueil de poèmes — 4e Édition CP2i — 2026") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb960\\sa120\\fs24 " . rtfEscape("© Penccum Ndongo / Ganndàl Afrik Éditions 2026 — Tous droits réservés") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape(CP2I_ISBN_LIGNE) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape(CP2I_DEPOT_LEGAL_LIGNE) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape("Imprimeur : — À renseigner —") . "\\par}\n";

    // ─── AVANT-PROPOS (placeholder) ───────────────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb480\\sa240\\fs36\\b\\cf2 " . rtfEscape("AVANT-PROPOS") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb240$corps\\i\\cf3 " . rtfEscape("— À renseigner par l'équipe Penccum Ndongo —") . "\\par}\n";

    // ─── SOMMAIRE ─────────────────────────────────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb480\\sa240\\fs36\\b\\cf1 " . rtfEscape("SOMMAIRE") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa360\\fs20\\cf3 " . str_repeat("\\_", 30) . "\\par}\n";

    $chapterNum = 0;
    foreach ($grouped as $theme => $items) {
        $chapterNum++;
        $chapterTitle = rtfEscape("Chapitre $chapterNum — " . mb_strtoupper(getThemeLabel($theme), 'UTF-8'));
        $rtf .= "{\\pard\\plain\\f0\\ql\\sb300\\sa60\\fs32\\b\\cf2 $chapterTitle\\par}\n";
        foreach ($items as $texte) {
            $rtf .= rtfTocLine($texte);
        }
    }
    $rtf .= "\\sect\n";

    // ═══ SECTIONS 3+ : CHAPITRES ═════════════════════════════════════════════
    $chapterNum = 0;
    foreach ($grouped as $theme => $items) {
        $chapterNum++;
        $themeLabel = getThemeLabel($theme);
        $rtf .= "\\sectd\\sbkpage\\titlepg\n" . rtfHeaderFooter("Chapitre $chapterNum : " . $themeLabel, true);

        // Page de titre du chapitre
        $rtf .= "{\\pard\\plain\\f0\\qc\\sb1440\\sa120\\fs28\\cf3 " . rtfEscape("Chapitre $chapterNum") . "\\par}\n";
        $rtf .= "{\\pard\\plain\\f0\\qc\\sb120\\sa240\\fs40\\b\\cf2 " . rtfEscape(mb_strtoupper($themeLabel, 'UTF-8')) . "\\par}\n";
        $rtf .= "{\\pard\\plain\\f0\\qc\\sa480\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

        foreach ($items as $texte) {
            $rtf .= rtfPoemTitle($texte['titre'], $texte['langue'], $texte['id']);
            $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\keepn\\fs18\\cf3 \\emdash\\emdash\\emdash\\par}\n";
            $rtf .= rtfPoemContent($texte['contenu'], $texte['langue']);
            $rtf .= rtfAuthorLine($texte['prenom'], $texte['nom'], $texte['ville'] ?? '');
        }
        $rtf .= "\\sect\n";
    }

    // ═══ INDEX DES AUTEURS ════════════════════════════════════════════════════
    $rtf .= "\\sectd\\sbkpage\\titlepg\n" . rtfHeaderFooter('', false);
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb480\\sa240\\fs36\\b\\cf1 " . rtfEscape("INDEX DES AUTEURS") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa360\\fs20\\cf3 " . str_repeat("\\_", 30) . "\\par}\n";

    $tous = [];
    foreach ($grouped as $items) {
        foreach ($items as $texte) {
            $tous[] = $texte;
        }
    }
    usort($tous, 'rtfCompareTextes');
    foreach ($tous as $texte) {
        $rtf .= rtfTocLine($texte);
    }
    $rtf .= "\\sect\n";

    // ═══ COLOPHON ════════════════════════════════════════════════════════════
    $rtf .= "\\sectd\\sbkpage\\titlepg\n" . rtfHeaderFooter('', false);
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb2880\\sa240\\fs28 " . rtfEscape("Achevé d'imprimer : — À renseigner —") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28 " . rtfEscape("Imprimeur : — À renseigner —") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28 " . rtfEscape("Date : — À renseigner —") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28 " . rtfEscape(CP2I_DEPOT_LEGAL_LIGNE) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28\\b " . rtfEscape("Imprimé au Sénégal") . "\\par}\n";

    // Fermeture RTF
    $rtf .= "}\n";
    return $rtf;
}
?>
