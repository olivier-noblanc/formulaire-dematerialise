<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * Lecture informative du footer : `Database::getSchemaVersionForDisplay()`.
 *
 * SQLite **crée** le fichier à l'ouverture : appeler `getSchemaVersion()` depuis
 * le footer d'une page (y compris une page d'erreur) suffisait à faire
 * apparaître un fichier de base vide quand `DB_PATH` pointe vers un chemin
 * absent. La variante d'affichage vérifie d'abord l'existence du fichier
 * configuré (même résolution de chemin que `getPdo()`), puis délègue à
 * `getSchemaVersion()` — connexion applicative et migrations inchangées.
 *
 * La connexion de test est redirigée via le seam existant
 * `$GLOBALS['_test_db_path']` (même mécanisme que `getTestPdo()`).
 */
final class DatabaseSchemaVersionForDisplayTest extends TestCase
{
    private Database $db;
    private string $dbPath = '';
    private ?string $savedTestDbPath = null;

    protected function setUp(): void
    {
        $this->savedTestDbPath = $GLOBALS['_test_db_path'] ?? null;
        // Chemin volontairement ABSENT : rien ne doit être créé.
        $this->dbPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'footer_schema_version_' . bin2hex(random_bytes(8)) . '.db';
        self::assertFileDoesNotExist($this->dbPath);
        $GLOBALS['_test_db_path'] = $this->dbPath;
        $this->db = new Database();
    }

    protected function tearDown(): void
    {
        $this->db->release();

        foreach ([$this->dbPath, $this->dbPath . '-wal', $this->dbPath . '-shm'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        if ($this->savedTestDbPath === null) {
            unset($GLOBALS['_test_db_path']);
        } else {
            $GLOBALS['_test_db_path'] = $this->savedTestDbPath;
        }
    }

    /**
     * Fichier de base absent : `null` (footer « DB inconnue ») et aucun fichier
     * créé — ni la base, ni ses fichiers WAL/SHM.
     */
    public function testMissingDatabaseFileReturnsNullWithoutCreatingIt(): void
    {
        self::assertNull($this->db->getSchemaVersionForDisplay());

        self::assertFileDoesNotExist($this->dbPath);
        self::assertFileDoesNotExist($this->dbPath . '-wal');
        self::assertFileDoesNotExist($this->dbPath . '-shm');
    }

    /**
     * Fichier de base présent : comportement inchangé — même valeur que
     * `getSchemaVersion()` (chemin normal, migrations comprises).
     */
    public function testExistingDatabaseStillExposesSchemaVersion(): void
    {
        $this->db->getPdo();
        self::assertFileExists($this->dbPath);

        $version = $this->db->getSchemaVersionForDisplay();

        self::assertNotNull($version);
        self::assertSame($this->db->getSchemaVersion(), $version);
    }
}