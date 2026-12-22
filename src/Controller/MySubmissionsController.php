<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\App;
use App\Enum\SubmissionField;
use App\Enum\SubmissionStatus;
use App\Render\ValidationHistoryPresenter;

/**
 * Contrôleur de la page "Mes demandes" pour l'agent connecté.
 */
final class MySubmissionsController extends BaseController
{
    public function handle(): void
    {
        $user = App::auth()->getUser();
        $search = trim($_GET['search'] ?? '');
        $statusFilter = $_GET['statut'] ?? 'tous';

        $where = ['s.submitted_by = ?'];
        $params = [$user];
        if ($search !== '' && $search !== '0') {
            $where[] = '(f.label LIKE ? OR s.data LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        if ($statusFilter === SubmissionStatus::EnCours->value) {
            $where[] = "s.status = '" . SubmissionStatus::EnCours->value . "'";
        } elseif ($statusFilter === SubmissionStatus::Valide->value) {
            $where[] = "s.status = '" . SubmissionStatus::Valide->value . "'";
        } elseif ($statusFilter === SubmissionStatus::Refuse->value) {
            $where[] = "s.status = '" . SubmissionStatus::Refuse->value . "'";
        } elseif ($statusFilter === SubmissionStatus::Annule->value) {
            $where[] = "s.status = '" . SubmissionStatus::Annule->value . "'";
        }
        $whereSql = implode(' AND ', $where);

        $submissions = $this->submissionRepo->findPaginatedBySubmitter($user, $whereSql, $params, 0, 0);

        $workflowStepsByForm = [];
        $tokensBySub = [];
        /** @var array<string, array<string, array{actor: string|null, closed_at: string}>> $closuresBySub */
        $closuresBySub = [];
        if ($submissions !== []) {
            $formIds = array_values(array_unique(array_column($submissions, 'form_id')));
            if ($formIds !== []) {
                $workflowStepsByForm = $this->formRepo->getWorkflowStepsByFormIds($formIds);
            }

            $subIds = array_column($submissions, 'id');
            $tokensBySub = $this->tokenRepo->findBySubmissionIds($subIds);
            $closuresBySub = $this->tokenRepo->findStepClosuresBySubmissionIds($subIds);
        }

        foreach ($submissions as &$sub) {
            $sid = $sub['id'];
            $sub['workflow_steps'] = $workflowStepsByForm[$sub['form_id']] ?? [];
            $sub['tokens'] = $tokensBySub[$sid] ?? [];

            $tokensByStep = [];
            foreach ($sub['tokens'] as $tok) {
                $tokensByStep[$tok['step_id']][] = $tok;
            }

            // Clôtures globales : source durable (workflow_step_closures) et
            // repli sur data.validations (scope=global) si la ligne manque.
            $data = json_decode((string) ($sub['data'] ?? ''), true);
            $globalFromData = ValidationHistoryPresenter::closuresFromValidations(
                is_array($data) ? ($data[SubmissionField::VALIDATIONS->value] ?? null) : null,
            );
            $stepClosures = ($closuresBySub[$sid] ?? []) + $globalFromData;

            foreach ($sub['workflow_steps'] as &$ws) {
                $stepId = $ws['step_id'];
                // Tokens de l'étape exposés tels quels : le rendu en dérive un
                // tooltip (envoi, relances, réponse) sans requête
                // supplémentaire — même forme que renderWorkflowDiagram.
                $ws['tokens'] = $tokensByStep[$stepId] ?? [];
                $stepClosure = $stepClosures[$stepId] ?? null;
                if ($stepClosure !== null) {
                    // Les tokens de l'étape ont été invalidés (done_at NULL) :
                    // l'étape reste validée grâce au verrou global.
                    $closureActor = is_string($stepClosure['actor'] ?? null) ? trim($stepClosure['actor']) : '';
                    $ws['step_status'] = 'validated';
                    $ws['step_detail'] = $closureActor !== ''
                        ? 'Validation globale — ' . App::html()->displayUser($closureActor)
                        : 'Validation globale';
                    continue;
                }
                if (!isset($tokensByStep[$stepId])) {
                    $ws['step_status'] = 'upcoming';
                    $ws['step_detail'] = '';
                } else {
                    $allDone = true;
                    $detailParts = [];
                    foreach ($tokensByStep[$stepId] as $tok) {
                        if ((bool)($tok['done_at'])) {
                            $detailParts[] = App::html()->displayUser($tok['email']) . ' <span aria-hidden="true">✓</span>';
                        } else {
                            $allDone = false;
                            $detailParts[] = App::html()->displayUser($tok['email']) . ' <span aria-hidden="true">⏳</span>';
                        }
                    }
                    $ws['step_status'] = $allDone ? 'validated' : 'current';
                    $ws['step_detail'] = implode('<br>', $detailParts);
                }
            }
            unset($ws);

            $total = count($sub['workflow_steps']);
            $done = count(array_filter($sub['workflow_steps'], fn(array $s): bool => $s['step_status'] === 'validated'));
            $sub['progress_pct'] = $total > 0 ? round(($done / $total) * 100) : 0;
            $sub['progress_done'] = $done;
            $sub['progress_total'] = $total;
        }
        unset($sub);

        $statusCounts = $this->submissionRepo->getStatusCountsBySubmitter($user);
        $totalCount = 0;
        $enCoursCount = 0;
        $valideCount = 0;
        $refuseCount = 0;
        $annuleCount = 0;
        foreach ($statusCounts as $row) {
            $totalCount += (int) $row['cnt'];
            if ($row['status'] === SubmissionStatus::Valide->value) {
                $valideCount = (int) $row['cnt'];
            } elseif ($row['status'] === SubmissionStatus::Refuse->value) {
                $refuseCount = (int) $row['cnt'];
            } elseif ($row['status'] === SubmissionStatus::Annule->value) {
                $annuleCount = (int) $row['cnt'];
            } else {
                $enCoursCount += (int) $row['cnt'];
            }
        }
        unset($row);

        $activeForms = $this->formRepo->findActiveSlugsAndLabels();

        $content = \App\Render\MySubmissionsRenderer::content(
            $submissions,
            $statusFilter,
            $totalCount,
            $enCoursCount,
            $valideCount,
            $refuseCount,
            $annuleCount,
            $search,
            $activeForms,
        );

        echo $this->renderPage('Mes demandes', 'mes_demandes', '', $content);
    }
}
