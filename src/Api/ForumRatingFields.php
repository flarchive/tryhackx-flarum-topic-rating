<?php

namespace TryHackX\TopicRating\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use TryHackX\TopicRating\Access\NewcomerGuard;
use TryHackX\TopicRating\Access\RatingPolicy;

class ForumRatingFields
{
    public function __construct(protected RatingPolicy $policy, protected NewcomerGuard $newcomers)
    {
    }

    public function __invoke(): array
    {
        return [
            Schema\Arr::make('tryhackxTopicRatingWait')
                ->nullable()
                ->get(fn ($forum, Context $context) => $this->policy->actorBypassesGlobal($context->getActor()) ? null : $this->newcomers->wait($context->getActor())),
            Schema\Boolean::make('tryhackxTopicRatingSeesRaters')
                ->get(fn ($forum, Context $context) => $this->policy->seesRaters($context->getActor())),
        ];
    }
}
