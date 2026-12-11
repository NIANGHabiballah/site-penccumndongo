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
// valeur ci-dessous par le texte exact du document officiel.
define('CP2I_ISBN_LIGNE',        'ISBN : 978-2-494714-48-9');
define('CP2I_DEPOT_LEGAL_LIGNE', 'Dépôt légal : [texte exact à renseigner]');

// Jury de la 4e édition, tel que validé par l'équipe.
define('CP2I_JURY_4E', 'Serigne Oumar NIANE, Babacar SALL, El Hadji Malick SALL, Alboury LOUM, Sada KANE, Thierno DIOP, Moustapha GAYE, Oumar SECK, Madiop DIOP, Idy Ousmane SARR, Aliou NIANG, Maodo SIBY, Fatimata NIANG, Aboul Aziz NDIAYE, Serigne Oumar NIANG et Ousmane GAYE');

define('CP2I_PARTENAIRES_4E', 'Mourchid Services, Comm Niit, Ganndàl Afrik Éditions, Capture Vision, Télé Niandane TV, Home School, Al Mourchid Élégance, Évidence TV, le Centre Culturel Le Château, le Musée des Civilisations noires, l\'École Nationale des Arts et Métiers de la Culture, l\'Établissement Meissa & Frères et la Maison de l\'Île de Saint-Louis');

define('CP2I_VERS_TITRE', "Les plus grands cris sont parfois ceux qu'on n'a jamais prononcés.");

