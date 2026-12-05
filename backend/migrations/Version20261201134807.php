<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201134807 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial d’Atlas : comptes, réglages, jeux de tuiles, générations, clés.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE api_key (
              id BLOB NOT NULL,
              hash VARCHAR(64) NOT NULL,
              hint VARCHAR(16) NOT NULL,
              created_at DATETIME NOT NULL,
              revoked_at DATETIME DEFAULT NULL,
              name VARCHAR(80) NOT NULL,
              tilesets CLOB DEFAULT NULL,
              origins CLOB NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C912ED9DD1B862B8 ON api_key (hash)');
        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (
              id BLOB NOT NULL,
              roles CLOB NOT NULL,
              password VARCHAR(255) DEFAULT NULL,
              created_at DATETIME NOT NULL,
              email VARCHAR(180) NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql(<<<'SQL'
            CREATE TABLE build_job (
              id BLOB NOT NULL,
              status VARCHAR(16) NOT NULL,
              stage VARCHAR(16) DEFAULT NULL,
              progress INTEGER NOT NULL,
              message CLOB DEFAULT NULL,
              cancel_requested BOOLEAN NOT NULL,
              queued_at DATETIME NOT NULL,
              started_at DATETIME DEFAULT NULL,
              finished_at DATETIME DEFAULT NULL,
              "trigger" VARCHAR(16) NOT NULL,
              force BOOLEAN NOT NULL,
              tileset_id BLOB NOT NULL,
              PRIMARY KEY (id),
              CONSTRAINT FK_EA7113FC131B0066 FOREIGN KEY (tileset_id) REFERENCES tileset (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_EA7113FC7B00651C ON build_job (status)');
        $this->addSql('CREATE INDEX IDX_EA7113FC131B0066 ON build_job (tileset_id)');
        $this->addSql('CREATE TABLE setting (name VARCHAR(64) NOT NULL, value CLOB NOT NULL, PRIMARY KEY (name))');
        $this->addSql(<<<'SQL'
            CREATE TABLE tileset (
              id BLOB NOT NULL,
              name VARCHAR(120) NOT NULL,
              description CLOB NOT NULL,
              regions CLOB NOT NULL,
              max_zoom INTEGER NOT NULL,
              language VARCHAR(8) NOT NULL,
              access VARCHAR(16) NOT NULL,
              schedule VARCHAR(16) NOT NULL,
              next_run_at DATETIME DEFAULT NULL,
              created_at DATETIME NOT NULL,
              version INTEGER NOT NULL,
              built_at DATETIME DEFAULT NULL,
              data_date DATETIME DEFAULT NULL,
              file_size BIGINT DEFAULT NULL,
              tile_count INTEGER DEFAULT NULL,
              bounds CLOB DEFAULT NULL,
              center CLOB DEFAULT NULL,
              fingerprint VARCHAR(64) DEFAULT NULL,
              slug VARCHAR(63) NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E3DF1467989D9B62 ON tileset (slug)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE api_key');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE build_job');
        $this->addSql('DROP TABLE setting');
        $this->addSql('DROP TABLE tileset');
    }
}
