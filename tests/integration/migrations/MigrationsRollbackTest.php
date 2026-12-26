<?php

namespace TryHackX\TopicRating\Tests\integration\migrations;

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class MigrationsRollbackTest extends RatingTestCase
{
    #[Test]
    public function every_migration_can_be_rolled_back(): void
    {
        $config = $this->database()->getConfig();

        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MySQL and MariaDB only.');
        }

        $name = $config['database'].'_migrations';
        $manager = new Manager();
        $manager->addConnection(['database' => null] + $config, 'server');
        $server = $manager->getConnection('server');
        $server->statement("DROP DATABASE IF EXISTS `$name`");
        $server->statement("CREATE DATABASE `$name`");

        try {
            $manager->addConnection(['database' => $name] + $config, 'fresh');
            $schema = $manager->getConnection('fresh')->getSchemaBuilder();
            $schema->create('users', fn (Blueprint $table) => $table->increments('id'));
            $schema->create('discussions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
            });
            $schema->create('groups', fn (Blueprint $table) => $table->increments('id'));
            $schema->getConnection()->table('groups')->insert([['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]]);
            $schema->create('settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
            });
            $schema->create('group_permission', function (Blueprint $table) {
                $table->unsignedInteger('group_id');
                $table->string('permission', 100);
                $table->dateTime('created_at')->nullable();
                $table->primary(['group_id', 'permission']);
            });

            $files = glob(__DIR__.'/../../../migrations/*.php');

            foreach ($files as $file) {
                (require $file)['up']($schema);
            }

            $this->assertTrue($schema->hasTable('discussion_ratings'));

            foreach (array_reverse($files) as $file) {
                (require $file)['down']($schema);
            }

            $this->assertFalse($schema->hasTable('discussion_ratings'));
            $this->assertSame(['id', 'user_id'], $schema->getColumnListing('discussions'));
        } finally {
            $server->statement("DROP DATABASE IF EXISTS `$name`");
        }
    }
}
