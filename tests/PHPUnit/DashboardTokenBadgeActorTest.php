<?php

declare(strict_types=1);

namespace App\Tests;

use App\Render\DashboardTableRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Badge de token du tableau de bord (traçabilité acteur).
 *
 * Le badge doit distinguer explicitement :
 *  - le destinataire de la boîte (`tokens.email`) ;
 *  - la personne qui a réellement validé (`tokens.done_by` ou
 *    `validations[].done_by` pour une étape validée globalement).
 *
 * Aucune valeur n'est inventée : un token traité sans acteur affiche
 * « Validateur non renseigné ». Aucun token brut n'est exposé.
 */
final class DashboardTokenBadgeActorTest extends TestCase
{
    /**
     * @param array<string, mixed> $row
     * @param list<array<string, mixed>> $tokens
     */
    private function html(array $row, array $tokens): string
    {
        return (new DashboardTableRenderer())->table([$row], ['sub-1' => $tokens]);
    }

    /** @return array<string, mixed> */
    private function row(string $data = '{"prenom":"Jean","nom":"Dupont"}'): array
    {
        return [
            'id' => 'sub-1', 'form_id' => 'form-1', 'data' => $data,
            'submitted_by' => 'agent@example.org', 'submitted_at' => '2026-12-20',
            'closed_at' => null, 'status' => 'en_cours', 'admin_comment' => '',
            'form_label' => 'Test', 'form_slug' => 'test', 'deadline_field' => '',
        ];
    }

    /** @return array<string, mixed> */
    private function token(string $id, string $stepId, string $label, string $email, ?string $doneAt, ?string $doneBy, int $ordre = 1): array
    {
        return [
            'submission_id' => 'sub-1', 'id' => $id, 'token' => 'tok-secret-a-ne-pas-afficher',
            'relance_count' => 0, 'expires_at' => null, 'email' => $email,
            'done_at' => $doneAt, 'done_by' => $doneBy, 'sent_at' => '2026-12-20',
            'step_id' => $stepId, 'label' => $label, 'step_label' => $label, 'ordre' => $ordre,
        ];
    }

    public function testValidatedBadgeShowsRecipientAndRealActorSeparately(): void
    {
        $html = $this->html($this->row(), [
            $this->token('t1', 's1', 'Validation ESIC', 'boite@example.org', '2026-12-21 10:00:00', 'alice@example.org'),
            $this->token('t2', 's1', 'Validation ESIC', 'second@example.org', null, null),
        ]);

        self::assertStringContainsString('Destinée à :', $html);
        self::assertStringContainsString('boite', $html);
        self::assertStringContainsString('Validée par :', $html);
        self::assertStringContainsString('alice', $html);
        self::assertStringNotContainsString('Validateur non renseigné', $html);
        self::assertStringNotContainsString('tok-secret-a-ne-pas-afficher', $html);
    }

    public function testProcessedLegacyTokenWithoutActorShowsUnknownValidatorNotEmptyOrMailbox(): void
    {
        $html = $this->html($this->row(), [
            $this->token('t1', 's1', 'Validation ESIC', 'boite@example.org', '2026-12-21 10:00:00', null),
        ]);

        self::assertStringContainsString('Destinée à :', $html);
        self::assertStringContainsString('Validée par :', $html);
        self::assertStringContainsString('Validateur non renseigné', $html);
        self::assertStringNotContainsString('Validée par : </span>', $html);
    }

    public function testGloballyClosedStepWithoutAnyRemainingTokenStillRendersBadge(): void
    {
        $data = json_encode(['prenom' => 'Jean', 'nom' => 'Dupont', 'validations' => [
            ['action' => 'valider_etape', 'scope' => 'global', 'step_id' => 's2', 'step_label' => 'Validation ESIC', 'done_by' => 'bob@example.org', 'date' => '2026-12-21 11:00:00'],
        ]], JSON_THROW_ON_ERROR);

        // findBySubmissionIds exclut les tokens invalidés : aucun groupe pour s2.
        $html = (new DashboardTableRenderer())->table([$this->row($data)], ['sub-1' => []]);

        self::assertStringContainsString('token-ok', $html);
        self::assertStringContainsString('Validation ESIC', $html);
        self::assertStringContainsString('Validée par :', $html);
        self::assertStringContainsString('bob', $html);
        self::assertStringNotContainsString('Validateur non renseigné', $html);
    }

    public function testGloballyClosedStepUsesClosureActorAndNeverAnInvalidatedTokenAsValidatedByRecipient(): void
    {
        $data = json_encode(['prenom' => 'Jean', 'nom' => 'Dupont', 'validations' => [
            ['action' => 'valider_etape', 'scope' => 'global', 'step_id' => 's2', 'step_label' => 'Validation ESIC', 'done_by' => 'bob@example.org', 'date' => '2026-12-21 11:00:00'],
        ]], JSON_THROW_ON_ERROR);

        $html = $this->html($this->row($data), [
            $this->token('t3', 's2', 'Validation ESIC', 'rh@example.org', null, null, 2),
        ]);

        self::assertStringContainsString('token-ok', $html);
        self::assertStringContainsString('Validation ESIC', $html);
        self::assertStringContainsString('Destinée à :', $html);
        self::assertStringContainsString('rh', $html);
        self::assertStringContainsString('Validée par :', $html);
        self::assertStringContainsString('bob', $html);
        self::assertStringNotContainsString('Validateur non renseigné', $html);
        self::assertStringNotContainsString('tok-secret-a-ne-pas-afficher', $html);
    }
}