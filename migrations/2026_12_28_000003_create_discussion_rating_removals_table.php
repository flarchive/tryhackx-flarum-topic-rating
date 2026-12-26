<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('discussion_rating_removals', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('actor_id')->nullable();
    $table->unsignedInteger('user_id')->nullable();
    $table->unsignedInteger('discussion_id')->nullable();
    $table->unsignedInteger('amount');
    $table->dateTime('created_at');
});
