<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('discussion_ratings', function (Blueprint $table) {
            $table->index('user_id', 'discussion_ratings_user_id_index');
            $table->index(['discussion_id', 'updated_at'], 'discussion_ratings_discussion_updated_index');
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('discussion_ratings', function (Blueprint $table) {
            $table->dropIndex('discussion_ratings_discussion_updated_index');
        });
    },
];
