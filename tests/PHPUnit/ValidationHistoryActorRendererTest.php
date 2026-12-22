<?php

declare(strict_types=1);

namespace App\Tests;

use App\Enum\ValidationAction;
use App\Render\DashboardTableRenderer;
use App\Render\MySubmissionsRenderer;
use App\Render\SubmissionViewRenderer;
use App\Render\ValidationHistoryPresenter;
use PHPUnit\Framework\TestCase;

/**
 * Traçabilité de l'acteur validateur dans les écrans d'historique.
 *
 * Couvre les cas de validation globale d'étape ajoutés à la traçabilité :
 *  - `renderValidationHistory` classe `validation_step_global`/`valider_etape`
 *    (scope global) comme un succès, affiche le libellé d'étape et l'acteur
 *    `done_by`, jamais un email vide ni un token_id ;
 *  - le détail du dashboard (submission_detail) fait de même ;
 *  - le diagramme de workflow conserve l'état validé et le wf-check d'une
 *    étape clôturée globalement malgré des tokens invalidés (done_at NULL) ;
 *  - le title du wf-check contient la date de réponse ET l'acteur ;
 *  - les tooltips « Mes demandes » gardent le destinataire de la boîte dans
 *    sub-tip-who et ajoutent l'acteur réel dans sub-tip-meta.
 *
 * Aucun de ces tests ne remplace la personne par la boîte fonctionnelle.
 */
final class ValidationHistoryActorRendererTest extends TestCase
{
    private const string ACTOR = 'marie.dupont@test.fr';
    private const string MAILBOX = 'boite.dsi@test.fr';

    // ── Historique du détail de soumission ───────────────────────

    public function testRenderValidationHistoryClassifiesAuditGlobalActionAsSuccess(): void
    {
        $html = (new SubmissionViewRenderer())->renderValidationHistory([
            'validations' => [[
                'action'     => ValidationAction::AUDIT_GLOBAL,
                'step_label' => 'RH',
                'done_by'    => self::ACTOR,
                'date'       => '2026-12-21 09:00:00',
            ]],
        ]);

        self::assertStringContainsString('Étape validée globalement', $html);
        self::assertStringContainsString('RH', $html);
        self::assertStringContainsString(self::ACTOR, $html);
        self::assertStringContainsString('text-valide', $html);
        self::assertStringNotContainsString('text-refuse', $html);
        self::assertStringNotContainsString('Refusé', $html);
    }

    public function testRenderValidationHistoryGlobalNeverEmitsEmptyEmailOrTokenId(): void
    {
        $html = (new SubmissionViewRenderer())->renderValidationHistory([
            'validations' => [[
                'action'     => ValidationAction::ValiderEtape->value,
                'scope'      => ValidationAction::GLOBAL_SCOPE,
                'step_id'    => 's1',
                'step_label' => 'RH',
                'token_id'   => 'token-secret-a-ne-pas-afficher',
                'done_by'    => self::ACTOR,
                'date'       => '2026-12-21 09:00:00',
            ]],
        ]);

        self::assertStringContainsString('Traité par', $html);
        self::assertStringContainsString(self::ACTOR, $html);
        self::assertStringNotContainsString('token-secret-a-ne-pas-afficher', $html);
        // Aucun destinataire vide : pas de « étape — » ni de séparateur orphelin.
        self::assertStringNotContainsString('RH —', $html);
        self::assertDoesNotMatchRegularExpression('/—\s*<\/div>/', $html);
    }

    public function testRenderValidationHistoryKeepsMailboxAndActorSeparate(): void
    {
        $html = (new SubmissionViewRenderer())->renderValidationHistory([
            'validations' => [[
                'action'     => ValidationAction::Valider->value,
                'step_label' => 'DSI',
                'email'      => self::MAILBOX,
                'done_by'    => self::ACTOR,
                'date'       => '2026-12-21 09:00:00',
            ]],
        ]);

        self::assertStringContainsString(self::MAILBOX, $html);
        self::assertStringContainsString(self::ACTOR, $html);
        self::assertStringContainsString('Action effectuée par', $html);
    }

    public function testRenderValidationHistoryLegacyEntryWithoutActorHasNoActorLine(): void
    {
        $html = (new SubmissionViewRenderer())->renderValidationHistory([
            'validations' => [[
                'action'     => ValidationAction::Valider->value,
                'step_label' => 'DSI',
                'email'      => self::MAILBOX,
                'date'       => '2026-12-21 09:00:00',
            ]],
        ]);

        self::assertStringContainsString(self::MAILBOX, $html);
        self::assertStringNotContainsString('Action effectuée par', $html);
        self::assertStringNotContainsString(ValidationHistoryPresenter::UNKNOWN_ACTOR, $html);
    }

