<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('discussions', function (Blueprint $table) {
            $table->index('rating_average', 'discussions_rating_average_index');
            $table->index('rating_count', 'discussions_rating_count_index');
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('discussions', function (Blueprint $table) {
            $table->dropIndex('discussions_rating_average_index');
            $table->dropIndex('discussions_rating_count_index');
        });
    },
];
