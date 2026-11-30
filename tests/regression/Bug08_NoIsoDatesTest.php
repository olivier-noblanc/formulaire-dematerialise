<?php
declare(strict_types=1);
/**
 * Bug 08 — Dates au format ISO dans plusieurs pages (P2)
 *
 * Symptôme historique : dates `2024-01-15 10:30:00` affichées au lieu de
 * `15/01/2024 à 10:30` dans plusieurs pages : validate.php, admin_access.php,
 * dashboard (lib/render_dashboard.php), my_validations.php.
 *
 * Cause : `\App\Core\App::html()->escape($row['xxx_at'])` affichait la valeur brute ISO de la DB
 *         au lieu de `date('d/m/Y à H:i', strtotime(...))`.
 *
 * Test minimal (version code-source) : pour chaque fichier concerné,
 * vérifier que les emplacements sensibles utilisent bien
 * `date('d/m/Y ...)` (et non `\App\Core\App::html()->escape($row['..._at'])` sans formatage).
 *
 * Fichiers vérifiés :
 *   - validate.php (autour de « Tâche validée le »)
 *   - admin_access.php (autour de `$request['requested_at']` et `$admin['added_at']`)
 *   - lib/render_dashboard.php (autour de `$submitted` et `$date`)
 *   - my_validations.php (autour de « Délai de traitement » et autres dates)
 *
 * Fichier : tests/regression/Bug08_NoIsoDatesTest.php
 *
 * @package tests\regression
 */

/**
 * Vérifie qu'un fichier source utilise bien date('d/m/Y...) pour un pattern
 * d'usage donné, et NON un \App\Core\App::html()->escape($row[...]) brut.
 *
 * @param string $file         Chemin absolu du fichier à inspecter
 * @param string $needle       Sous-chaîne caractéristique (pour trouver la zone)
 * @param string $good_pattern Regex à chercher (présence attendue)
 * @param string $bad_pattern  Regex à chercher (présence interdite, optionnel)
 * @param string $description  Description humaine de la vérification
 * @return array{ok:bool, msg:string}
 */
function bug08_check_date_format(string $file, string $needle, string $good_pattern, string $bad_pattern, string $description): array {
    if (!is_file($file)) {
        return ['ok' => false, 'msg' => "Fichier introuvable : $file"];
    }
    $src = file_get_contents($file);
    if ($src === false) {
        return ['ok' => false, 'msg' => "Impossible de lire : $file"];
    }

    // Localiser la zone d'intérêt (400 caractères autour de $needle)
    $pos = strpos($src, $needle);
    if ($pos === false) {
        // Le needle n'est pas trouvé — on ne peut pas valider cette zone
        return ['ok' => false, 'msg' => "Marqueur « $needle » introuvable dans $file — la structure de la page a peut-être changé"];
    }
    $zone = substr($src, max(0, $pos - 200), 600);

    // Vérifier la présence du bon pattern dans la zone
    if (!preg_match($good_pattern, $zone)) {
        return ['ok' => false, 'msg' => "$description : pattern attendu `$good_pattern` non trouvé dans la zone de « $needle »"];
    }

    // Vérifier l'absence du pattern interdit dans la zone (si fourni)
    if ($bad_pattern !== '' && preg_match($bad_pattern, $zone)) {
        return ['ok' => false, 'msg' => "$description : pattern interdit `$bad_pattern` trouvé dans la zone de « $needle »"];
    }

    return ['ok' => true, 'msg' => ''];
}

/**
 * Lance le test de non-régression Bug 08.
 *
 * @return bool True si succès, false si échec.
 */
