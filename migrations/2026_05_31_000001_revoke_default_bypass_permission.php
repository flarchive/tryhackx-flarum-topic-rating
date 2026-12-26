<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $db = $schema->getConnection();
        $db->table('group_permission')
            ->where('permission', 'discussion.rate.bypass')
            ->delete();
    },
    'down' => function (Builder $schema) {
    },
];
