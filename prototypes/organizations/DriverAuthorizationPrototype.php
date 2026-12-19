<?php

declare(strict_types=1);

namespace Prototype\Organizations;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class DriverAuthorizationPrototype
{
    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function delegateCreation(int $managerId, int $recipientId, int $organizationId): void
    {
        $this->write(function () use ($managerId, $recipientId, $organizationId): void {
            $this->requireActiveOrganization($organizationId);
            if ('gestor' !== $this->subjectRole($managerId)
                || !$this->hasGrant($managerId, $organizationId, 'delegate_driver_create')
                || !$this->hasGrant($managerId, $organizationId, 'driver_create')
            ) {
                throw new DomainException('Gestor sem autoridade para delegar neste órgão.');
            }
            if (!in_array($this->subjectRole($recipientId), ['supervisor', 'operador'], true)) {
                throw new DomainException('Destinatário não elegível para a delegação.');
            }
            $statement = $this->db->prepare(
                "INSERT INTO prototype_grant (subject_id, organization_id, action, module, resource, granted_by)
                 VALUES (?, ?, 'driver_create', 'operacoes', 'motorista', ?)",
            );
            $statement->execute([$recipientId, $organizationId, $managerId]);
        });
    }

    public function createDriver(int $subjectId, int $organizationId, string $name): int
    {
        $name = trim($name);
        if ('' === $name || mb_strlen($name) > 120) {
            throw new DomainException('Informe um nome sintético de 1 a 120 caracteres.');
        }

        return $this->write(function () use ($subjectId, $organizationId, $name): int {
            $this->requireActiveOrganization($organizationId);
            if (!$this->hasGrant($subjectId, $organizationId, 'driver_create')) {
                throw new DomainException('Cadastro não autorizado neste órgão.');
            }
            $statement = $this->db->prepare(
                'INSERT INTO prototype_driver (name, organization_id, created_by) VALUES (?, ?, ?) RETURNING id',
            );
            $statement->execute([$name, $organizationId, $subjectId]);

            return (int) $statement->fetchColumn();
        });
    }

    private function hasGrant(int $subjectId, int $organizationId, string $action): bool
    {
        $statement = $this->db->prepare(
            "SELECT EXISTS (
                SELECT 1 FROM prototype_grant
                WHERE subject_id = ? AND organization_id = ? AND action = ?
                    AND module = 'operacoes' AND resource = 'motorista'
                    AND valid_from <= statement_timestamp()
                    AND (valid_until IS NULL OR valid_until > statement_timestamp())
                    AND (revoked_at IS NULL OR revoked_at > statement_timestamp())
            )",
        );
        $statement->execute([$subjectId, $organizationId, $action]);

        return (bool) $statement->fetchColumn();
    }

    private function subjectRole(int $subjectId): ?string
    {
        $statement = $this->db->prepare('SELECT role FROM prototype_subject WHERE id = ?');
        $statement->execute([$subjectId]);
        $role = $statement->fetchColumn();

        return false === $role ? null : $role;
    }

    private function requireActiveOrganization(int $organizationId): void
    {
        $statement = $this->db->prepare('SELECT EXISTS (SELECT 1 FROM prototype_organization WHERE id = ? AND active)');
        $statement->execute([$organizationId]);
        if (!$statement->fetchColumn()) {
            throw new DomainException('Organização inexistente ou inativa.');
        }
    }

    private function write(callable $operation): mixed
    {
        if ($this->db->inTransaction()) {
            throw new RuntimeException('A operação requer controle exclusivo da transação.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->exec('LOCK TABLE prototype_organization, prototype_grant IN SHARE ROW EXCLUSIVE MODE');
            $result = $operation();
            $this->db->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }
}