function run_bug08_test(): bool {
    $root = dirname(__DIR__, 2);
    $failures = [];
    $successes = [];

    // ── 1. ValidateRenderer.php — « Tâche validée le » doit utiliser formatDateTimeFr() ──
    // v10.42.23 : centralisation — le formatage passe par HtmlService::formatDateTimeFr()
    // (la règle métier reste : jamais de date ISO brute en sortie)
    $r = bug08_check_date_format(
        $root . '/src/Render/ValidateRenderer.php',
        'Tâche validée le',
        '/formatDateTimeFr\s*\(\s*\(string\)\s*\(\$data\[\'done_at\'\]|date\s*\(\s*[\'"]d\/m\/Y à H:i[\'"]\s*,\s*(?:\(int\)\s*)?strtotime/',
        '/h\s*\(\s*\$data\[\'done_at\'\]\s*\)/',
        'ValidateRenderer.php : Tâche validée le'
    );
    if ($r['ok']) $successes[] = 'ValidateRenderer.php (Tâche validée le)';
    else $failures[] = $r['msg'];

    // ── 2. AdminAccessController.php — requested_at doit être formaté (pas d'ISO brut) ──
    // Bug08-class réel détecté 2026-09-01 : escape($row['requested_at']) affichait
    // l'ISO brut de la DB. La sortie doit passer par formatDateTimeFr().
    $r = bug08_check_date_format(
        $root . '/src/Controller/AdminAccessController.php',
        "Demandé le",
        '/formatDateTimeFr\s*\(\s*\(string\)\s*\$pendingRequest\[\'requested_at\'\]/',
        '/escape\s*\(\s*\$pendingRequest\[\'requested_at\'\]\s*\)/',
        'AdminAccessController.php : demande d\'accès (requested_at)'
    );
    if ($r['ok']) $successes[] = 'AdminAccessController.php (requested_at)';
    else $failures[] = $r['msg'];

    // ── 3. AdminAccessController.php — created_at doit être formaté (pas d'ISO brut) ──
    $r = bug08_check_date_format(
        $root . '/src/Controller/AdminAccessController.php',
        'Demande créée le',
        '/formatDateTimeFr\s*\(\s*\(string\)\s*\$confirmData\[\'created_at\'\]/',
        '/escape\s*\(\s*\$confirmData\[\'created_at\'\]\s*\)/',
        'AdminAccessController.php : Date de création (created_at)'
    );
    if ($r['ok']) $successes[] = 'AdminAccessController.php (created_at)';
    else $failures[] = $r['msg'];

    // ── 4. DashboardTableRenderer.php — submitted_at doit être formaté d/m/Y ──
    // P2-E (2026-09-18) : le stockage est désormais UTC ; le renderer parse la
    // valeur avec un fuseau explicite (`new DateTimeImmutable(..., UTC)`) puis
    // `->format('d/m/Y')` en Europe/Paris. La règle métier reste : jamais d'ISO
    // brut en sortie (escape direct de `$row['submitted_at']` interdit).
    $r = bug08_check_date_format(
        $root . '/src/Render/DashboardTableRenderer.php',
        '$submitted_raw',
        '/->format\(\s*[\'"]d\/m\/Y[\'"]|date\s*\(\s*[\'"]d\/m\/Y[\'"]/',
        '/escape\s*\(\s*\(string\)\s*\(\s*\$row\[\'submitted_at\'\]/',
        'DashboardTableRenderer.php : submitted_at'
    );
    if ($r['ok']) $successes[] = 'DashboardTableRenderer.php (submitted_at)';
    else $failures[] = $r['msg'];

    // ── 5. submission_detail.php — $val_date_ts doit utiliser date('d/m/Y à H:i', ...) ──
    $r = bug08_check_date_format(
        $root . '/src/Render/templates/submission_detail.php',
        '$val_date_ts',
        '/date\s*\(\s*[\'"]d\/m\/Y à H:i[\'"]\s*,\s*\$val_date_ts/',
        '',
        'submission_detail.php : val_date_ts'
    );
    if ($r['ok']) $successes[] = 'submission_detail.php (val_date_ts)';
    else $failures[] = $r['msg'];

    // ── 6. MyValidationsRenderer.php — « Soumis le » doit passer par formatDateTimeFr() ──
    $r = bug08_check_date_format(
        $root . '/src/Render/MyValidationsRenderer.php',
        'Soumis le',
        '/formatDateTimeFr\s*\(\s*\(string\)\s*\(\$pendingToken\[\'submitted_at\'\]|date\s*\(\s*[\'"]d\/m\/Y à H:i[\'"]\s*,\s*(?:\(int\)\s*)?strtotime/',
        '',
        'MyValidationsRenderer.php : Soumis le'
    );
    if ($r['ok']) $successes[] = 'MyValidationsRenderer.php (Soumis le)';
    else $failures[] = $r['msg'];

    // ── 7. MyValidationsRenderer.php — « Délai de traitement » doit utiliser formatDelay() + calcul diff ──
    // Le renderer délègue à self::formatDelay() qui utilise strtotime() en interne
    $r = bug08_check_date_format(
        $root . '/src/Render/MyValidationsRenderer.php',
        'Délai de traitement',
        '/formatDelay\s*\(/',
        '',
        'MyValidationsRenderer.php : Délai de traitement'
    );
    if ($r['ok']) $successes[] = 'MyValidationsRenderer.php (Délai de traitement)';
    else $failures[] = $r['msg'];

    // ── 8. MyValidationsRenderer.php — « Traitée le » doit passer par formatDateTimeFr() ──
    $r = bug08_check_date_format(
        $root . '/src/Render/MyValidationsRenderer.php',
        'Traitée le',
        '/formatDateTimeFr\s*\(\s*\(string\)\s*\(\$doneToken\[\'done_at\'\]|date\s*\(\s*[\'"]d\/m\/Y à H:i[\'"]\s*,\s*(?:\(int\)\s*)?strtotime\s*\(\s*\(string\)\s*\(\$doneToken\[\'done_at\'\]/',
        '',
        'MyValidationsRenderer.php : Traitée le'
    );
    if ($r['ok']) $successes[] = 'MyValidationsRenderer.php (Traitée le)';
    else $failures[] = $r['msg'];

    // ── 9. SubmissionViewRenderer.php — filled_at doit passer par formatDateTimeFr() ──
    // D1 (audit 2026-09-15) : filled_at (UTC) était affiché brut dans le
    // tableau « Données validateur ».
    $r = bug08_check_date_format(
        $root . '/src/Render/SubmissionViewRenderer.php',
        "\$vd['filled_at']",
        '/formatDateTimeFr\s*\(/',
        '/escape\s*\(\s*\(string\)\s*\(\s*\$vd\[\'filled_at\'\]/',
        'SubmissionViewRenderer.php : filled_at'
    );
    if ($r['ok']) $successes[] = 'SubmissionViewRenderer.php (filled_at)';
    else $failures[] = $r['msg'];

    // ── 10. SubmissionViewController.php — fiche validateurs déléguée au renderer ──
    // D1 (audit 2026-09-15) : le bloc inline du contrôleur affichait filled_at
    // brut. La fiche verticale regroupée par thème a supprimé ce bloc : le
    // contrôleur délègue à SubmissionViewRenderer::renderValidatorData(), où la
    // conversion UTC → Europe/Paris de filled_at est vérifiée en #9. Aucune date
    // de traçabilité ne doit donc réapparaître échappée telle quelle ici.
    $ctrlFile = $root . '/src/Controller/SubmissionViewController.php';
    $ctrlZone = is_file($ctrlFile) ? (string) file_get_contents($ctrlFile) : '';
    if ($ctrlZone === '') {
        $failures[] = 'SubmissionViewController.php introuvable';
    } elseif (!str_contains($ctrlZone, '->renderValidatorData(')) {
        $failures[] = 'SubmissionViewController.php : la fiche des validateurs doit déléguer à SubmissionViewRenderer::renderValidatorData() (rendu unique, conversion filled_at centralisée)';
    } elseif (preg_match('/escape\s*\(\s*\$vd\[[\'"]filled_at[\'"]\]/', $ctrlZone) === 1) {
        $failures[] = 'SubmissionViewController.php : filled_at ne doit jamais être échappé brut (date ISO au lieu de d/m/Y à H:i)';
    } else {
        $successes[] = 'SubmissionViewController.php (fiche validateurs déléguée au renderer)';
    }

    if (!empty($failures)) {
        echo "  ❌ Bug08 — " . count($failures) . " vérification(s) échouée(s) sur " . (count($failures) + count($successes)) . " :\n";
        foreach ($failures as $f) {
            echo "     • $f\n";
        }
        return false;
    }

    echo "  ✅ Bug08 — Toutes les dates sont au format français (d/m/Y…) sur les " . count($successes) . " emplacements vérifiés\n";
    return true;
}
