<?php

use Flarum\Database\Migration;
use Flarum\Group\Group;

return Migration::addPermissions([
    'tryhackx-topic-rating.viewRaters' => Group::GUEST_ID,
    'discussion.rate.remove' => Group::MODERATOR_ID,
]);
