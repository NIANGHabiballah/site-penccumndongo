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

function getTextes4eEdition() {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT t.id, t.titre, t.contenu, t.langue, t.theme, t.statut,
               u.nom, u.prenom, u.ville
        FROM cp2i_textes t
        JOIN cp2i_users u ON t.user_id = u.id
        WHERE t.edition_id = 4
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

function groupByTheme($textes) {
    $grouped = [];
    foreach ($textes as $t) {
        $theme = $t['theme'] ?: 'non_specifie';
        $grouped[$theme][] = $t;
    }
    // Trier chaque groupe par NOM puis PRÉNOM
    foreach ($grouped as &$group) {
        usort($group, function($a, $b) {
            $cmp = strcmp(strtolower($a['nom']), strtolower($b['nom']));
            return $cmp !== 0 ? $cmp : strcmp(strtolower($a['prenom']), strtolower($b['prenom']));
        });
    }
    ksort($grouped);
    return $grouped;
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
            'auteurs'=> array_map(fn($t) => $t['prenom'] . ' ' . strtoupper($t['nom']), $items)
        ];
        $totalTextes += count($items);
    }

    echo json_encode([
        'success'      => true,
        'total_textes' => $totalTextes,
        'themes'       => $summary,
        'titre_recueil'=> 'ÂMES NUMÉRIQUES',
        'sous_titre'   => 'Quand la plume défie l\'algorithme',
        'edition'      => '4e Édition CP2i — 2026'
    ]);
}

function generateManuscritWord() {
    $textes = getTextes4eEdition();
    $grouped = groupByTheme($textes);

    // Générer le document RTF (compatible Word, LibreOffice, Google Docs)
    $rtf = generateRTF($grouped);

    header('Content-Type: application/rtf');
    header('Content-Disposition: attachment; filename="Manuscrit_Ames_Numeriques_CP2i_4e_Edition.rtf"');
    header('Content-Length: ' . strlen($rtf));
    header('Cache-Control: no-cache');
    echo $rtf;
    exit;
}

function rtfEscape($text) {
    // Convertir les caractères spéciaux en RTF
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace('{', '\\{', $text);
    $text = str_replace('}', '\\}', $text);

    // Convertir les caractères accentués et spéciaux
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
        '\u2019'=>'\\\'92', // apostrophe typographique
        '\u2018'=>'\\\'91',
        '\u201c'=>'\\\'93',
        '\u201d'=>'\\\'94',
        '\u2013'=>'\\\'96', // tiret demi-cadratin
        '\u2014'=>'\\\'97', // tiret cadratin
        '…'=>'\\\'85',
        '·'=>'\\\'b7',
        '•'=>'\\\'95',
    ];

    // Traitement caractère par caractère pour les non-ASCII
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
            // Unicode étendu : utiliser \uN
            $result .= "\\u" . $ord . "?";
        }
    }
    return $result;
}

function rtfParagraph($text, $bold = false, $italic = false, $fontSize = 24, $align = 'left', $spaceAfter = 120, $rtl = false) {
    $alignCode = ['left'=>'\\ql','center'=>'\\qc','right'=>'\\qr','justify'=>'\\qj'];
    $al = $alignCode[$align] ?? '\\ql';
    $rtlCode = $rtl ? '\\rtlpar\\rtlch ' : '';
    $b  = $bold   ? '\\b '  : '';
    $i  = $italic ? '\\i '  : '';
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
    // Titre de chapitre (thème) : centré, grand, gras, avec ligne décorative
    $escaped = rtfEscape(strtoupper($text));
    return
        "{\\pard\\qc\\sb480\\sa120\\fs40\\b\\cf2 " . $escaped . "\\b0\\par}\n" .
        "{\\pard\\qc\\sa240\\fs20\\cf2 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
}

function rtfPoemTitle($titre, $langue) {
    $rtl = ($langue === 'arabe');
    $align = $rtl ? 'right' : 'center';
    $escaped = rtfEscape($titre);
    $rtlCode = $rtl ? '\\rtlpar\\rtlch ' : '';
    return "{\\pard\\qc\\sb360\\sa120\\fs28\\b\\cf1 $rtlCode" . $escaped . "\\b0\\par}\n";
}

function rtfPoemContent($contenu, $langue) {
    $rtl = ($langue === 'arabe');
    $align = $rtl ? 'right' : 'left';
    $alignCode = $rtl ? '\\qr\\rtlpar\\rtlch ' : '\\ql ';
    $lines = explode("\n", $contenu);
    $out = '';
    foreach ($lines as $line) {
        $line = rtrim($line);
        if ($line === '') {
            $out .= "{\\pard $alignCode\\sa60\\fs24\\par}\n";
        } else {
            $out .= "{\\pard $alignCode\\sa60\\fs24 " . rtfEscape($line) . "\\par}\n";
        }
    }
    return $out;
}

