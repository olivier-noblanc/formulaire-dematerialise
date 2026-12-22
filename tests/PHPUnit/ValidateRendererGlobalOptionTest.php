<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\ValidationResultStatus;
use App\Render\ValidateRenderer;
use PHPUnit\Framework\TestCase;

/**
 * v52 — visibilité du bouton « Valider pour toute l'étape ».
 *
 * Le bouton n'apparaît que si le formulaire a explicitement activé l'option ET
 * si l'étape compte au moins deux destinataires. La validation individuelle
 * reste toujours disponible.
 */
final class ValidateRendererGlobalOptionTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data): string
    {
        return ValidateRenderer::content(
            str_repeat('a', 64),
            '',
            null,
            null,
            ['status' => ValidationResultStatus::PENDING->value, 'data' => $data],
            [['id' => 'step-1', 'label' => 'Validation', 'ordre' => 1, 'dones' => null, 'emails' => 'rh@test.fr|dsi@test.fr']],
            [],
            [],
            [],
            [],
            [],
            '',
            '',
        );
    }

    /** @return array<string, mixed> */
    private function baseResult(int $allowGlobal): array
    {
        return [
            'id' => 'token-1',
            'submission_id' => 'sub-1',
            'step_id' => 'step-1',
            'step_label' => 'Validation',
            'form_id' => 'form-1',
            'form_label' => 'Formulaire',
            'email' => 'rh@test.fr',
            'data' => '{"prenom":"Jean","nom":"Dupont"}',
            'closed_at' => null,
            'status' => 'en_cours',
            'allow_global_step_validation' => $allowGlobal,
        ];
    }

    public function testGlobalButtonIsHiddenWhenFormOptionIsDisabled(): void
    {
        $html = $this->render($this->baseResult(0));

        self::assertStringNotContainsString('Valider pour toute l\'étape', $html);
        self::assertStringContainsString('value="valider"', $html);
    }

    public function testGlobalButtonIsShownWhenFormOptionIsEnabledAndStepIsMultiRecipient(): void
    {
        $html = $this->render($this->baseResult(1));

        self::assertStringContainsString('Valider pour toute l\'étape', $html);
        self::assertStringContainsString('value="valider_etape"', $html);
    }
}