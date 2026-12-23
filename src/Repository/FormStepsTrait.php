<?php

declare(strict_types=1);

namespace App\Repository;

use App\Validation\OrderValue;
use App\Validation\RecipientAddress;

/**
 * @internal Trait utilisé par FormRepository pour limiter la taille du fichier principal.
 *
 * @method bool execute(string $sql, array<int, mixed> $params = [])
 */
trait FormStepsTrait
{
    // ── Step queries ─────────────────────────────────────────────

    /**
     * @return array<int, array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string, collector_email: string}>
     */
    public function getSteps(string $formId): array
    {
        /** @var array<int, array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string, collector_email: string}> $result */
        $result = $this->fetchAll(
            'SELECT id, form_id, label, ordre, actif, condition, collector_email FROM steps WHERE form_id = ? ORDER BY ordre',
            [$formId]
        );
        return $result;
    }

    /**
     * Récupère les steps d'un formulaire avec leurs destinataires en objets
     * (id + email) — format attendu par les templates admin
     * (adminForms_workflowDiagramSection.php, adminForms_formFieldsSection.php).
     *
     * @return array<int, array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string, collector_email: string, recipients: list<array{id: string, email: string}>}>
     */
    public function getStepsWithRecipientObjects(string $formId): array
    {
        $steps = $this->getSteps($formId);
        if ($steps === []) {
            return [];
        }
        $stepIds = array_column($steps, 'id');
        $placeholders = implode(',', array_fill(0, count($stepIds), '?'));
        $rows = $this->fetchAll(
            "SELECT id, step_id, email FROM step_recipients WHERE step_id IN ($placeholders) ORDER BY email",
            $stepIds
        );
        $recipientsByStep = [];
        foreach ($rows as $row) {
            // step_id est TEXT NOT NULL (schéma step_recipients) — cast factuel.
            $recipientsByStep[(string) $row['step_id']][] = ['id' => (string) $row['id'], 'email' => (string) $row['email']];
        }
        foreach ($steps as $i => $step) {
            $steps[$i]['recipients'] = $recipientsByStep[$step['id']] ?? [];
        }
        return $steps;
    }

    /**
     * @return array<int, array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string|null}>
     */
    public function getStepsWithRecipients(string $formId): array
    {
        /** @var array<int, array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string|null}> $result */
        $result = $this->fetchAll(
            "SELECT s.id, s.form_id, s.label, s.ordre, s.actif, s.condition, s.collector_email, GROUP_CONCAT(sr.email, '|') as recipient_emails
             FROM steps s
             LEFT JOIN step_recipients sr ON sr.step_id = s.id
             WHERE s.form_id = ?
             GROUP BY s.id
             ORDER BY s.ordre",
            [$formId]
        );
        return $result;
    }

    public function getStepLabel(string $stepId): ?string
    {
        $result = $this->fetchOne('SELECT label FROM steps WHERE id = ?', [$stepId]);
        return $result !== null ? (string) $result['label'] : null;
    }