function rtfAuthorLine($prenom, $nom, $ville = '') {
    $author = strtoupper($nom) . ' ' . $prenom;
    if ($ville) $author .= ', ' . $ville;
    return "{\\pard\\qr\\sb120\\sa240\\fs22\\i\\cf3 " . rtfEscape($author) . "\\i0\\par}\n";
}

function generateRTF($grouped) {
    // En-tête RTF
    $rtf  = "{\\rtf1\\ansi\\ansicpg1252\\deff0\n";
    $rtf .= "{\\fonttbl{\\f0\\froman\\fcharset0 Times New Roman;}{\\f1\\fswiss\\fcharset0 Arial;}{\\f2\\fmodern\\fcharset0 Courier New;}}\n";
    // Palette de couleurs : 1=bleu foncé (titres poèmes), 2=orange CP2i (titres thèmes), 3=gris (auteurs)
    $rtf .= "{\\colortbl ;\\red0\\green51\\blue102;\\red255\\green127\\blue26;\\red102\\green102\\blue102;\\red0\\green0\\blue0;}\n";
    $rtf .= "\\paperw11906\\paperh16838\\margl1800\\margr1800\\margt1440\\margb1440\n"; // A4, marges 3.2cm
    $rtf .= "\\widowctrl\\hyphauto\n";

    // ─── PAGE DE COUVERTURE ───────────────────────────────────────────────────
    $rtf .= "{\\pard\\qc\\sb2880\\sa120\\fs72\\b\\cf2 " . rtfEscape("ÂMES NUMÉRIQUES") . "\\b0\\par}\n";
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
    $rtf .= "{\\pard\\qc\\sb480\\sa240\\fs36\\b\\cf2 " . rtfEscape("ÂMES NUMÉRIQUES") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa360\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

    $q4 = [
        "C'est une traversée de voix, un carrefour d'émotions et de convictions, porté par des plumes jeunes, audacieuses et profondément engagées.",
        "Né de la quatrième édition du Concours de Poésie Inédit & Innovant (CP2i), initié par Penccum Ndongo, ce recueil rassemble des textes écrits par de jeunes auteur·e·s venu·e·s de divers horizons du continent africain et d'ailleurs. Tous réunis par un même désir : dire le monde, le questionner et, surtout, l'habiter par la poésie.",
        "Face à l'intelligence artificielle qui redessine nos horizons, ces poètes posent la question essentielle : la poésie a-t-elle encore une âme ? Leurs réponses, plurielles, intimes et universelles, résonnent comme autant de cris du cœur.",
        "Cette œuvre a vu le jour grâce à l'engagement de Ganndàl Afrik Éditions, partenaire du concours, qui a fait le pari de donner matière et écho à ces voix émergentes.",
        "À la croisée des vers et des algorithmes, Âmes Numériques est une invitation à lire autrement, à ressentir intensément, à réfléchir ensemble.",
    ];
    foreach ($q4 as $para) {
        $rtf .= "{\\pard\\qj\\sb120\\sa180\\fs22 " . rtfEscape($para) . "\\par}\n";
    }
    $rtf .= "{\\pard\\ql\\sb360\\sa120\\fs22\\i " . rtfEscape("Un espace d'expression libre.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\ql\\sa120\\fs22\\i " . rtfEscape("Un souffle poétique inédit.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\ql\\sa360\\fs22\\i " . rtfEscape("La preuve éclatante que la jeunesse africaine a beaucoup à dire. Et à faire entendre.") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs20\\b " . rtfEscape("Ganndàl Afrik Éditions") . "\\b0\\par}\n";
    $rtf .= rtfPageBreak();

    // ─── CALCUL DES NUMÉROS DE PAGE (estimation par comptage de lignes) ────────
    // Paramètres de mise en page A4 :
    //   Hauteur utile = 16838 - 1440 - 1440 = 13958 twips ≈ 246 mm
    //   fs24 (12pt) → interligne ~276 twips (1.15×240) + sa60 = ~336 twips/ligne
    //   Titre poème (fs28 + sb360 + sa120) ≈ 760 twips
    //   Séparateur ≈ 200 twips
    //   Auteur (fs22 + sb120 + sa240) ≈ 580 twips
    //   Marge de sécurité : on considère 36 lignes de contenu par page
    $LINES_PER_PAGE = 36;
    // Largeur utile en caractères pour estimer le retour à la ligne
    // A4 utile = 8306 twips, fs24 (12pt) ≈ 120 twips/car → ~69 cars/ligne
    $CHARS_PER_LINE = 69;

    $pageMap = [];
    // couverture=1, 4e couv=2, sommaire=3 → premier chapitre commence p.4
    $currentPage = 4;
    foreach ($grouped as $theme => $items) {
        $pageMap['chapter_' . $theme] = $currentPage;
        $currentPage++; // page de titre du chapitre = 1 page fixe
        foreach ($items as $texte) {
            $pageMap['texte_' . $texte['id']] = $currentPage;
            // Compter les lignes réelles du poème (avec retour à la ligne automatique)
            $rawLines = explode("\n", $texte['contenu']);
            $totalLines = 0;
            foreach ($rawLines as $line) {
                $len = mb_strlen(rtrim($line), 'UTF-8');
                // Chaque ligne occupe au moins 1 ligne, plus les retours auto
                $totalLines += max(1, (int)ceil($len / $CHARS_PER_LINE));
            }
            // Overhead fixe par poème : titre + séparateur + auteur ≈ 5 lignes équivalentes
            $totalLines += 5;
            $pagesForPoem = (int)ceil($totalLines / $LINES_PER_PAGE);
            $currentPage += max(1, $pagesForPoem);
        }
    }

    // ─── SOMMAIRE ─────────────────────────────────────────────────────────────
    $rtf .= "{\\pard\\qc\\sb480\\sa240\\fs36\\b\\cf1 " . rtfEscape("SOMMAIRE") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa360\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

    // Largeur de page utile en twips : A4 (11906) - marges (1800*2) = 8306 twips
    // Tab stop pour numéro de page : position 8000 twips (droite)
    $tabStop = "{\\*\\pn}\\tqr\\tx8000";

    $chapterNum = 0;
    foreach ($grouped as $theme => $items) {
        $chapterNum++;
        $themeLabel = getThemeLabel($theme);
        $chapterPage = $pageMap['chapter_' . $theme];
        $chapterTitle = rtfEscape("Chapitre $chapterNum — " . strtoupper($themeLabel));
        $chapterPageStr = rtfEscape((string)$chapterPage);

        // Ligne de chapitre : CHAPITRE N — TITRE .......... page (tab droit)
        $rtf .= "{\\pard\\ql\\sb300\\sa60\\fs26\\b\\cf2\\tqr\\tx8000 $chapterTitle\\tab $chapterPageStr\\b0\\par}\n";

        foreach ($items as $texte) {
            $auteur  = rtfEscape(strtoupper($texte['nom']) . ' ' . $texte['prenom']);
            $titre   = rtfEscape($texte['titre']);
            $page    = rtfEscape((string)$pageMap['texte_' . $texte['id']]);
            // Ligne texte : indent, AUTEUR : Titre .......... page
            // Les pointillés sont simulés par un tab leader (\tldot) avant le tab stop
            $rtf .= "{\\pard\\ql\\li360\\sa30\\fs22\\tldot\\tqr\\tx8000 $auteur : $titre\\tab $page\\par}\n";
        }
    }
    $rtf .= rtfPageBreak();

    // ─── CHAPITRES (un thème = un chapitre) ───────────────────────────────────
    $chapterNum = 0;
    foreach ($grouped as $theme => $items) {
        $chapterNum++;
        $themeLabel = getThemeLabel($theme);

        // Page de titre du chapitre
        $rtf .= "{\\pard\\qc\\sb1440\\sa120\\fs28\\cf3 " . rtfEscape("Chapitre $chapterNum") . "\\par}\n";
        $rtf .= "{\\pard\\qc\\sb120\\sa240\\fs48\\b\\cf2 " . rtfEscape(strtoupper($themeLabel)) . "\\b0\\par}\n";
        $rtf .= "{\\pard\\qc\\sa480\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
        $rtf .= rtfPageBreak();

        foreach ($items as $texte) {
            // Titre du poème
            $rtf .= rtfPoemTitle($texte['titre'], $texte['langue']);

            // Séparateur
            $rtf .= "{\\pard\\qc\\sa120\\fs18\\cf3 \\emdash\\emdash\\emdash\\par}\n";

            // Contenu du poème
            $rtf .= rtfPoemContent($texte['contenu'], $texte['langue']);

            // Nom de l'auteur (aligné à droite, italique)
            $rtf .= rtfAuthorLine($texte['prenom'], $texte['nom'], $texte['ville'] ?? '');

            // Saut de page après chaque poème
            $rtf .= rtfPageBreak();
        }
    }

    // Fermeture RTF
    $rtf .= "}\n";
    return $rtf;
}
?>
