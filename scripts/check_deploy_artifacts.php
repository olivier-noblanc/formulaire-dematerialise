<?php
declare(strict_types=1);

/**
 * Garde statique — artefacts de travail exclus du paquet déployable IIS.
 *
 * Contexte : update.ps1 déploie vers le webroot IIS (mode copie sans .git) les
 * fichiers du dépôt non exclus. Des artefacts de travail suivis dans git
 * (docs/superpowers/plans/.../*.php.txt, .superpowers/) ne doivent JAMAIS être
 * copiés dans le webroot ni dans les sauvegardes. Ils restent archivés dans le
 * dépôt, mais le déploiement doit les exclure.
 *
 * Ce script lit la source de vérité ($ExcludedDeployDirs /
 * $ExcludedDeployFilePatterns dans update.ps1), vérifie que le helper
 * Test-IsExcludedDeployPath est bien câblé dans les chemins de copie/sauvegarde,
 * puis échoue si un fichier *.php.txt suivi sous docs/ (ou ailleurs) resterait
 * dans le paquet déployable.
 *
 * Sans dépendance (pas de bootstrap, pas de base de données, pas de réseau).
 * Utilisé par le job CI `deploy-artifacts`.
 */

$root = dirname(__DIR__);
$updateScript = $root . DIRECTORY_SEPARATOR . 'update.ps1';

if (!is_file($updateScript)) {
    fwrite(STDERR, "ERREUR : update.ps1 introuvable.\n");
    exit(1);
}

$content = file_get_contents($updateScript);
if ($content === false) {
    fwrite(STDERR, "ERREUR : lecture de update.ps1 impossible.\n");
    exit(1);
}

/**
 * Extrait une liste PowerShell `$Name = @( "a", "b" )`.
 *
 * @return list<string>|null
 */
function extractPsArray(string $content, string $name): ?array
{
    $pattern = '/\$' . preg_quote($name, '/') . '\s*=\s*@\(([^)]*)\)/s';
    if (preg_match($pattern, $content, $m) !== 1) {
        return null;
    }
    if (preg_match_all('/["\']([^"\']+)["\']/', $m[1], $mm) === false) {
        return null;
    }
    $values = [];
    foreach ($mm[1] as $value) {
        $values[] = rtrim(str_replace('\\', '/', trim($value)), '/');
    }
    return $values;
}

$excludedDirs = extractPsArray($content, 'ExcludedDeployDirs');
$excludedFilePatterns = extractPsArray($content, 'ExcludedDeployFilePatterns');

$errors = [];

if ($excludedDirs === null || $excludedDirs === []) {
    $errors[] = 'update.ps1 : $ExcludedDeployDirs est absent ou vide.';
    $excludedDirs = [];
}
if ($excludedFilePatterns === null || $excludedFilePatterns === []) {
    $errors[] = 'update.ps1 : $ExcludedDeployFilePatterns est absent ou vide.';
    $excludedFilePatterns = [];
}

foreach (['docs/superpowers', '.superpowers'] as $requiredDir) {
    if (!in_array($requiredDir, $excludedDirs, true)) {
        $errors[] = "update.ps1 : '$requiredDir' doit figurer dans \$ExcludedDeployDirs.";
    }
}
if (!in_array('*.php.txt', $excludedFilePatterns, true)) {
    $errors[] = "update.ps1 : '*.php.txt' doit figurer dans \$ExcludedDeployFilePatterns.";
}

// docs/screenshots est une ressource runtime (ScreenshotController) : ne jamais exclure docs/ en entier.
foreach ($excludedDirs as $dir) {
    if ($dir === 'docs' || str_starts_with('docs/screenshots', $dir . '/')) {
        $errors[] = "update.ps1 : '$dir' exclurait docs/screenshots (ressource runtime), portée trop large.";
    }
}

// Le helper doit être défini ET utilisé dans les 4 chemins : sauvegarde, analyse, copie, carte des fichiers distants.
$helperCalls = substr_count($content, 'Test-IsExcludedDeployPath');
if ($helperCalls < 5) {
    $errors[] = "update.ps1 : Test-IsExcludedDeployPath n'est pas câblé dans tous les chemins (occurrences=$helperCalls, attendu >= 5).";
}

// Liste des fichiers suivis (git ls-files -z, permet les espaces/accents).
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$proc = proc_open(['git', '-C', $root, 'ls-files', '-z'], $descriptors, $pipes);
if (!is_resource($proc)) {
    fwrite(STDERR, "ERREUR : impossible d'exécuter git ls-files.\n");
    exit(1);
}
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($proc);

if ($exitCode !== 0 || $stdout === false) {
    fwrite(STDERR, "ERREUR : git ls-files a échoué (code $exitCode) : " . trim((string) $stderr) . "\n");
    exit(1);
}

$tracked = array_values(array_filter(explode("\0", $stdout), static fn(string $f): bool => $f !== ''));

$isUnderExcludedDir = static function (string $path) use ($excludedDirs): bool {
    $normalized = strtolower(str_replace('\\', '/', $path));
    foreach ($excludedDirs as $dir) {
        $prefix = strtolower($dir) . '/';
        if ($normalized === strtolower($dir) || str_starts_with($normalized, $prefix)) {
            return true;
        }
    }
    return false;
};

$archivedPhpTxt = [];
$deployablePhpTxt = [];
foreach ($tracked as $file) {
    $normalized = str_replace('\\', '/', $file);
    $isPhpTxt = str_ends_with(strtolower($normalized), '.php.txt');
    if ($isUnderExcludedDir($normalized)) {
        if ($isPhpTxt) {
            $archivedPhpTxt[] = $normalized;
        }
        continue;
    }
    if ($isPhpTxt) {
        $deployablePhpTxt[] = $normalized;
    }
}

if ($deployablePhpTxt !== []) {
    $errors[] = "Fichiers *.php.txt suivis restant dans le paquet déployable IIS :\n  - " . implode("\n  - ", $deployablePhpTxt);
}

if ($errors !== []) {
    fwrite(STDERR, "GARDE ARTEFACTS DE DÉPLOIEMENT : ÉCHEC\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "  - $error\n");
    }
    exit(1);
}

echo "OK — artefacts de déploiement exclus par update.ps1 : " . implode(', ', $excludedDirs) . PHP_EOL;
echo 'OK — ' . count($archivedPhpTxt) . " fichier(s) *.php.txt archivé(s) dans git mais exclus du webroot IIS" . PHP_EOL;
echo "OK — aucun fichier *.php.txt dans le paquet déployable" . PHP_EOL;
