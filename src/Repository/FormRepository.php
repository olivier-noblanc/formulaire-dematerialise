<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\FieldType;
use App\Enum\FieldVisibility;
use App\Enum\FilledBy;
use App\Enum\SubmissionStatus;
use App\Validation\OrderValue;
use App\Validation\RecipientAddress;

final class FormRepository extends BaseRepository
{
    use FormStepsTrait;
    use FormFieldsTrait;
    use FormOwnersTrait;
    /**
     * @return array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int, allow_global_step_validation: int, collector_email: string}|null
     */
    public function findById(string $id): ?array
    {
        /** @var array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int, allow_global_step_validation: int, collector_email: string}|null $result */
        $result = $this->fetchOne('SELECT id, slug, label, description, actif, created_at, deadline_field, relance_delai_h, relance_max, allow_global_step_validation, collector_email FROM forms WHERE id = ?', [$id]);
        return $result;
    }

    /**
     * @return array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int, allow_global_step_validation: int, collector_email: string}|null
     */
    public function findActiveBySlug(string $slug): ?array
    {
        /** @var array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int, allow_global_step_validation: int, collector_email: string}|null $result */
        $result = $this->fetchOne('SELECT id, slug, label, description, actif, created_at, deadline_field, relance_delai_h, relance_max, allow_global_step_validation, collector_email FROM forms WHERE slug = ? AND actif = 1', [$slug]);
        return $result;
    }

    public function findIdBySlug(string $slug): ?string
    {
        $result = $this->fetchOne('SELECT id FROM forms WHERE slug = ?', [$slug]);
        return $result !== null ? (string) $result['id'] : null;
    }

    /**
     * @return array<int, array{id: string, slug: string, label: string, deadline_field: string, relance_delai_h: int, relance_max: int}>
     */
    public function findActiveList(): array
    {
        /** @var array<int, array{id: string, slug: string, label: string, deadline_field: string, relance_delai_h: int, relance_max: int}> $result */
        $result = $this->fetchAll('SELECT id, slug, label, deadline_field, relance_delai_h, relance_max FROM forms WHERE actif = 1 ORDER BY label');
        return $result;
    }

    /**
     * Formulaires actifs avec nombre de soumissions (welcome state).
     *
     * @return array<int, array{id: string, slug: string, label: string, description: string|null, nb_soumissions: int}>
     */
    public function findActiveWithSubmissionCounts(int $limit = 3): array
    {
        /** @var array<int, array{id: string, slug: string, label: string, description: string|null, nb_soumissions: int}> $result */
        $result = $this->fetchAll(
            'SELECT f.id, f.slug, f.label, f.description, COUNT(s.id) AS nb_soumissions
             FROM forms f
             LEFT JOIN submissions s ON s.form_id = f.id
             WHERE f.actif = 1
             GROUP BY f.id, f.slug, f.label, f.description
             ORDER BY nb_soumissions DESC, f.label ASC
             LIMIT ' . $limit
        );
        return $result;
    }

    /**
     * @return array<int, array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int}>
     */
    public function findAll(bool $activeOnly = false): array
    {
        $sql = 'SELECT id, slug, label, description, actif, created_at, deadline_field, relance_delai_h, relance_max FROM forms';
        if ($activeOnly) {
            $sql .= ' WHERE actif = 1';
        }
        /** @var array<int, array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int}> $result */
        $result = $this->fetchAll($sql . ' ORDER BY label');
        return $result;
    }

