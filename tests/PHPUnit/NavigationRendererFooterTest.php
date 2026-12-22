<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\App;
use App\Render\NavigationRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Footer : version applicative (CHANGELOG) + version réelle du schéma en base.
 *
 * Le footer est un affichage informatif : il ne doit jamais créer la base.
 * SQLite crée le fichier à l'ouverture, donc la version du schéma est lue via
 * `Database::getSchemaVersionForDisplay()` qui vérifie l'existence du fichier
 * configuré avant toute connexion (voir `DatabaseSchemaVersionForDisplayTest`).
 */
final class NavigationRendererFooterTest extends TestCase
{
    private ?string $savedTestDbPath = null;

    protected function tearDown(): void
    {
        if ($this->savedTestDbPath === null) {
            unset($GLOBALS['_test_db_path']);
        } else {
            $GLOBALS['_test_db_path'] = $this->savedTestDbPath;
        }
        $this->savedTestDbPath = null;

        // La connexion de test a pu être redirigée/fermée par un cas : la
        // prochaine lecture rouvre la base de test normale.
        App::db()->release();
    }

    public function testFooterAfficheLaVersionApplicativeEtLaVersionReelleDeLaBase(): void
    {
        // La base de test doit exister AVANT le rendu : le footer ne la crée pas.
        $db_version = App::db()->getSchemaVersion();
        self::assertNotNull($db_version, 'La base de test doit exposer schema_version après migration');

        $html = (new NavigationRenderer())->footer();

        self::assertStringContainsString('v' . get_latest_version(), $html);
        self::assertStringContainsString('DB v' . $db_version, $html);
    }

    public function testFooterAfficheLaVersionBaseOuUnLibelleNeutre(): void
    {
        $html = (new NavigationRenderer())->footer();

        self::assertStringContainsString('Version du schéma', $html);
        self::assertMatchesRegularExpression('/DB (?:v\d+|inconnue)/', $html);
    }

    /**
     * Un chemin de base absent (page d'erreur, installation incomplète) affiche
     * « DB inconnue » SANS créer le fichier SQLite.
     */
    public function testFooterNExCreePasUneBaseAbsente(): void
    {
        // Chauffe les caches statiques (nom d'application, version applicative) :
        // il ne reste alors qu'une seule lecture de base dans le footer, celle de
        // la version du schéma — précisément celle que ce cas vérifie.
        App::db()->getPdo();
        (new NavigationRenderer())->footer();

        $this->savedTestDbPath = $GLOBALS['_test_db_path'] ?? null;
        $missing = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'footer_missing_db_' . bin2hex(random_bytes(8)) . '.db';
        self::assertFileDoesNotExist($missing);

        $GLOBALS['_test_db_path'] = $missing;
        App::db()->release();

        $html = (new NavigationRenderer())->footer();

        self::assertStringContainsString('DB inconnue', $html);
        self::assertFileDoesNotExist($missing);
        self::assertFileDoesNotExist($missing . '-wal');
        self::assertFileDoesNotExist($missing . '-shm');
    }
}