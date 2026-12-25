<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cria a tabela singleton de configuracao institucional municipal sem tenant_id (VER-01 / #15).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE IF NOT EXISTS core_institutional_configuration ('
            .'id INT NOT NULL CHECK (id = 1), '
            .'singleton_key VARCHAR(32) NOT NULL, '
            .'municipality_name VARCHAR(160) NOT NULL, '
            .'state_code VARCHAR(2) NOT NULL, '
            .'ibge_code VARCHAR(7) DEFAULT NULL, '
            .'cnpj VARCHAR(14) DEFAULT NULL, '
            .'timezone VARCHAR(64) NOT NULL, '
            .'support_email VARCHAR(180) DEFAULT NULL, '
            .'support_phone VARCHAR(30) DEFAULT NULL, '
            .'updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, '
            .'PRIMARY KEY (id), '
            .'CONSTRAINT uniq_core_institutional_singleton_key UNIQUE (singleton_key)'
            .')'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE core_institutional_configuration');
    }
}
