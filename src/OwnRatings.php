<?php

namespace TryHackX\TopicRating;

use Flarum\Discussion\Discussion;
use Flarum\User\User;

class OwnRatings
{
    protected const AT_ONCE = 500;

    /** @var \WeakMap<Discussion, true> */
    protected \WeakMap $seen;

    /** @var \WeakMap<User, array<int, int|null>> */
    protected \WeakMap $known;

    public function __construct()
    {
        $this->seen = new \WeakMap();
        $this->known = new \WeakMap();
    }

    public function seen(Discussion $discussion): void
    {
        $this->seen[$discussion] = true;
    }

    public function of(User $actor, Discussion $discussion): ?int
    {
        $known = $this->known[$actor] ?? [];

        if (! array_key_exists($discussion->id, $known)) {
            $ids = [$discussion->id => true];

            foreach ($this->seen as $other => $seen) {
                if ($other->id && ! array_key_exists($other->id, $known)) {
                    $ids[$other->id] = true;
                }
            }

            $ids = array_slice(array_keys($ids), 0, self::AT_ONCE);
            $given = Rating::query()->where('user_id', $actor->id)->whereIn('discussion_id', $ids)->pluck('rating', 'discussion_id');

            foreach ($ids as $id) {
                $known[$id] = isset($given[$id]) ? (int) $given[$id] : null;
            }

            $this->known[$actor] = $known;
        }

        return $known[$discussion->id];
    }
}
