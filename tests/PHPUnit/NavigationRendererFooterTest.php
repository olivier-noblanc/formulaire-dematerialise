<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\App;
use App\Render\NavigationRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Footer : version applicative (CHANGELOG) + version réelle du schéma en base.
 */
final class NavigationRendererFooterTest extends TestCase
{
    public function testFooterAfficheLaVersionApplicativeEtLaVersionReelleDeLaBase(): void
    {
        $html = (new NavigationRenderer())->footer();

        self::assertStringContainsString('v' . get_latest_version(), $html);

        $db_version = App::db()->getSchemaVersion();
        self::assertNotNull($db_version, 'La base de test doit exposer schema_version après migration');
        self::assertStringContainsString('DB v' . $db_version, $html);
    }

    public function testFooterAfficheLaVersionBaseOuUnLibelleNeutre(): void
    {
        $html = (new NavigationRenderer())->footer();

        self::assertStringContainsString('Version du schéma', $html);
        self::assertMatchesRegularExpression('/DB (?:v\d+|inconnue)/', $html);
    }
}