    // ── Détail du dashboard (submission_detail) ──────────────────

    public function testSubmissionDetailClassifiesGlobalActionAndShowsActor(): void
    {
        $html = (new DashboardTableRenderer())->submissionDetail(
            ['validations' => [[
                'action'     => ValidationAction::AUDIT_GLOBAL,
                'step_label' => 'RH',
                'token_id'   => 'token-secret-a-ne-pas-afficher',
                'done_by'    => self::ACTOR,
                'date'       => '2026-12-21 09:00:00',
            ]]],
            'valide',
            [],
            ['id' => 'sub1'],
        );

        self::assertStringContainsString('Étape validée globalement', $html);
        self::assertStringContainsString('RH', $html);
        self::assertStringContainsString(self::ACTOR, $html);
        self::assertStringContainsString('Traité par', $html);
        self::assertStringNotContainsString('Refusé', $html);
        self::assertStringNotContainsString('token-secret-a-ne-pas-afficher', $html);
    }

    // ── Diagramme de workflow ────────────────────────────────────

    public function testRenderWorkflowDiagramGlobalClosureShowsValidatedStateDespiteInvalidatedTokens(): void
    {
        $steps = [[
            'step_id'     => 's1',
            'step_status' => 'upcoming',
            'step_label'  => 'RH',
            'ordre'       => 1,
            'tokens'      => [],
        ]];
        $closures = [
            's1' => ['actor' => self::ACTOR, 'closed_at' => '2026-12-21 09:00:00'],
        ];

        $html = (new SubmissionViewRenderer())->renderWorkflowDiagram($steps, 'en_cours', $closures);

        self::assertStringContainsString('class="wf-step validated"', $html);
        self::assertStringContainsString('wf-check', $html);
        self::assertStringNotContainsString('En attente de démarrage', $html);
        // Le title du check porte la date de décision ET l'acteur.
        self::assertStringContainsString('21/12/2026', $html);
        self::assertStringContainsString('Traité par ' . self::ACTOR, $html);
    }

    public function testRenderWorkflowDiagramTokenTitleKeepsMailboxAndAddsActor(): void
    {
        $steps = [[
            'step_id'     => 's1',
            'step_status' => 'validated',
            'step_label'  => 'DSI',
            'ordre'       => 1,
            'tokens'      => [[
                'email'         => self::MAILBOX,
                'done_by'       => self::ACTOR,
                'done_at'       => '2026-12-21 09:00:00',
                'relance_count' => 0,
            ]],
        ]];

        $html = (new SubmissionViewRenderer())->renderWorkflowDiagram($steps, 'valide');

        self::assertStringContainsString(self::MAILBOX, $html);
        self::assertStringContainsString('Réponse le 21/12/2026', $html);
        self::assertStringContainsString('Traité par ' . self::ACTOR, $html);
        // L'acteur ne remplace jamais la boîte notifiée.
        self::assertStringNotContainsString('>' . self::ACTOR . '</span>', $html);
    }

    // ── Mes demandes : tooltip de statut, validation box, sablier ─

    public function testMySubmissionsRecognizesGlobalEventInStatusTipAndValidationBox(): void
    {
        $html = MySubmissionsRenderer::content(
            [$this->submissionWithValidations('valide', [[
                'action'     => ValidationAction::ValiderEtape->value,
                'scope'      => ValidationAction::GLOBAL_SCOPE,
                'step_id'    => 's1',
                'step_label' => 'RH',
                'token_id'   => 'token-secret-a-ne-pas-afficher',
                'done_by'    => self::ACTOR,
                'date'       => '2026-12-21 09:00:00',
            ]])],
            'tous', 1, 0, 1, 0, 0, '', [],
        );

        self::assertStringContainsString('validation-box', $html);
        self::assertStringContainsString('Validée le :', $html);
        self::assertStringContainsString('21/12/2026', $html);
        self::assertStringContainsString('Validée par :', $html);
        self::assertStringContainsString(self::ACTOR, $html);
        // Tooltip de statut : même décision globale reconnue comme succès.
        self::assertStringContainsString('sub-tip-line', $html);
        self::assertStringContainsString('Validée le 21/12/2026', $html);
        self::assertStringNotContainsString('token-secret-a-ne-pas-afficher', $html);
        self::assertStringNotContainsString('Validée par :</strong>  (', $html);
    }