    /**
     * @param array{label: string, slug: string, description?: string|null, actif?: int, deadline_field?: string, relance_delai_h?: int|null, relance_max?: int|null, allow_global_step_validation?: int, collector_email?: string} $data
     */
    public function create(array $data): string
    {
        if (array_key_exists('actif', $data) && (!is_int($data['actif']) || !in_array($data['actif'], [0, 1], true))) {
            throw new \InvalidArgumentException('forms.actif must be 0 or 1');
        }
        if (array_key_exists('allow_global_step_validation', $data)
            && !in_array($data['allow_global_step_validation'], [0, 1], true)) {
            throw new \InvalidArgumentException('forms.allow_global_step_validation must be 0 or 1');
        }
        $id = \generate_uuid();
        $this->execute(
            "INSERT INTO forms (id, label, slug, description, actif, created_at, deadline_field, relance_delai_h, relance_max, allow_global_step_validation, collector_email) VALUES (?, ?, ?, ?, ?, datetime('now'), ?, ?, ?, ?, ?)",
            [$id, $data['label'], $data['slug'], $data['description'] ?? '', $data['actif'] ?? 1, $data['deadline_field'] ?? '', $data['relance_delai_h'] ?? 48, $data['relance_max'] ?? 3, $data['allow_global_step_validation'] ?? 0, $data['collector_email'] ?? '']
        );
        return $id;
    }

