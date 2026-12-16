<?php

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Written with the schema API, so the same file works on PostgreSQL, MySQL / MariaDB and SQLite. */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Players, friends, café messages, mod data, reports';
    }

    public function up(Schema $schema): void
    {
        $t = $schema->createTable('player');
        $t->addColumn('id', 'uuid');
        $t->addColumn('token_hash', 'string', ['length' => 64]);
        $t->addColumn('friend_code', 'string', ['length' => 12]);
        $t->addColumn('name', 'string', ['length' => 24]);
        $t->addColumn('name_key', 'string', ['length' => 48]);
        $t->addColumn('bio', 'string', ['length' => 180]);
        $t->addColumn('avatar', 'string', ['length' => 1040]);
        $t->addColumn('favourite_game', 'string', ['length' => 100]);
        $t->addColumn('hated_game', 'string', ['length' => 100]);
        $t->addColumn('losses', 'float');
        $t->addColumn('stats', 'json');
        $t->addColumn('published', 'boolean');
        $t->addColumn('steam_id', 'string', ['length' => 20, 'notnull' => false]);
        $t->addColumn('banned_at', 'datetime_immutable', ['notnull' => false]);
        $t->addColumn('ban_reason', 'string', ['length' => 200]);
        $t->addColumn('created_at', 'datetime_immutable');
        $t->addColumn('seen_at', 'date_immutable');
        $t->setPrimaryKey(['id']);
        $t->addUniqueIndex(['token_hash']);
        $t->addUniqueIndex(['friend_code']);
        $t->addUniqueIndex(['steam_id']);
        $t->addIndex(['published', 'name_key'], 'player_name');
        $t->addIndex(['seen_at'], 'player_seen');

        $t = $schema->createTable('friendship');
        $t->addColumn('player_id', 'uuid');
        $t->addColumn('friend_id', 'uuid');
        $t->setPrimaryKey(['player_id', 'friend_id']);
        $t->addIndex(['player_id']);
        $t->addIndex(['friend_id']);
        $t->addForeignKeyConstraint('player', ['player_id'], ['id'], ['onDelete' => 'CASCADE'], 'friendship_player_fk');
        $t->addForeignKeyConstraint('player', ['friend_id'], ['id'], ['onDelete' => 'CASCADE'], 'friendship_friend_fk');

        $t = $schema->createTable('cafe_message');
        $t->addColumn('id', 'uuid');
        $t->addColumn('author_id', 'uuid');
        $t->addColumn('text', 'string', ['length' => 140]);
        $t->addColumn('created_at', 'datetime_immutable');
        $t->addColumn('hidden', 'boolean');
        $t->setPrimaryKey(['id']);
        $t->addIndex(['author_id']);
        $t->addIndex(['hidden', 'id'], 'cafe_message_pick');
        $t->addIndex(['created_at'], 'cafe_message_created');
        $t->addForeignKeyConstraint('player', ['author_id'], ['id'], ['onDelete' => 'CASCADE'], 'cafe_message_author_fk');

        $t = $schema->createTable('message_read');
        $t->addColumn('player_id', 'uuid');
        $t->addColumn('message_id', 'uuid');
        $t->setPrimaryKey(['player_id', 'message_id']);
        $t->addIndex(['player_id']);
        $t->addIndex(['message_id']);
        $t->addForeignKeyConstraint('player', ['player_id'], ['id'], ['onDelete' => 'CASCADE'], 'message_read_player_fk');
        $t->addForeignKeyConstraint('cafe_message', ['message_id'], ['id'], ['onDelete' => 'CASCADE'], 'message_read_message_fk');

        $t = $schema->createTable('mod_value');
        $t->addColumn('mod_id', 'string', ['length' => 64]);
        $t->addColumn('player_id', 'uuid');
        $t->addColumn('name', 'string', ['length' => 64]);
        $t->addColumn('json', 'text');
        $t->addColumn('bytes', 'integer');
        $t->addColumn('updated_at', 'datetime_immutable');
        $t->setPrimaryKey(['mod_id', 'player_id', 'name']);
        $t->addIndex(['player_id']);
        $t->addIndex(['mod_id', 'name', 'updated_at'], 'mod_value_recent');
        $t->addForeignKeyConstraint('player', ['player_id'], ['id'], ['onDelete' => 'CASCADE'], 'mod_value_player_fk');

        $t = $schema->createTable('report');
        $t->addColumn('id', 'integer', ['autoincrement' => true]);
        $t->addColumn('reporter_id', 'uuid');
        $t->addColumn('accused_id', 'uuid');
        $t->addColumn('kind', 'string', ['length' => 10]);
        $t->addColumn('target_id', 'string', ['length' => 36]);
        $t->addColumn('reason', 'string', ['length' => 10]);
        $t->addColumn('snapshot', 'json');
        $t->addColumn('created_at', 'datetime_immutable');
        $t->addColumn('resolved', 'boolean');
        $t->setPrimaryKey(['id']);
        $t->addUniqueIndex(['reporter_id', 'kind', 'target_id'], 'report_once');
        $t->addIndex(['reporter_id']);
        $t->addIndex(['accused_id']);
        $t->addIndex(['resolved', 'created_at'], 'report_queue');
        $t->addForeignKeyConstraint('player', ['reporter_id'], ['id'], ['onDelete' => 'CASCADE'], 'report_reporter_fk');
        $t->addForeignKeyConstraint('player', ['accused_id'], ['id'], ['onDelete' => 'CASCADE'], 'report_accused_fk');
    }

    public function down(Schema $schema): void
    {
        foreach (['report', 'mod_value', 'message_read', 'cafe_message', 'friendship', 'player'] as $table) {
            $schema->dropTable($table);
        }
    }
}
