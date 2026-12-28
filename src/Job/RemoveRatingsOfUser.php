<?php

namespace TryHackX\TopicRating\Job;

use Flarum\Queue\AbstractJob;
use TryHackX\TopicRating\RatingWriter;

class RemoveRatingsOfUser extends AbstractJob
{
    public function __construct(protected int $userId, protected int $removalId)
    {
        parent::__construct();
    }

    public function handle(RatingWriter $writer): void
    {
        $writer->removeRestOfUser($this->userId, $this->removalId);
    }
}
