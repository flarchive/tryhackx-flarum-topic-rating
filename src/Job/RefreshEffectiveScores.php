<?php

namespace TryHackX\TopicRating\Job;

use Flarum\Queue\AbstractJob;
use TryHackX\TopicRating\RatingRecalculator;

class RefreshEffectiveScores extends AbstractJob
{
    public function handle(RatingRecalculator $recalculator): void
    {
        $recalculator->refreshEffective();
    }
}
