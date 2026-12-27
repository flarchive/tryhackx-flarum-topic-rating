<?php

namespace TryHackX\TopicRating;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int         $id
 * @property int         $discussion_id
 * @property int         $user_id
 * @property int         $rating        half stars, 1 to 10
 * @property string|null $comment
 * @property Carbon      $created_at
 * @property Carbon      $updated_at
 * @property-read Discussion|null $discussion
 * @property-read User|null       $user
 */
class Rating extends AbstractModel
{
    protected $table = 'discussion_ratings';

    public $timestamps = true;

    /**
     * @return BelongsTo<Discussion, $this>
     */
    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
