<?php

namespace TryHackX\TopicRating\Provider;

use Flarum\Discussion\Discussion;
use Flarum\Foundation\AbstractServiceProvider;
use Illuminate\Contracts\Events\Dispatcher;
use TryHackX\TopicRating\OwnRatings;

class TopicRatingServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(OwnRatings::class);
    }

    public function boot(Dispatcher $events, OwnRatings $own): void
    {
        $events->listen('eloquent.retrieved: '.Discussion::class, $own->seen(...));
    }
}
