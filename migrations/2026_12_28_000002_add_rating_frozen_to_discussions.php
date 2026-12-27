<?php

use Flarum\Database\Migration;

return Migration::addColumns('discussions', [
    'rating_frozen' => ['boolean', 'default' => false],
]);
