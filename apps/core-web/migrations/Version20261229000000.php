<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adiciona coluna nao destrutiva content_hash em sync_event para idempotencia independente de fuso (#166).';
    }

    public function up(Schema $schema): void
    {
        // Preserva registros historicos sem conversao automatica de timestamps legados.
        $this->addSql('ALTER TABLE sync_event ADD COLUMN IF NOT EXISTS content_hash VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sync_event DROP COLUMN IF EXISTS content_hash');
    }
}
