<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216145516 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE TABLE app_user (id UUID NOT NULL, roles JSON NOT NULL, password VARCHAR(255) DEFAULT NULL, collection_shared BOOLEAN NOT NULL, card_lang VARCHAR(2) NOT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(40) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9D5499347 ON app_user (display_name)');
        $this->addSql('CREATE TABLE card (id UUID NOT NULL, name VARCHAR(255) NOT NULL, fr_name VARCHAR(255) DEFAULT NULL, search_text TEXT NOT NULL, mana_cost VARCHAR(100) NOT NULL, cmc DOUBLE PRECISION NOT NULL, type_line VARCHAR(255) NOT NULL, oracle_text TEXT NOT NULL, fr_text TEXT DEFAULT NULL, colors VARCHAR(5) NOT NULL, color_identity VARCHAR(5) NOT NULL, legalities JSONB NOT NULL, edhrec_rank INT DEFAULT NULL, extra BOOLEAN NOT NULL, default_print_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE card_print (id UUID NOT NULL, set_code VARCHAR(10) NOT NULL, set_name VARCHAR(100) NOT NULL, collector_number VARCHAR(20) NOT NULL, released_at DATE NOT NULL, rarity VARCHAR(10) NOT NULL, lang VARCHAR(5) NOT NULL, finishes JSONB NOT NULL, image VARCHAR(255) DEFAULT NULL, image_back VARCHAR(255) DEFAULT NULL, fr_id UUID DEFAULT NULL, fr_name VARCHAR(255) DEFAULT NULL, fr_image VARCHAR(255) DEFAULT NULL, fr_image_back VARCHAR(255) DEFAULT NULL, price_eur NUMERIC(10, 2) DEFAULT NULL, price_eur_foil NUMERIC(10, 2) DEFAULT NULL, special BOOLEAN NOT NULL, card_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_print_set_number ON card_print (set_code, collector_number)');
        $this->addSql('CREATE INDEX idx_print_fr ON card_print (fr_id)');
        $this->addSql('CREATE INDEX IDX_2DE28DA04ACC9A20 ON card_print (card_id)');
        $this->addSql('CREATE TABLE catalog_sync (source VARCHAR(30) NOT NULL, version VARCHAR(40) NOT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, row_count INT NOT NULL, PRIMARY KEY (source))');
        $this->addSql('CREATE TABLE collection_item (id UUID NOT NULL, quantity INT NOT NULL, finish VARCHAR(10) NOT NULL, lang VARCHAR(5) NOT NULL, condition VARCHAR(2) NOT NULL, owner_id UUID NOT NULL, print_id UUID NOT NULL, location_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_556C09F07E3C61F9 ON collection_item (owner_id)');
        $this->addSql('CREATE INDEX IDX_556C09F0C62133AC ON collection_item (print_id)');
        $this->addSql('CREATE INDEX IDX_556C09F064D218E ON collection_item (location_id)');
        $this->addSql('CREATE TABLE collection_value (owner_id UUID NOT NULL, day DATE NOT NULL, total_eur NUMERIC(12, 2) NOT NULL, card_count INT NOT NULL, PRIMARY KEY (owner_id, day))');
        $this->addSql('CREATE TABLE deck (id UUID NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, name VARCHAR(120) NOT NULL, format VARCHAR(20) NOT NULL, description TEXT NOT NULL, shared BOOLEAN NOT NULL, owner_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_4FAC36377E3C61F9 ON deck (owner_id)');
        $this->addSql('CREATE TABLE deck_card (id UUID NOT NULL, board VARCHAR(10) NOT NULL, quantity INT NOT NULL, deck_id UUID NOT NULL, card_id UUID NOT NULL, print_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_deck_card_lookup ON deck_card (deck_id, card_id, board)');
        $this->addSql('CREATE INDEX IDX_2AF3DCED111948DC ON deck_card (deck_id)');
        $this->addSql('CREATE INDEX IDX_2AF3DCED4ACC9A20 ON deck_card (card_id)');
        $this->addSql('CREATE INDEX IDX_2AF3DCEDC62133AC ON deck_card (print_id)');
        $this->addSql('CREATE TABLE price_point (print_id UUID NOT NULL, day DATE NOT NULL, eur NUMERIC(10, 2) DEFAULT NULL, eur_foil NUMERIC(10, 2) DEFAULT NULL, PRIMARY KEY (print_id, day))');
        $this->addSql('CREATE TABLE storage_location (id UUID NOT NULL, name VARCHAR(80) NOT NULL, kind VARCHAR(10) NOT NULL, owner_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_location_owner_name ON storage_location (owner_id, name)');
        $this->addSql('CREATE INDEX IDX_FD55B58C7E3C61F9 ON storage_location (owner_id)');
        $this->addSql('ALTER TABLE card_print ADD CONSTRAINT FK_2DE28DA04ACC9A20 FOREIGN KEY (card_id) REFERENCES card (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE collection_item ADD CONSTRAINT FK_556C09F07E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE collection_item ADD CONSTRAINT FK_556C09F0C62133AC FOREIGN KEY (print_id) REFERENCES card_print (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE collection_item ADD CONSTRAINT FK_556C09F064D218E FOREIGN KEY (location_id) REFERENCES storage_location (id)');
        $this->addSql('ALTER TABLE deck ADD CONSTRAINT FK_4FAC36377E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE deck_card ADD CONSTRAINT FK_2AF3DCED111948DC FOREIGN KEY (deck_id) REFERENCES deck (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE deck_card ADD CONSTRAINT FK_2AF3DCED4ACC9A20 FOREIGN KEY (card_id) REFERENCES card (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE deck_card ADD CONSTRAINT FK_2AF3DCEDC62133AC FOREIGN KEY (print_id) REFERENCES card_print (id)');
        $this->addSql('ALTER TABLE storage_location ADD CONSTRAINT FK_FD55B58C7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');

        // Recherche floue (noms FR + EN) et sous-chaînes dans le texte des cartes.
        $this->addSql('CREATE INDEX idx_card_search_trgm ON card USING GIN (search_text gin_trgm_ops)');
        $this->addSql('CREATE INDEX idx_card_text_trgm ON card USING GIN (oracle_text gin_trgm_ops)');
        // Imports de listes : nom anglais, français ou face avant, sans tenir compte de la casse.
        $this->addSql('CREATE INDEX idx_card_lower_name ON card (LOWER(name))');
        $this->addSql('CREATE INDEX idx_card_lower_fr_name ON card (LOWER(fr_name))');
        $this->addSql("CREATE INDEX idx_card_lower_face ON card (LOWER(split_part(name, ' // ', 1)))");
        // Empreintes visuelles du scan. Type bit(512) inconnu de Doctrine : table exclue par schema_filter (doctrine.yaml).
        $this->addSql('CREATE TABLE card_fingerprint (print_id UUID NOT NULL REFERENCES card_print (id) ON DELETE CASCADE, image VARCHAR(255) NOT NULL, hash BIT(512) NOT NULL, PRIMARY KEY (print_id))');
        // Un lot est unique même sans rangement ; permet l'ajout atomique par ON CONFLICT.
        $this->addSql('CREATE UNIQUE INDEX uniq_collection_lot ON collection_item (owner_id, print_id, finish, lang, condition, location_id) NULLS NOT DISTINCT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE card_print DROP CONSTRAINT FK_2DE28DA04ACC9A20');
        $this->addSql('ALTER TABLE collection_item DROP CONSTRAINT FK_556C09F07E3C61F9');
        $this->addSql('ALTER TABLE collection_item DROP CONSTRAINT FK_556C09F0C62133AC');
        $this->addSql('ALTER TABLE collection_item DROP CONSTRAINT FK_556C09F064D218E');
        $this->addSql('ALTER TABLE deck DROP CONSTRAINT FK_4FAC36377E3C61F9');
        $this->addSql('ALTER TABLE deck_card DROP CONSTRAINT FK_2AF3DCED111948DC');
        $this->addSql('ALTER TABLE deck_card DROP CONSTRAINT FK_2AF3DCED4ACC9A20');
        $this->addSql('ALTER TABLE deck_card DROP CONSTRAINT FK_2AF3DCEDC62133AC');
        $this->addSql('ALTER TABLE storage_location DROP CONSTRAINT FK_FD55B58C7E3C61F9');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE card');
        $this->addSql('DROP TABLE card_fingerprint');
        $this->addSql('DROP TABLE card_print');
        $this->addSql('DROP TABLE catalog_sync');
        $this->addSql('DROP TABLE collection_item');
        $this->addSql('DROP TABLE collection_value');
        $this->addSql('DROP TABLE deck');
        $this->addSql('DROP TABLE deck_card');
        $this->addSql('DROP TABLE price_point');
        $this->addSql('DROP TABLE storage_location');
    }
}