    /**
     * @param array{label?: string, slug?: string, description?: string|null, actif?: int, deadline_field?: string, relance_delai_h?: int, relance_max?: int, allow_global_step_validation?: int, collector_email?: string} $data
     */
    public function update(string $id, array $data): bool
    {
        if (array_key_exists('actif', $data) && (!is_int($data['actif']) || !in_array($data['actif'], [0, 1], true))) {
            throw new \InvalidArgumentException('forms.actif must be 0 or 1');
        }
        if (array_key_exists('allow_global_step_validation', $data)
            && !in_array($data['allow_global_step_validation'], [0, 1], true)) {
            throw new \InvalidArgumentException('forms.allow_global_step_validation must be 0 or 1');
        }
        $allowed = ['label', 'slug', 'description', 'actif', 'deadline_field', 'relance_delai_h', 'relance_max', 'allow_global_step_validation', 'collector_email'];
        $fields = [];
        $params = [];
        foreach ($data as $key => $value) {
            if (!array_key_exists($key, array_flip($allowed))) {
                continue;
            }
            $fields[] = "`$key` = ?";
            $params[] = $value;
        }
        if ($fields === []) {
            return false;
        }
        $params[] = $id;
        return $this->execute('UPDATE forms SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
    }

    public function setDeadlineField(string $formId, string $deadlineField): bool
    {
        return $this->execute('UPDATE forms SET deadline_field = ? WHERE id = ?', [$deadlineField, $formId]);
    }

    /**
     * Définit (ou efface avec une chaîne vide) le collecteur email du formulaire.
     *
     * Ce collecteur est stocké hors de `step_recipients` : il ne reçoit
     * jamais de token, de relance ni de demande de validation.
     */
    public function setCollectorEmail(string $formId, string $email): bool
    {
        return $this->execute('UPDATE forms SET collector_email = ? WHERE id = ?', [$email, $formId]);
    }

    /**
     * B-FIX4 (2026-09-01) : noms techniques des champs checkbox — utilisés par
     * l'export CSV pour convertir '1'/'0' → 'Oui'/'Non' uniquement sur ces
     * champs (les autres types de champs peuvent légitimement valoir '1'/'0').
     *
     * @param string|null $formId Limite au formulaire donné (null = tous les formulaires)
     * @return list<string>
     */
    public function getCheckboxFieldNames(?string $formId = null): array
    {
        if ($formId !== null && $formId !== '') {
            /** @var list<array{field_name: string}> $rows */
            $rows = $this->fetchAll(
                'SELECT DISTINCT field_name FROM form_fields WHERE form_id = ? AND field_type = ?',
                [$formId, FieldType::Checkbox->value]
            );
        } else {
            /** @var array<int, array{field_name: string}> $rows */
            $rows = $this->fetchAll(
                'SELECT DISTINCT field_name FROM form_fields WHERE field_type = ?',
                [FieldType::Checkbox->value]
            );
        }
        return array_values(array_map(static fn(array $r): string => (string) $r['field_name'], $rows));
    }

    /**
     * Config de relance du formulaire (per-form, remplace les anciens settings globaux
     * delai_relance_h / relance_max). Les colonnes forms.relance_delai_h et forms.relance_max
     * peuvent être NULL → fallback 48 h / 3 relances.
     *
     * @return array{relance_delai_h: int, relance_max: int}
     */
    public function getRelanceConfig(string $formId): array
    {
        /** @var array{relance_delai_h: int|string|null, relance_max: int|string|null}|null $row */
        $row = $this->fetchOne('SELECT relance_delai_h, relance_max FROM forms WHERE id = ?', [$formId]);
        return [
            'relance_delai_h' => (int) ($row['relance_delai_h'] ?? 48),
            'relance_max' => (int) ($row['relance_max'] ?? 3),
        ];
    }

    /**
     * @return array<int, array{slug: string, label: string}>
     */
    public function findActiveSlugsAndLabels(): array
    {
        /** @var array<int, array{slug: string, label: string}> $result */
        $result = $this->fetchAll('SELECT slug, label FROM forms WHERE actif = 1 ORDER BY label');
        return $result;
    }

    // ── Cascade delete ──────────────────────────────────────────

    /**
     * @return array<int, array{label: string, total: int, en_cours: int, valide: int, refuse: int}>
     */
    public function getSubmissionCounts(): array
    {
        /** @var array<int, array{label: string, total: int, en_cours: int, valide: int, refuse: int}> $result */
        $result = $this->fetchAll(
            "SELECT f.label, COUNT(s.id) as total,
                    SUM(CASE WHEN s.status = '" . SubmissionStatus::EnCours->value . "' THEN 1 ELSE 0 END) as en_cours,
                    SUM(CASE WHEN s.status = '" . SubmissionStatus::Valide->value . "' THEN 1 ELSE 0 END) as valide,
                    SUM(CASE WHEN s.status = '" . SubmissionStatus::Refuse->value . "' THEN 1 ELSE 0 END) as refuse
             FROM forms f
             LEFT JOIN submissions s ON s.form_id = f.id
             GROUP BY f.id
             ORDER BY total DESC"
        );
        return $result;
    }

    /**
     * Supprime un formulaire et toutes ses dépendances dans une transaction
     * IMMEDIATE, en refusant la suppression si des soumissions sont en cours.
     *
     * TOCTOU (audit 2026-09-17) : le handler vérifie `hasActiveSubmissions()`
     * AVANT d'appeler cette méthode, mais une soumission peut être créée entre
     * ce check et la suppression. Le comptage est donc refait ICI, APRÈS
     * `BEGIN IMMEDIATE` : le verrou d'écriture est tenu dès l'ouverture, donc
     * aucun écrivain ne peut insérer entre le comptage et le DELETE.
     *
     * @return int Nombre de soumissions en cours détectées ; 0 si la
     *             suppression a été effectuée (aucune soumission en cours).
     */
    public function deleteCascade(string $formId): int
    {
        $pdo = $this->pdo();
        $this->beginImmediateTransaction();
        try {
            /** @var array{cnt: int|string|null}|null $row */
            $row = $this->fetchOne(
                'SELECT COUNT(*) AS cnt FROM submissions WHERE form_id = ? AND status = ?',
                [$formId, SubmissionStatus::EnCours->value]
            );
            $active = (int) ($row['cnt'] ?? 0);
            if ($active > 0) {
                $pdo->rollBack();
                return $active;
            }
            // Supprimer les données enfants des soumissions
            $this->execute('DELETE FROM submission_validator_data WHERE submission_id IN (SELECT id FROM submissions WHERE form_id = ?)', [$formId]);
            $this->execute('DELETE FROM alert_log WHERE submission_id IN (SELECT id FROM submissions WHERE form_id = ?)', [$formId]);
            $this->execute('DELETE FROM tokens WHERE submission_id IN (SELECT id FROM submissions WHERE form_id = ?)', [$formId]);
            $this->execute('DELETE FROM attachments WHERE submission_id IN (SELECT id FROM submissions WHERE form_id = ?)', [$formId]);
            $this->execute('DELETE FROM submissions WHERE form_id = ?', [$formId]);
            // Supprimer les structures du formulaire
            $this->execute('DELETE FROM step_recipients WHERE step_id IN (SELECT id FROM steps WHERE form_id = ?)', [$formId]);
            $this->execute('DELETE FROM form_fields WHERE form_id = ?', [$formId]);
            $this->execute('DELETE FROM form_owners WHERE form_id = ?', [$formId]);
            $this->execute('DELETE FROM steps WHERE form_id = ?', [$formId]);
            $this->execute('DELETE FROM forms WHERE id = ?', [$formId]);
            $pdo->commit();
            return 0;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ── Duplicate ───────────────────────────────────────────────

    /**
     * @param array{id: string, slug: string, label: string, description: string|null, actif: int, created_at: string, deadline_field: string, relance_delai_h: int, relance_max: int, allow_global_step_validation?: int, collector_email?: string} $srcForm
     */
    public function duplicate(string $sourceId, string $newId, string $newLabel, string $newSlug, array $srcForm): void
    {
        // P0-5 (2026-09-03) : conserver relance_delai_h / relance_max — la
        // copie repartait sinon sur les DEFAULT 48/3 au lieu de la config
        // du formulaire source.
        $this->execute(
            'INSERT INTO forms (id, slug, label, description, actif, deadline_field, relance_delai_h, relance_max, allow_global_step_validation, collector_email) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?)',
            [$newId, $newSlug, $newLabel, $srcForm['description'], $srcForm['deadline_field'], $srcForm['relance_delai_h'], $srcForm['relance_max'], (int) ($srcForm['allow_global_step_validation'] ?? 0), $srcForm['collector_email'] ?? '']
        );

        foreach ($this->getFields($sourceId) as $f) {
            $newFieldId = \generate_uuid();
            $fieldOrdre = OrderValue::assertValid($f['ordre'], 'form_fields.ordre');
            // P0-5 : conserver `condition` — la copie perdait la logique
            // d'affichage conditionnel des champs (colonne vide dans la copie).
            $this->execute(
                'INSERT INTO form_fields (id, form_id, label, field_type, field_name, options, hint, required, ordre, card_group, filled_by, validator_step, visibility, condition) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$newFieldId, $newId, $f['label'], $f['field_type'], $f['field_name'], $f['options'], $f['hint'] ?? '', $f['required'], $fieldOrdre, $f['card_group'], $f['filled_by'] ?? FilledBy::Demandeur->value, $f['validator_step'] ?? '', $f['visibility'] ?? FieldVisibility::All->value, $f['condition'] ?? '']
            );
        }

        foreach ($this->getSteps($sourceId) as $s) {
            $newStepId = \generate_uuid();
            $stepOrdre = OrderValue::assertValid($s['ordre'], 'steps.ordre', 1);
            $this->execute(
                'INSERT INTO steps (id, form_id, label, ordre, actif, `condition`) VALUES (?, ?, ?, ?, ?, ?)',
                [$newStepId, $newId, $s['label'], $stepOrdre, $s['actif'], (string) ($s['condition'] ?? '')]
            );

            /** @var list<array{id: string, step_id: string, email: string}> $recips */
            $recips = $this->fetchAll('SELECT id, step_id, email FROM step_recipients WHERE step_id = ?', [$s['id']]);
            foreach ($recips as $recip) {
                $newRecipId = \generate_uuid();
                $this->execute(
                    'INSERT INTO step_recipients (id, step_id, email) VALUES (?, ?, ?)',
                    [$newRecipId, $newStepId, RecipientAddress::normalize($recip['email'])]
                );
            }
        }
    }

    /**
     * Compte les formulaires avec un slug donné (excluant un form_id optionnel).
     * Utilisé par SlugHelper::generateSlug() pour vérifier l'unicité du slug.
     */
    public function countBySlug(string $slug, ?string $excludeFormId = null): int
    {
        $sql = 'SELECT COUNT(*) as cnt FROM forms WHERE slug = ?';
        $params = [$slug];
        if ($excludeFormId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeFormId;
        }
        /** @var array{cnt: int|string|null}|null $result */
        $result = $this->fetchOne($sql, $params);
        return (int) ($result['cnt'] ?? 0);
    }
}
