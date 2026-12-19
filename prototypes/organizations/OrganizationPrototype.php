<?php

declare(strict_types=1);

namespace Prototype\Organizations;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class OrganizationPrototype
{
    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function createType(string $name): int
    {
        $name = $this->validatedText($name);
        $statement = $this->db->prepare('INSERT INTO prototype_organization_type (name) VALUES (?) RETURNING id');
        $statement->execute([$name]);

        return (int) $statement->fetchColumn();
    }

    public function create(string $name, int $typeId, ?int $parentId, string $author): int
    {
        $name = $this->validatedText($name);
        $author = $this->validatedText($author);

        return $this->write(function () use ($name, $typeId, $parentId, $author): int {
            if (null !== $parentId) {
                $this->requireActive($parentId);
            }

            $statement = $this->db->prepare(
                'INSERT INTO prototype_organization (name, type_id, parent_id) VALUES (?, ?, ?) RETURNING id',
            );
            $statement->execute([$name, $typeId, $parentId]);
            $id = (int) $statement->fetchColumn();
            $this->addHistory($id, $parentId, $author);

            return $id;
        });
    }

    public function changeParent(int $id, ?int $parentId, string $author): void
    {
        $author = $this->validatedText($author);
        $this->write(function () use ($id, $parentId, $author): void {
            $organization = $this->requireActive($id);
            if (null !== $parentId) {
                $this->requireActive($parentId);
                $statement = $this->db->prepare(
                    'WITH RECURSIVE ancestors AS (
                        SELECT id, parent_id FROM prototype_organization WHERE id = ?
                        UNION
                        SELECT parent.id, parent.parent_id
                        FROM prototype_organization parent JOIN ancestors child ON parent.id = child.parent_id
                    )
                    SELECT EXISTS (SELECT 1 FROM ancestors WHERE id = ?)',
                );
                $statement->execute([$parentId, $id]);
                if ($statement->fetchColumn()) {
                    throw new DomainException('A alteração criaria um ciclo.');
                }
            }

            $currentParent = null === $organization['parent_id'] ? null : (int) $organization['parent_id'];
            if ($currentParent === $parentId) {
                return;
            }

            $statement = $this->db->prepare('UPDATE prototype_organization SET parent_id = ? WHERE id = ?');
            $statement->execute([$parentId, $id]);
            $statement = $this->db->prepare(
                'UPDATE prototype_organization_parent_history SET valid_until = clock_timestamp()
                 WHERE organization_id = ? AND valid_until IS NULL RETURNING valid_until',
            );
            $statement->execute([$id]);
            $validFrom = $statement->fetchColumn();
            if (false === $validFrom) {
                throw new RuntimeException('Histórico atual da organização não encontrado.');
            }
            $this->addHistory($id, $parentId, $author, $validFrom);
        });
    }

    public function inactivate(int $id): void
    {
        $this->write(function () use ($id): void {
            $this->requireActive($id);
            $statement = $this->db->prepare('SELECT EXISTS (SELECT 1 FROM prototype_organization WHERE parent_id = ? AND active)');
            $statement->execute([$id]);
            if ($statement->fetchColumn()) {
                throw new DomainException('Organização possui filhas ativas.');
            }
            $statement = $this->db->prepare('UPDATE prototype_organization SET active = FALSE WHERE id = ?');
            $statement->execute([$id]);
        });
    }

    /** @return array{parent_id: int|string|null} */
    private function requireActive(int $id): array
    {
        $statement = $this->db->prepare('SELECT parent_id FROM prototype_organization WHERE id = ? AND active');
        $statement->execute([$id]);
        $organization = $statement->fetch(PDO::FETCH_ASSOC);
        if (false === $organization) {
            throw new DomainException('Organização inexistente ou inativa.');
        }

        return $organization;
    }

    private function addHistory(int $id, ?int $parentId, string $author, ?string $validFrom = null): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO prototype_organization_parent_history (organization_id, parent_id, author, valid_from)
             VALUES (?, ?, ?, COALESCE(CAST(? AS timestamptz), clock_timestamp()))',
        );
        $statement->execute([$id, $parentId, $author, $validFrom]);
    }

    private function validatedText(string $value): string
    {
        $value = trim($value);
        if ('' === $value || mb_strlen($value) > 120) {
            throw new DomainException('Informe um texto de 1 a 120 caracteres.');
        }

        return $value;
    }

    private function write(callable $operation): mixed
    {
        if ($this->db->inTransaction()) {
            throw new RuntimeException('A operação requer controle exclusivo da transação.');
        }
        $this->db->beginTransaction();
        try {
            $this->db->exec('LOCK TABLE prototype_organization IN SHARE ROW EXCLUSIVE MODE');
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