    public function testMySubmissionsStepTipKeepsMailboxAndAddsValidatorActor(): void
    {
        $doneAt = '2026-12-21 09:00:00';
        $submission = $this->submissionWithValidations('en_cours', [[
            'action'     => ValidationAction::Valider->value,
            'step_label' => 'DSI',
            'email'      => self::MAILBOX,
            'done_by'    => self::ACTOR,
            'date'       => $doneAt,
        ]]);
        $submission['workflow_steps'] = [[
            'step_id'     => 's1',
            'step_label'  => 'DSI',
            'step_status' => 'validated',
            'step_detail' => '',
            'tokens'      => [[
                'email'         => self::MAILBOX,
                'done_at'       => $doneAt,
                'relance_count' => 0,
            ]],
        ]];

        $html = MySubmissionsRenderer::content([$submission], 'tous', 1, 1, 0, 0, 0, '', []);

        self::assertStringContainsString('class="sub-tip-who"', $html);
        self::assertStringContainsString(self::MAILBOX, $html);
        self::assertStringContainsString('sub-tip-meta', $html);
        self::assertStringContainsString('Traité par ' . self::ACTOR, $html);
    }

    // ── Présentateur : repli clôture globale depuis les validations ─

    public function testClosuresFromValidationsExposeGlobalStepActorAndDate(): void
    {
        $closures = ValidationHistoryPresenter::closuresFromValidations([
            ['action' => ValidationAction::AUDIT_GLOBAL, 'step_id' => 's1', 'done_by' => self::ACTOR, 'date' => '2026-12-21 09:00:00'],
            ['action' => ValidationAction::Valider->value, 'step_id' => 's2', 'email' => self::MAILBOX],
            ['action' => ValidationAction::ValiderEtape->value, 'scope' => ValidationAction::GLOBAL_SCOPE, 'step_id' => 's3', 'done_by' => ''],
        ]);

        self::assertSame(
            ['s1' => ['actor' => self::ACTOR, 'closed_at' => '2026-12-21 09:00:00'], 's3' => ['actor' => null, 'closed_at' => '']],
            $closures,
        );
    }

    public function testCancelledSubmissionUsesRecordedCallerAsActorWithoutMailboxConfusion(): void
    {
        $cancelled = [[
            'action'      => ValidationAction::Annule->value,
            'step_label'  => 'Annulation',
            'email'       => self::ACTOR,
            'commentaire' => 'Soumission annulée',
            'date'        => '2026-12-21 10:00:00',
        ]];

        $history = (new SubmissionViewRenderer())->renderValidationHistory(['validations' => $cancelled]);
        self::assertStringContainsString('Action effectuée par', $history);
        self::assertStringContainsString(self::ACTOR, $history);
        self::assertStringNotContainsString(ValidationHistoryPresenter::UNKNOWN_VALIDATOR, $history);

        $my = MySubmissionsRenderer::content(
            [$this->submissionWithValidations('annule', $cancelled)],
            'tous', 1, 0, 0, 0, 0, '', [],
        );
        self::assertStringContainsString('Annulée le 21/12/2026', $my);
        self::assertStringContainsString(self::ACTOR, $my);
        self::assertStringNotContainsString('Validateur non renseigné', $my);
    }

    /**
     * @param list<array<string, mixed>> $validations
     * @return array<string, mixed>
     */
    private function submissionWithValidations(string $status, array $validations): array
    {
        return [
            'id'            => 'sub1',
            'form_id'       => 'f1',
            'form_label'    => 'Test',
            'form_slug'     => 'test',
            'data'          => json_encode([
                'prenom'      => 'Jean',
                'nom'         => 'Dupont',
                'validations' => $validations,
            ], JSON_THROW_ON_ERROR),
            'status'          => $status,
            'submitted_at'    => '2026-12-20 09:00:00',
            'deadline_field'  => '',
            'admin_comment'   => '',
            'progress_pct'    => 100,
            'progress_done'   => 1,
            'progress_total'  => 1,
            'tokens'          => [],
            'workflow_steps'  => [[
                'step_id'     => 's1',
                'step_label'  => 'RH',
                'step_status' => 'validated',
                'step_detail' => '',
            ]],
        ];
    }
}