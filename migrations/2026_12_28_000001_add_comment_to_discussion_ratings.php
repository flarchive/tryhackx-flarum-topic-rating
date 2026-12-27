<?php

use Flarum\Database\Migration;

return Migration::addColumns('discussion_ratings', [
    'comment' => ['string', 'length' => 200, 'nullable' => true],
]);
