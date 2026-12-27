<?php

namespace TryHackX\TopicRating\Listener;

use Flarum\Tags\Event\DiscussionWasTagged;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;
use TryHackX\TopicRating\RatingRecalculator;

class RefreshScoreWhenRetagged
{
    public function __construct(
        protected AuthorModeResolver $modes,
        protected RatingRecalculator $recalculator
    ) {
    }

    public function handle(DiscussionWasTagged $event): void
    {
        if ($this->modes->configuredMode() === AuthorMode::DEFAULT || ! $this->modes->scopeTagIds()) {
            return;
        }

        $this->recalculator->refreshEffective([(int) $event->discussion->id]);
    }
}