function getMembreJury4eEdition() {
    $db = getDB();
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
        'sous_titre'   => 'Les plus grands cris sont parfois ceux qu\'on n\'a jamais prononcés.',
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
    $rtf .= "{\\pard\\qc\\sa120\\fs28\\i\\cf1 " . rtfEscape("« " . CP2I_VERS_TITRE . " »") . "\\i0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa240\\fs20\\cf3 " . rtfEscape("Deguene NDAO, lauréate de la 4e édition du CP2i") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa480\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs24 " . rtfEscape("Recueil de Poèmes") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs28\\b " . rtfEscape("QUATRIÈME ÉDITION CP2i — 2026") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\cf3 " . rtfEscape("Concours de Poésie Inédit & Innovant") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\b " . rtfEscape("Penccum Ndongo") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs22\\cf3 " . rtfEscape("En partenariat avec") . "\\par}\n";
    $rtf .= "{\\pard\\qc\\sa120\\fs24\\b " . rtfEscape("Ganndàl Afrik Éditions") . "\\b0\\par}\n";
    $rtf .= rtfPageBreak();

    // ─── QUATRIÈME DE COUVERTURE (page 2) ────────────────────────────────────
    $rtf .= "{\\pard\\qc\\sb480\\sa240\\fs36\\b\\cf2 " . rtfEscape("LES MOTS DU SILENCE") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\qc\\sa360\\fs20\\cf3 \\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\_\\par}\n";

    $totalPoemes = 0;
    foreach ($grouped as $items) { $totalPoemes += count($items); }

    $q4 = [
        "Il y a des mots qu'on n'a jamais osé dire. Des mots gardés pour soi, par pudeur, par peur, ou parce que personne n'était là pour les entendre.",
        "Ce recueil leur donne une voix. Il rassemble $totalPoemes poèmes inédits, écrits en français, en wolof, en anglais et en arabe, par de jeunes auteurs qui parlent d'amour et de contrôle, de silences et de pressions, de fierté d'appartenir à un pays.",
        "À l'heure où l'intelligence artificielle peut produire des vers en une seconde, ces textes rappellent ce qu'elle ne sait pas faire : lire un silence.",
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

    // ═══ SECTION 2 : DÉDICACE, REMERCIEMENTS, COPYRIGHT, AVANT-PROPOS, FINALISTES, SOMMAIRE ═══
    $rtf .= "\\sectd\\sbkpage\n" . rtfHeaderFooter('', false);

    // ─── PAGE DE DÉDICACE ─────────────────────────────────────────────────────
    $corps = "\\sl276\\slmult1\\fs32";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb4320\\sa240\\sl276\\slmult1\\fs32\\i " . rtfEscape("À celles et ceux qui ont longtemps tu leurs mots,") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\sl276\\slmult1\\fs32\\i " . rtfEscape("et à la jeunesse qui ose enfin les écrire.") . "\\par}\n";

    // ─── PAGE DE REMERCIEMENTS ────────────────────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb720\\sa240\\fs36\\b\\cf2 " . rtfEscape("REMERCIEMENTS") . "\\b0\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa360\\fs20\\cf3 " . str_repeat("\\_", 30) . "\\par}\n";

    $remerciements = [
        "Ce recueil est le fruit d'un travail collectif.",
        "Nos remerciements vont d'abord aux poètes qui ont confié leurs textes au CP2i. Chaque poème est un acte de confiance, et sans eux ce livre n'existerait pas. Ils vont aux six finalistes, lauréats de cette 4e édition, ainsi qu'au public, qui a lu, voté et commenté lors de la phase « Voix du CP2i ».",
        "Nous remercions les membres du jury de cette édition pour leur lecture attentive et leur engagement : " . CP2I_JURY_4E . ".",
        "Nous remercions enfin nos partenaires, dont le soutien a rendu cette édition possible : " . CP2I_PARTENAIRES_4E . ".",
        "Merci à toutes celles et tous ceux qui, de près ou de loin, ont cru à ce projet.",
    ];
    foreach ($remerciements as $para) {
        $rtf .= "{\\pard\\plain\\f0\\qj\\sb120\\sa200$corps " . rtfEscape($para) . "\\par}\n";
    }
    $rtf .= "{\\pard\\plain\\f0\\qr\\sb240\\sa120$corps\\b " . rtfEscape("L'équipe Penccum Ndongo") . "\\par}\n";

    // ─── PAGE DE TITRE OFFICIELLE + COPYRIGHT ─────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb1440\\sa120\\fs72\\b\\cf2 " . rtfEscape("LES MOTS DU SILENCE") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs28\\i\\cf1 " . rtfEscape("« " . CP2I_VERS_TITRE . " »") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs22\\cf3 " . rtfEscape("Deguene NDAO, lauréate de la 4e édition du CP2i") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa480\\fs24 " . rtfEscape("Recueil de poèmes — 4e Édition CP2i — 2026") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb720\\sa120\\fs22\\i " . rtfEscape("Déjà paru chez Ganndàl Afrik Éditions : Vers croisés, recueil de la 2e édition du CP2i.") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sb480\\sa120\\fs24 " . rtfEscape("© Penccum Ndongo / Ganndàl Afrik Éditions 2026 — Tous droits réservés") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape(CP2I_ISBN_LIGNE) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape(CP2I_DEPOT_LEGAL_LIGNE) . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa120\\fs24 " . rtfEscape("Imprimeur : — À renseigner —") . "\\par}\n";

    // ─── AVANT-PROPOS ─────────────────────────────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb480\\sa240\\fs36\\b\\cf2 " . rtfEscape("AVANT-PROPOS") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs20\\cf3 " . str_repeat("\\_", 30) . "\\par}\n";

    $avantPropos = [
        "Il y a des silences qui protègent, et d'autres qui étouffent. Ce recueil est né d'un constat simple : beaucoup de jeunes ont des choses à dire et peu d'endroits pour le faire.",
        "Le Concours de Poésie Inédit & Innovant (CP2i) a voulu être cet endroit. Pour sa 4e édition, il a invité les participants à écrire sur des sujets qui touchent leur quotidien : l'amour et ses emprises, le poids des regards, la pression sociale, la beauté d'un pays qu'on porte en soi. Les textes ont été rédigés en français, en wolof, en anglais et en arabe. Chaque langue a apporté sa musique, et le recueil les garde toutes.",
        "Après une sélection exigeante, un jury a délibéré et six finalistes, lauréats de cette 4e édition, ont été désignés (leurs noms figurent après cet avant-propos). Mais ce livre n'est pas un palmarès. Les textes sont réunis par thème, puis classés par ordre alphabétique des noms d'auteurs, sans tenir compte des notes ni du classement du concours, pour que chaque voix soit lue pour elle-même.",
        "Il prolonge Vers croisés, publié par Ganndàl Afrik Éditions à l'occasion de la 2e édition du CP2i, et constitue ainsi le deuxième recueil de l'aventure.",
        "Une autre question s'est imposée à nous et elle éclaire cette édition : l'humain face à l'intelligence artificielle, la poésie a-t-elle encore une âme ? Ce recueil y répond à sa manière, par des textes écrits par des humains.",
        "Bonne lecture.",
    ];
    foreach ($avantPropos as $para) {
        $rtf .= "{\\pard\\plain\\f0\\qj\\sb60\\sa180\\sl276\\slmult1\\fs28 " . rtfEscape($para) . "\\par}\n";
    }
    $rtf .= "{\\pard\\plain\\f0\\qr\\sb240\\sa120\\fs28\\b " . rtfEscape("Le comité de coordination du CP2i") . "\\par}\n";

    // ─── LES SIX FINALISTES ───────────────────────────────────────────────────
    $rtf .= "{\\pard\\plain\\f0\\qc\\pagebb\\sb480\\sa120\\fs32\\b\\cf2 " . rtfEscape("LES SIX FINALISTES, LAURÉATS DE LA 4e ÉDITION") . "\\par}\n";
    $rtf .= "{\\pard\\plain\\f0\\qc\\sa300\\fs20\\cf3 " . str_repeat("\\_", 30) . "\\par}\n";

    $finalistes = [
        ['Deguene NDAO',                  'Mbour (Thiès)',          "les mots du silence ( l'écho des âmes oubliées)", 'mots_silence',    'français'],
        ['Cheikh Ahmed Tidiany DIENG',     'Parcelles Assainies (Dakar)', 'Étouffement',                             'flicage_couple',   'français'],
        ['Serigne Moustapha MBENGUE',      'Guinguinéo (Kaolack)',   "Le silence n'est pas muet",                    'mots_silence',    'français'],
        ['Elhadji DIOUF (EHD)',            'Mbour (Thiès)',          'Yàqute Askan wi, Fitna ak àndandoo',           'pression_sociale','wolof'],
        ['Aïda DIOP',                      'Niandane (Podor)',       'Under surveillance, love loses its face',      'flicage_couple',   'anglais'],
        ['Marème GUEYE',                   'Yeumbeul',               'ذوقة الطفولة',                                 'mots_silence',    'arabe'],
    ];

    foreach ($finalistes as $f) {
        $rtf .= "{\\pard\\plain\\f0\\ql\\keepn\\sb200\\sa20\\fs30\\b " . rtfEscape($f[0]) . "\\b0 " . rtfEscape(', ' . $f[1]) . "\\par}\n";
        $rtf .= "{\\pard\\plain\\f0\\ql\\keepn\\li360\\sa20\\fs26\\i " . (rtfIsArabic($f[2]) ? rtfRunText($f[2], 26) : rtfEscape('« ' . $f[2] . ' »')) . "\\i0\\par}\n";
        $rtf .= "{\\pard\\plain\\f0\\ql\\li360\\sa80\\fs24\\cf3 " . rtfEscape('Thème : ' . getThemeLabel($f[3]) . ' · Langue : ' . $f[4]) . "\\par}\n";
    }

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

        // Vers d'ouverture du chapitre
        $ouvertures = [
            'flicage_couple'   => ["L'amour tient mieux debout lorsqu'on lui laisse un peu d'air et de soleil.",        "Cheikh Ahmed Tidiany DIENG, participant à la 4e édition du CP2i"],
            'mots_silence'     => ["On m'a appris que le silence était muet. Quelle étrange manière de ne pas écouter !", "Serigne Moustapha MBENGUE, finaliste de la 4e édition du CP2i"],
            'pression_sociale' => ["Mais pourquoi vivre dans le regard des gens ?",                                       "Coumba DIOP, participante à la 4e édition du CP2i"],
            'taaru_senegal'    => ["Une terre, mille visages, un seul cœur.",                                             "Issa Mansour DIOP, participant à la 4e édition du CP2i"],
        ];
        if (isset($ouvertures[$theme])) {
            $rtf .= "{\\pard\\plain\\f0\\qc\\sb600\\sa120\\sl276\\slmult1\\fs32\\i " . rtfEscape("« " . $ouvertures[$theme][0] . " »") . "\\par}\n";
            $rtf .= "{\\pard\\plain\\f0\\qc\\sa240\\fs22\\cf3 " . rtfEscape($ouvertures[$theme][1]) . "\\par}\n";
        }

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
