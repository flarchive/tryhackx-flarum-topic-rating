<?php

namespace TryHackX\TopicRating\Listener;

use Flarum\User\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingRecalculator;

class ReleaseRatingsOfDeletedUser
{
    /** @var array<int, array<int, int>> user id => rated discussion ids */
    protected array $pending = [];

    public function __construct(
        protected Container $container
    ) {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen('eloquent.deleting: ' . User::class, $this->deleting(...));
        $events->listen('eloquent.deleted: ' . User::class, $this->deleted(...));
    }

    public function deleting(User $user): void
    {
        if (! $user->id) {
            return;
        }

        $ids = Rating::query()->where('user_id', $user->id)->pluck('discussion_id')->all();
        if ($ids) {
            $this->pending[(int) $user->id] = $ids;
        }
    }

    public function deleted(User $user): void
    {
        $ids = $this->pending[(int) $user->id] ?? [];
        unset($this->pending[(int) $user->id]);

        if (! $ids) {
            return;
        }

        Rating::query()->where('user_id', $user->id)->delete();

        $this->container->make(RatingRecalculator::class)->recalculateMany($ids);
    }
}