    /**
     * @param array<int, string> $formIds
     * @return array<string, array<int, array{step_id: string, step_label: string, ordre: int, actif: int, form_id: string, recipient_emails: string}>>
     */
    public function getWorkflowStepsByFormIds(array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($formIds), '?'));
        /** @var array<int, array{step_id: string, step_label: string, ordre: int, actif: int, form_id: string, recipient_emails: string}> $rows */
        $rows = $this->fetchAll(
            "SELECT st.id as step_id, st.label as step_label, st.ordre, st.actif, st.form_id,
                    GROUP_CONCAT(sr.email, '|') as recipient_emails
             FROM steps st
             LEFT JOIN step_recipients sr ON sr.step_id = st.id
             WHERE st.form_id IN ($placeholders) AND st.actif = 1
             GROUP BY st.id
             ORDER BY st.form_id, st.ordre ASC, st.id ASC",
            $formIds
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['form_id']][] = $row;
        }
        return $result;
    }

    /**
     * Étapes actives d'un formulaire avec l'état des tokens d'une soumission.
     *
     * Les tokens invalidés (délégation, régénération, RGPD) sont exclus de la
     * jointure : `dones` ne contient que les validations réellement effectuées
     * et `emails` ne liste que les destinataires actifs — le consommateur
     * (ValidateRenderer) compare count(dones) à count(emails) pour "étape done".
     *
     * @return array<int, array{id: string, label: string, ordre: int, dones: string|null, emails: string|null}>
     */
    public function getWorkflowStepsWithTokens(string $formId, string $submissionId): array
    {
        /** @var array<int, array{id: string, label: string, ordre: int, dones: string|null, emails: string|null}> $result */
        $result = $this->fetchAll(
            "SELECT st.id, st.label, st.ordre,
                    GROUP_CONCAT(t2.done_at, '|') as dones,
                    GROUP_CONCAT(t2.email, '|') as emails
             FROM steps st
             LEFT JOIN tokens t2 ON t2.step_id = st.id AND t2.submission_id = ? AND t2.invalidated_at IS NULL
             WHERE st.form_id = ? AND st.actif = 1
             GROUP BY st.id
             ORDER BY st.ordre, st.id",
            [$submissionId, $formId]
        );
        return $result;
    }

    /**
     * Récupère les steps actives d'un formulaire avec recipients agrégés (pipe-separated).
     * Inclut la colonne `condition` (nécessaire pour WorkflowEngine::createTokensForGroup).
     * Variante mono-form_id de getWorkflowStepsByFormIds().
     *
     * @return list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}>
     */
    public function findWorkflowStepsForEngine(string $formId): array
    {
        /** @var list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}> $result */
        $result = $this->fetchAll(
            "SELECT st.id as step_id, st.label as step_label, st.ordre, st.actif, st.condition, st.collector_email,
                   GROUP_CONCAT(sr.email, '|') as recipient_emails
            FROM steps st
            LEFT JOIN step_recipients sr ON sr.step_id = st.id
            WHERE st.form_id = ? AND st.actif = 1
            GROUP BY st.id
            ORDER BY st.ordre ASC, st.id ASC",
            [$formId]
        );
        return $result;
    }

    // ── Step CRUD ────────────────────────────────────────────────

    /**
     * @param array{form_id: string, label: string, ordre?: int, actif?: int, condition?: string, collector_email?: string} $data
     */
    public function createStep(array $data): string
    {
        if (array_key_exists('actif', $data) && (!is_int($data['actif']) || !in_array($data['actif'], [0, 1], true))) {
            throw new \InvalidArgumentException('steps.actif must be 0 or 1');
        }
        $id = \generate_uuid();
        $ordre = OrderValue::assertValid($data['ordre'] ?? 1, 'steps.ordre', 1);
        $this->execute(
            'INSERT INTO steps (id, form_id, label, ordre, actif, `condition`, collector_email) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $data['form_id'], $data['label'], $ordre, $data['actif'] ?? 1, $data['condition'] ?? '', $data['collector_email'] ?? '']
        );
        return $id;
    }

    /**
     * @param array{label?: string, ordre?: int, actif?: int, condition?: string, collector_email?: string} $data
     */
    public function updateStep(string $stepId, array $data): bool
    {
        if (array_key_exists('actif', $data) && (!is_int($data['actif']) || !in_array($data['actif'], [0, 1], true))) {
            throw new \InvalidArgumentException('steps.actif must be 0 or 1');
        }
        if (array_key_exists('ordre', $data)) {
            $data['ordre'] = OrderValue::assertValid($data['ordre'], 'steps.ordre', 1);
        }
        $allowed = ['label', 'ordre', 'actif', 'condition', 'collector_email'];
        $fields = [];
        $params = [];
        foreach ($data as $key => $value) {
            if (array_key_exists($key, array_flip($allowed))) {
                $fields[] = "`$key` = ?";
                $params[] = $value;
            }
        }
        if ($fields === []) {
            return false;
        }
        $params[] = $stepId;
        return $this->execute('UPDATE steps SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
    }

    public function deleteStep(string $stepId): bool
    {
        $this->execute('DELETE FROM tokens WHERE step_id = ?', [$stepId]);
        $this->execute('DELETE FROM step_recipients WHERE step_id = ?', [$stepId]);
        return $this->execute('DELETE FROM steps WHERE id = ?', [$stepId]);
    }

    // ── Recipient CRUD ───────────────────────────────────────────

    public function createRecipient(string $stepId, string $email): string
    {
        $email = RecipientAddress::normalize($email);
        $id = \generate_uuid();
        $this->execute(
            'INSERT INTO step_recipients (id, step_id, email) VALUES (?, ?, ?)',
            [$id, $stepId, $email]
        );
        return $id;
    }

    public function deleteRecipient(string $recipientId): bool
    {
        return $this->execute('DELETE FROM step_recipients WHERE id = ?', [$recipientId]);
    }

    /**
     * Définit (ou efface avec une chaîne vide) le collecteur email de l'étape.
     *
     * Hors `step_recipients` : aucun jeton, relance ou validation pour lui.
     */
    public function setStepCollectorEmail(string $stepId, string $email): bool
    {
        return $this->execute('UPDATE steps SET collector_email = ? WHERE id = ?', [$email, $stepId]);
    }

    /**
     * Étape (contexte d'exécution) nécessaire pour rejouer un destinataire sur
     * les demandes en cours : form_id, ordre, condition et état actif.
     *
     * @return array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string}|null
     */
    public function findStepContext(string $stepId): ?array
    {
        /** @var array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string}|null $result */
        $result = $this->fetchOne(
            'SELECT id, form_id, label, ordre, actif, `condition` FROM steps WHERE id = ?',
            [$stepId]
        );
        return $result;
    }

    /**
     * Destinataire (et son étape) — lu AVANT suppression pour pouvoir propager
     * le retrait aux jetons déjà émis.
     *
     * @return array{id: string, step_id: string, email: string}|null
     */
    public function findRecipientById(string $recipientId): ?array
    {
        /** @var array{id: string, step_id: string, email: string}|null $result */
        $result = $this->fetchOne(
            'SELECT id, step_id, email FROM step_recipients WHERE id = ?',
            [$recipientId]
        );
        return $result;
    }
}
