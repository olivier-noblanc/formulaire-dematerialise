<?php

declare(strict_types=1);

namespace App\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * v52 — option PER-FORM de validation globale d'étape.
 *
 * Contrat vérifié (base temporaire, aucun effet sur la base partagée) :
 *  - colonne `forms.allow_global_step_validation` INTEGER NOT NULL DEFAULT 0,
 *    CHECK (0/1) ;
 *  - tous les formulaires existants restent à 0 (aucune activation implicite) ;
 *  - la migration est idempotente et `DBM_LATEST_SCHEMA_VERSION` vaut 54.
 */
final class MigrationV52FormGlobalStepOptionTest extends TestCase
{
    /** @var list<string> */
    private array $dbPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->dbPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->dbPaths = [];
    }

    private function newDbPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'v52-contract-');
        self::assertNotFalse($path);
        $this->dbPaths[] = $path;
        return $path;
    }

    private function pdo(string $path): PDO
    {
        require_once dirname(__DIR__, 2) . '/classes/DatabaseMigrations.php';
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /** @return list<array{name: string, notnull: int, dflt_value: string|null}> */
    private function formColumns(PDO $pdo): array
    {
        $stmt = $pdo->query('PRAGMA table_info(forms)');
        self::assertNotFalse($stmt);
        /** @var list<array{name: string, notnull: int, dflt_value: string|null}> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        return $rows;
    }

    public function testExistingFormsStayDisabledAndColumnIsStrict(): void
    {
        $pdo = $this->pdo($this->newDbPath());
        apply_schema_initial($pdo);

        // Formulaire créé AVANT la migration : doit rester désactivé.
        $pdo->prepare("INSERT INTO forms (id, slug, label, description, actif, created_at) VALUES ('f1', 'form-1', 'Form 1', '', 1, datetime('now'))")
            ->execute();

        self::assertSame(52, apply_migration_v52_form_global_step_option($pdo, 51));
        self::assertSame(52, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());

        $columns = [];
        foreach ($this->formColumns($pdo) as $column) {
            $columns[$column['name']] = $column;
        }
        self::assertArrayHasKey('allow_global_step_validation', $columns);
        self::assertSame(1, (int) $columns['allow_global_step_validation']['notnull']);
        self::assertSame('0', (string) $columns['allow_global_step_validation']['dflt_value']);

        self::assertSame(0, (int) $pdo->query("SELECT allow_global_step_validation FROM forms WHERE id = 'f1'")->fetchColumn());

        // CHECK 0/1 : la valeur 2 est refusée par la base.
        $this->expectException(\PDOException::class);
        $pdo->exec("UPDATE forms SET allow_global_step_validation = 2 WHERE id = 'f1'");
    }

    public function testMigrationIsIdempotent(): void
    {
        $pdo = $this->pdo($this->newDbPath());
        apply_schema_initial($pdo);
        apply_migration_v52_form_global_step_option($pdo, 51);

        self::assertSame(52, apply_migration_v52_form_global_step_option($pdo, 51));
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 52')->fetchColumn());

        // Nouveau formulaire : défaut 0, activation explicite possible.
        $pdo->prepare("INSERT INTO forms (id, slug, label, description, actif, created_at, allow_global_step_validation) VALUES ('f2', 'form-2', 'Form 2', '', 1, datetime('now'), 1)")
            ->execute();
        self::assertSame(1, (int) $pdo->query("SELECT allow_global_step_validation FROM forms WHERE id = 'f2'")->fetchColumn());
    }

    public function testLatestSchemaVersionIs54(): void
    {
        require_once dirname(__DIR__, 2) . '/classes/DatabaseMigrations.php';
        self::assertSame(54, \DBM_LATEST_SCHEMA_VERSION);
    }
}