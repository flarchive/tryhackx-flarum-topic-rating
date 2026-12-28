<?php

namespace TryHackX\TopicRating\Api;

use Flarum\Api\Context;
use Flarum\Api\Resource\UserResource;
use Flarum\Api\Schema;
use Flarum\User\User;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\Rating;

class UserRatingFields
{
    public function __construct(protected RatingPolicy $policy)
    {
    }

    public function __invoke(): array
    {
        $visible = fn (User $user, Context $context): bool => $context->showing(UserResource::class)
            && $this->policy->ratingEnabled()
            && $this->policy->seesRatingsOf($context->getActor(), $user);

        return [
            Schema\Integer::make('topicRatingsCount')
                ->visible($visible)
                ->get(fn (User $user) => Rating::query()->where('user_id', $user->id)->count()),
        ];
    }
}
