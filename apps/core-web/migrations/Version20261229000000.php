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
        $columnExists = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'sync_event' AND column_name = 'content_hash'"
        );

        if (0 < $columnExists) {
            $count = (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sync_event WHERE content_hash IS NOT NULL AND content_hash <> ''"
            );
            $this->abortIf(
                0 < $count,
                'A remocao de content_hash destruiria a identidade canonica de eventos ja persistidos.'
            );
        }

        $this->addSql('ALTER TABLE sync_event DROP COLUMN IF EXISTS content_hash');
    }
}
