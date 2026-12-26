<?php

namespace TryHackX\TopicRating\Access;

use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Cache\RateLimiter;
use Psr\Http\Message\ServerRequestInterface;

class RatingThrottler
{
    public function __construct(protected SettingsRepositoryInterface $settings, protected RateLimiter $limiter)
    {
    }

    public function __invoke(ServerRequestInterface $request): ?bool
    {
        $limit = (int) $this->settings->get('tryhackx-topic-rating.rate_limit');
        $actor = RequestUtil::getActor($request);

        if ($limit < 1 || ! $actor->id || $actor->isAdmin() || $request->getAttribute('routeName') !== 'discussion-ratings.create') {
            return null;
        }

        $key = "tryhackx-topic-rating:$actor->id";

        if ($this->limiter->tooManyAttempts($key, $limit)) {
            return true;
        }

        $this->limiter->hit($key);

        return null;
    }
}
