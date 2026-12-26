<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        if (! $schema->hasTable('tags') || ! $schema->hasColumn('tags', 'position')) {
            return;
        }

        $db = $schema->getConnection();
        $key = 'tryhackx-topic-rating.tag_config';
        $stored = json_decode((string) $db->table('settings')->where('key', $key)->value('value'), true);

        if (! empty($stored) || ! $db->table('discussion_ratings')->exists()) {
            return;
        }

        $config = $db->table('tags')
            ->whereNull('position')
            ->whereNull('parent_id')
            ->pluck('id')
            ->mapWithKeys(fn ($id) => [(string) $id => ['state' => 'enabled']]);

        if ($config->isNotEmpty()) {
            $db->table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($config, JSON_FORCE_OBJECT)]);
        }
    },
    'down' => function (Builder $schema) {
    },
];
