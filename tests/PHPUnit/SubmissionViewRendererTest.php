<?php
declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use App\Render\SubmissionViewRenderer;

/**
 * Tests unitaires pour SubmissionViewRenderer.
 *
 * Vérifie que le HTML produit contient les bonnes classes CSS
 * correspondant au fichier lib/submission_view_page.css.
 */
final class SubmissionViewRendererTest extends TestCase
{
    private SubmissionViewRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new SubmissionViewRenderer();
    }

    // ── renderWorkflowDiagram: structure HTML ───────────────────

    public function testRenderWorkflowDiagramReturnsHtmlWithFlowContainer(): void
    {
        $steps = [
            ['step_status' => 'validated', 'step_label' => 'Directeur', 'ordre' => 1, 'tokens' => []],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('class="workflow-diagram"', $html);
        self::assertStringContainsString('class="wf-flow"', $html);
    }

    public function testRenderWorkflowDiagramContainsCardTitle(): void
    {
        $steps = [];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('Circuit de validation', $html);
    }

    // ── CSS classes: validated ──────────────────────────────────

    public function testRenderWorkflowDiagramUsesValidatedClassForDoneSteps(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Étape 1',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'a@test.com', 'done_at' => '2025-01-01 10:00:00', 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('class="wf-step validated"', $html);
        self::assertStringNotContainsString('class="wf-step done"', $html);
    }

    // ── CSS classes: current ────────────────────────────────────

    public function testRenderWorkflowDiagramUsesCurrentClassForPendingSteps(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'Validation',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'b@test.com', 'done_at' => null, 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('class="wf-step current"', $html);
    }

    // ── CSS classes: upcoming ───────────────────────────────────

    public function testRenderWorkflowDiagramUsesUpcomingClassForFutureSteps(): void
    {
        $steps = [
            [
                'step_status' => 'upcoming',
                'step_label'  => 'À venir',
                'ordre'       => 2,
                'tokens'      => [],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('class="wf-step upcoming"', $html);
    }

    // ── CSS classes: refused ────────────────────────────────────

    public function testRenderWorkflowDiagramUsesRefusedClassWhenCurrentAndRefused(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'Rejetée',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'c@test.com', 'done_at' => null, 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'refuse');
        self::assertStringContainsString('class="wf-step refused"', $html);
    }

    // ── Sub-elements: wf-ordre, wf-label, wf-validators ────────

    public function testRenderWorkflowDiagramContainsOrdreLabelValidators(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Directeur',
                'ordre'       => 3,
                'tokens'      => [
                    ['email' => 'd@test.com', 'done_at' => '2025-01-01', 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('class="wf-ordre"', $html);
        self::assertStringContainsString('Étape 3', $html);
        self::assertStringContainsString('class="wf-label"', $html);
        self::assertStringContainsString('Directeur', $html);
        self::assertStringContainsString('class="wf-validators"', $html);
    }

    // ── No legacy classes ───────────────────────────────────────

    public function testRenderWorkflowDiagramDoesNotUseLegacyClasses(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Test',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'e@test.com', 'done_at' => '2025-01-01', 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        // Vérifie que les anciennes classes CSS ne sont pas utilisées
        self::assertStringNotContainsString('wf-step-label', $html);
        self::assertStringNotContainsString('wf-step-detail', $html);
    }

    // ── Step label escaping ─────────────────────────────────────

    public function testRenderWorkflowDiagramEscapesStepLabel(): void
    {
        $steps = [
            [
                'step_status' => 'upcoming',
                'step_label'  => '<script>alert(1)</script>',
                'ordre'       => 1,
                'tokens'      => [],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    // ── Connector between steps ─────────────────────────────────

    public function testRenderWorkflowDiagramShowsConnectorBetweenSteps(): void
    {
        $steps = [
            ['step_status' => 'validated', 'step_label' => 'A', 'ordre' => 1, 'tokens' => []],
            ['step_status' => 'current', 'step_label' => 'B', 'ordre' => 2, 'tokens' => []],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('class="wf-connector"', $html);
        self::assertStringContainsString('→', $html);
    }

    // ── No connector before first step ──────────────────────────

    public function testRenderWorkflowDiagramNoConnectorBeforeFirstStep(): void
    {
        $steps = [
            ['step_status' => 'validated', 'step_label' => 'A', 'ordre' => 1, 'tokens' => []],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringNotContainsString('wf-connector', $html);
    }

    // ── Token icons ─────────────────────────────────────────────

    public function testRenderWorkflowDiagramShowsCheckIconForDoneTokens(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'OK',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'done@test.com', 'done_at' => '2025-01-01 10:00:00', 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('wf-check', $html);
    }

    public function testRenderWorkflowDiagramShowsPendingIconForCurrentTokens(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'En cours',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'pending@test.com', 'done_at' => null, 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('wf-pending', $html);
    }

    // ── Relance count ───────────────────────────────────────────

    public function testRenderWorkflowDiagramShowsRelanceCount(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'Relancé',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'relance@test.com', 'done_at' => null, 'relance_count' => 3],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('3 rappels', $html);
    }

    // ── Empty step: waiting message ─────────────────────────────

    public function testRenderWorkflowDiagramShowsWaitingMessageForEmptySteps(): void
    {
        $steps = [
            [
                'step_status' => 'upcoming',
                'step_label'  => 'Vide',
                'ordre'       => 1,
                'tokens'      => [],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('En attente de démarrage', $html);
    }

    // ── Multiple steps: full structure ──────────────────────────

    // ── REGRESSION: step_label/step_id keys (not label/id) ─────

    public function testRenderWorkflowDiagramUsesStepLabelKeyNotLabel(): void
    {
        // Regression: AdminFormsController & FormPreviewController used $ws['label']
        // instead of $ws['step_label']. The renderer must consume step_label.
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Direction',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'a@test.com', 'done_at' => '2025-01-01', 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('Direction', $html);
        self::assertStringContainsString('class="wf-label"', $html);
    }

    public function testRenderWorkflowDiagramDoesNotRequireLabelOrIdKey(): void
    {
        // Regression: code accessing $ws['label'] or $ws['id'] would crash
        // when only step_label/step_id are present in the array.
        // Verify renderer does NOT access a key called 'label' or 'id'.
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'Test',
                'ordre'       => 1,
                'tokens'      => [],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('Test', $html);
    }

    // ── REGRESSION: urlencode null TypeError ───────────────────

    public function testRenderWorkflowDiagramWithNullInStepLabel(): void
    {
        // Regression: PHP 8.1+ rejects null to urlencode(). Renderers must
        // not pass null to urlencode even if data is malformed.
        $steps = [
            [
                'step_status' => 'upcoming',
                'step_label'  => '',
                'ordre'       => 1,
                'tokens'      => [],
            ],
        ];
        // Should not throw TypeError even with empty label
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertIsString($html);
    }

    // ── REGRESSION: no legacy class wf-step-label in renderer ──

    public function testRenderWorkflowDiagramNeverEmitsWfStepLabelClass(): void
    {
        // Regression: AdminFormsController used class="wf-step-label"
        // instead of class="wf-label". Renderer must never emit the legacy class.
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Chef de service',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'x@test.com', 'done_at' => '2025-01-01', 'relance_count' => 0],
                ],
            ],
            [
                'step_status' => 'current',
                'step_label'  => 'Directeur',
                'ordre'       => 2,
                'tokens'      => [
                    ['email' => 'y@test.com', 'done_at' => null, 'relance_count' => 0],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringNotContainsString('wf-step-label', $html);
        self::assertStringContainsString('class="wf-label"', $html);
    }

    // ── Multiple steps: full structure ──────────────────────────

    public function testRenderWorkflowDiagramMultipleSteps(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'Directeur',
                'ordre'       => 1,
                'tokens'      => [
                    ['email' => 'a@test.com', 'done_at' => '2025-01-01', 'relance_count' => 0],
                ],
            ],
            [
                'step_status' => 'current',
                'step_label'  => 'Contrôleur',
                'ordre'       => 2,
                'tokens'      => [
                    ['email' => 'b@test.com', 'done_at' => null, 'relance_count' => 1],
                ],
            ],
            [
                'step_status' => 'upcoming',
                'step_label'  => 'Comptable',
                'ordre'       => 3,
                'tokens'      => [],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');

        // Les 3 étapes avec les bonnes classes
        self::assertStringContainsString('class="wf-step validated"', $html);
        self::assertStringContainsString('class="wf-step current"', $html);
        self::assertStringContainsString('class="wf-step upcoming"', $html);

        // Les labels
        self::assertStringContainsString('Directeur', $html);
        self::assertStringContainsString('Contrôleur', $html);
        self::assertStringContainsString('Comptable', $html);

        // Les connecteurs (2 entre 3 étapes)
        preg_match_all('/wf-connector/', $html, $connectors);
        self::assertCount(2, $connectors[0]);

        // La relance
        self::assertStringContainsString('1 rappel', $html);

        // Le message d'attente pour l'étape vide
        self::assertStringContainsString('En attente de démarrage', $html);
    }

    // ── Tooltips workflow ────────────────────────────────────────

    public function testRenderWorkflowCheckTooltipShowsValidatorAndDate(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'OK',
                'ordre'       => 1,
                'tokens'      => [
                    [
                        'email' => 'done@test.com',
                        'done_at' => '2025-06-15 14:30:00',
                        'sent_at' => '2025-06-10 09:00:00',
                        'relance_count' => 0,
                        'relance_at' => null,
                        'expires_at' => null,
                    ],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('title="', $html);
        self::assertStringContainsString('done@test.com', $html);
        self::assertStringContainsString('15/06/2025', $html);
    }

    public function testRenderWorkflowCheckTooltipShowsRelanceDetails(): void
    {
        $steps = [
            [
                'step_status' => 'validated',
                'step_label'  => 'OK',
                'ordre'       => 1,
                'tokens'      => [
                    [
                        'email' => 'done@test.com',
                        'done_at' => '2025-06-15 14:30:00',
                        'sent_at' => '2025-06-10 09:00:00',
                        'relance_count' => 2,
                        'relance_at' => '2025-06-14 10:00:00',
                        'expires_at' => null,
                    ],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'valide');
        self::assertStringContainsString('2 rappels', $html);
        self::assertStringContainsString('14/06/2025', $html);
    }

    public function testRenderWorkflowPendingTooltipShowsEmailDateAndExpiry(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'En cours',
                'ordre'       => 1,
                'tokens'      => [
                    [
                        'email' => 'pending@test.com',
                        'done_at' => null,
                        'sent_at' => '2025-06-10 09:00:00',
                        'relance_count' => 0,
                        'relance_at' => null,
                        'expires_at' => '2025-06-24 09:00:00',
                    ],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('title="', $html);
        self::assertStringContainsString('10/06/2025', $html);
        self::assertStringContainsString('24/06/2025', $html);
    }

    public function testRenderWorkflowPendingTooltipShowsRelanceWithLastDate(): void
    {
        $steps = [
            [
                'step_status' => 'current',
                'step_label'  => 'En cours',
                'ordre'       => 1,
                'tokens'      => [
                    [
                        'email' => 'pending@test.com',
                        'done_at' => null,
                        'sent_at' => '2025-06-10 09:00:00',
                        'relance_count' => 1,
                        'relance_at' => '2025-06-18 11:00:00',
                        'expires_at' => '2025-06-24 09:00:00',
                    ],
                ],
            ],
        ];
        $html = $this->renderer->renderWorkflowDiagram($steps, 'en_cours');
        self::assertStringContainsString('1 rappel', $html);
        self::assertStringContainsString('18/06/2025', $html);
    }

    // ── Fiche verticale regroupée des informations recueillies ──
    //     (v10.42.60 — un bandeau par `card_group`, une seule colonne,
    //      traçabilité uniquement dans un tooltip CSS)

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, array{card_group?: string, label?: string}> $fieldInfo
     */
    private function renderValidatorData(array $rows, array $fieldInfo = [], bool $canEdit = false, string $subId = ''): string
    {
        return $this->renderer->renderValidatorData($rows, $fieldInfo, $canEdit, $subId);
    }

    public function testRenderValidatorDataFormatsFilledAtUtcToParis(): void
    {
        $previousTz = date_default_timezone_get();
        // Fuseau serveur volontairement non-Paris : la conversion doit venir du
        // helper (UTC explicite → Europe/Paris), pas du fuseau par défaut.
        date_default_timezone_set('UTC');
        try {
            $rows = [[
                'field_name'      => 'champ',
                'field_label'     => 'Champ',
                'value'           => 'valeur',
                'filled_by_email' => 'validateur@test.fr',
                'filled_at'       => '2024-01-15 10:30:00', // UTC
            ]];

            $html = $this->renderValidatorData($rows);

            self::assertStringContainsString(
                '15/01/2024 à 11:30',
                $html,
                'filled_at UTC doit être affiché en heure de Paris via formatDateTimeFr().'
            );
            self::assertStringNotContainsString(
                '2024-01-15 10:30:00',
                $html,
                'L\'ISO brut de filled_at ne doit jamais être affiché.'
            );
        } finally {
            date_default_timezone_set($previousTz);
        }
    }

    public function testRenderValidatorDataUsesReadableQuestionAnswerPresentation(): void
    {
        $html = $this->renderValidatorData([[
            'field_name'      => 'situation',
            'field_label'     => 'Quelle est votre situation ?',
            'value'           => 'En activité',
            'filled_by_email' => 'validateur@test.fr',
            'step_label'      => 'Instruction administrative',
            'filled_at'       => '2024-01-15 10:30:00',
        ]]);

        self::assertStringContainsString('Informations recueillies pendant l’instruction', $html);

        // Hiérarchie : le libellé au-dessus (discret), la valeur en avant.
        self::assertStringContainsString('class="validator-question"', $html);
        self::assertStringContainsString('Quelle est votre situation ?', $html);
        self::assertStringContainsString('class="validator-answer-value">En activité', $html);

        // Les mots « Question » / « Réponse » ne sont plus affichés.
        self::assertStringNotContainsString('validator-data-caption', $html);
        self::assertStringNotContainsString('validator-answer-label', $html);
        self::assertStringNotContainsString('>Question<', $html);
        self::assertStringNotContainsString('>Réponse<', $html);

        // Plus de double colonnage : aucune grille à deux colonnes ni tableau.
        self::assertStringNotContainsString('class="data-grid"', $html);
        self::assertStringNotContainsString('<table', $html);

        self::assertStringNotContainsString('Données validateur', $html);
    }

    public function testRenderValidatorDataGroupsByCardGroupInAppearanceOrder(): void
    {
        $rows = [
            ['field_name' => 'nom', 'field_label' => 'Nom', 'value' => 'Dupont', 'filled_by_email' => 'v@test.fr'],
            ['field_name' => 'direction', 'field_label' => 'Direction', 'value' => 'SG', 'filled_by_email' => 'v@test.fr'],
            ['field_name' => 'prenom', 'field_label' => 'Prénom', 'value' => 'Jean', 'filled_by_email' => 'v@test.fr'],
        ];
        $fieldInfo = [
            'nom'       => ['label' => 'Nom', 'card_group' => 'Identité'],
            'prenom'    => ['label' => 'Prénom', 'card_group' => 'Identité'],
            'direction' => ['label' => 'Direction', 'card_group' => 'Affectation'],
        ];

        $html = $this->renderValidatorData($rows, $fieldInfo);

        // Un seul bandeau par groupe, dans l'ordre d'apparition.
        self::assertSame(2, substr_count($html, 'class="validator-group"'));
        self::assertSame(1, substr_count($html, '<h3 class="validator-group-title">Identité</h3>'));
        self::assertSame(1, substr_count($html, '<h3 class="validator-group-title">Affectation</h3>'));

        $identitePos    = strpos($html, 'validator-group-title">Identité');
        $affectationPos = strpos($html, 'validator-group-title">Affectation');
        self::assertIsInt($identitePos);
        self::assertIsInt($affectationPos);
        self::assertLessThan($affectationPos, $identitePos, 'Les groupes suivent leur ordre d’apparition.');

        // L'ordre des réponses du formulaire est conservé à l'intérieur du groupe.
        $jeanPos = strpos($html, 'Jean');
        $sgPos   = strpos($html, 'SG');
        self::assertIsInt($jeanPos);
        self::assertIsInt($sgPos);
        self::assertLessThan($sgPos, $jeanPos);

        // Aucune réponse ne se retrouve hors de son groupe : `Dupont` (Identité)
        // est bien avant le bandeau `Affectation`.
        $dupontPos = strpos($html, 'Dupont');
        self::assertIsInt($dupontPos);
        self::assertLessThan($affectationPos, $dupontPos);

        self::assertStringNotContainsString('Général', $html);
    }

    public function testRenderValidatorDataFallsBackToGeneralGroupWhenCardGroupIsMissing(): void
    {
        $rows = [
            ['field_name' => 'a', 'field_label' => 'A', 'value' => '1'],
            ['field_name' => 'b', 'field_label' => 'B', 'value' => '2'],
        ];
        // `a` : card_group vide (espaces) ; `b` : aucune métadonnée de champ.
        $fieldInfo = ['a' => ['label' => 'A', 'card_group' => '  ']];

        $html = $this->renderValidatorData($rows, $fieldInfo);

        self::assertStringContainsString('<h3 class="validator-group-title">Général</h3>', $html);
        self::assertSame(1, substr_count($html, 'class="validator-group"'), 'Un seul groupe de repli.');
        self::assertStringNotContainsString('<h3 class="validator-group-title"></h3>', $html);
    }

    public function testRenderValidatorDataKeepsTraceabilityOnlyInsideTooltip(): void
    {
        $html = $this->renderValidatorData([[
            'field_name'      => 'situation',
            'field_label'     => 'Situation',
            'value'           => 'En activité',
            'filled_by_email' => 'validateur@test.fr',
            'step_label'      => 'Instruction administrative',
            'filled_at'       => '2024-01-15 10:30:00',
        ]]);

        // Déclencheur explicite, focusable, sans JavaScript.
        self::assertStringContainsString('class="validator-trace-trigger"', $html);
        self::assertStringContainsString('tabindex="0"', $html);
        self::assertStringContainsString('role="tooltip"', $html);
        self::assertStringContainsString('aria-label="Traçabilité de la réponse"', $html);

        // Le panneau est relié au déclencheur par aria-describedby + id.
        self::assertMatchesRegularExpression('/aria-describedby="(validator-trace-\d+)"/', $html);
        $m = [];
        preg_match('/aria-describedby="([^"]+)"/', $html, $m);
        $traceId = $m[1] ?? '';
        self::assertNotSame('', $traceId);
        self::assertStringContainsString('id="' . $traceId . '"', $html);
        self::assertMatchesRegularExpression('/id="' . preg_quote($traceId, '/') . '" role="tooltip"/', $html);

        // La traçabilité complète est dans le tooltip, une seule fois.
        self::assertSame(1, substr_count($html, 'Renseigné par'));
        self::assertStringContainsString('le 15/01/2024 à 11:30', $html);
        self::assertStringContainsString('Instruction administrative', $html);
    }

    public function testRenderValidatorDataKeepsEditFormInEditMode(): void
    {
        $html = $this->renderValidatorData(
            [['field_name' => 'situation', 'field_label' => 'Situation', 'value' => 'En activité']],
            [],
            true,
            'sub-1',
        );

        self::assertStringContainsString('<form method="POST"', $html);
        self::assertStringContainsString('name="action" value="update_validator_field"', $html);
        self::assertStringContainsString('name="sub_id" value="sub-1"', $html);
        self::assertStringContainsString('name="field_name" value="situation"', $html);
        self::assertStringContainsString('name="value" value="En activité"', $html);
        self::assertStringContainsString('Modifier', $html);
        self::assertStringNotContainsString('validator-answer-value', $html);
    }

    public function testRenderValidatorDataOmitsEmptyTraceabilityDetailsAndEscapesValues(): void
    {
        $html = $this->renderValidatorData([[
            'field_name' => 'commentaire',
            'field_label' => '<Question>',
            'value' => '<script>alert(1)</script>',
        ]]);

        self::assertStringContainsString('&lt;Question&gt;', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('Renseigné par', $html);
        self::assertStringNotContainsString('— étape :', $html);
        // Aucune métadonnée → aucune icône, aucun tooltip vide.
        self::assertStringNotContainsString('validator-trace-trigger', $html);
        self::assertStringNotContainsString('role="tooltip"', $html);
    }

    public function testRenderValidatorDataEscapesGroupAndLabel(): void
    {
        $html = $this->renderValidatorData(
            [['field_name' => 'x', 'field_label' => 'Champ', 'value' => 'v']],
            ['x' => ['label' => 'Champ <b>', 'card_group' => 'Groupe <script>']],
        );

        self::assertStringContainsString('<h3 class="validator-group-title">Groupe &lt;script&gt;</h3>', $html);
        self::assertStringContainsString('Champ &lt;b&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }
}
