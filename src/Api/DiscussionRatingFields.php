<?php

namespace TryHackX\TopicRating\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\User\User;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingWriter;

class DiscussionRatingFields
{
    protected const PRELOAD_CAP = 5000;

    /**
     * The actor's own ratings, loaded once per request. Keyed by the actor object and not by the id,
     * because these fields outlive a single request.
     *
     * @var \WeakMap<User, object{ratings: array<int, int>, complete: bool, misses: array<int, int|null>}>
     */
    protected \WeakMap $actorRatings;

    public function __construct(
        protected RatingPolicy $policy,
        protected AuthorModeResolver $authorModes,
        protected RatingWriter $writer
    ) {
        $this->actorRatings = new \WeakMap();
    }

    public function __invoke(): array
    {
        return [
            Schema\Integer::make('ratingCount')
                ->get(fn (Discussion $discussion, Context $context) => $this->policy->showsScore($context->getActor(), $discussion) ? (int) $discussion->rating_count : 0),
            Schema\Number::make('ratingAverage')
                ->get(fn (Discussion $discussion, Context $context) => $this->policy->showsScore($context->getActor(), $discussion) ? (float) $discussion->rating_average : 0.0),
            Schema\DateTime::make('lastRatedAt')
                ->nullable()
                ->get(fn (Discussion $discussion, Context $context) => $this->policy->showsScore($context->getActor(), $discussion) ? $discussion->last_rated_at : null),
            Schema\Boolean::make('ratingDisabled')
                ->get(fn (Discussion $discussion) => (bool) $discussion->rating_disabled),
            Schema\Boolean::make('ratingFrozen')
                ->get(fn (Discussion $discussion) => $this->policy->isFrozen($discussion)),
            Schema\Boolean::make('canRate')
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->can('rate', $discussion)),
            Schema\Boolean::make('canRateRequiresActivation')
                ->get(function (Discussion $discussion, Context $context): bool {
                    $actor = $context->getActor();

                    return $actor->id
                        && ! $actor->is_email_confirmed
                        && ! $actor->can('rate', $discussion)
                        && $this->policy->effectiveActor($actor, true)->can('rate', $discussion);
                }),
            Schema\Str::make('ratingDisplayMode')
                ->get(fn (Discussion $discussion, Context $context) => $this->policy->displayMode($context->getActor(), $discussion)),
            Schema\Boolean::make('canToggleRating')
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->can('rate.toggle', $discussion)),
            Schema\Boolean::make('canResetRatings')
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->can('rate.reset', $discussion)),
            Schema\Boolean::make('canRemoveRatings')
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->can('rate.remove', $discussion)),
            Schema\Integer::make('ratingTotalCount')
                ->visible(fn (Discussion $discussion, Context $context) => $context->getActor()->can('rate.reset', $discussion))
                ->get(fn (Discussion $discussion) => (int) $discussion->community_rating_count + ($discussion->author_rating !== null ? 1 : 0)),
            Schema\Str::make('ratingAuthorMode')
                ->get(fn (Discussion $discussion) => $this->authorModes->resolve($discussion)),
            Schema\Integer::make('authorRating')
                ->nullable()
                ->get(fn (Discussion $discussion, Context $context) => $discussion->author_rating !== null
                    && AuthorMode::exposesAuthorRating($this->authorModes->resolve($discussion))
                    && $this->policy->showsScore($context->getActor(), $discussion) ? (int) $discussion->author_rating : null),
            Schema\Boolean::make('ratingViewerIsAuthor')
                ->get(fn (Discussion $discussion, Context $context) => $this->policy->isAuthor($context->getActor(), $discussion)),
            Schema\Integer::make('userRating')
                ->nullable()
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->id ? $this->userRatingFor($context->getActor(), (int) $discussion->id) : null),
            Schema\Integer::make('initialRating')
                ->nullable()
                ->min(1)
                ->max(10)
                ->visible(false)
                ->writable(fn (Discussion $discussion, Context $context) => $context->creating())
                ->set(fn () => null)
                ->save(function (Discussion $discussion, ?int $value, Context $context): void {
                    $discussion = Discussion::query()->find($discussion->id);

                    if ($value && $discussion && $context->getActor()->can('rate', $discussion)) {
                        $this->writer->rate($context->getActor(), $discussion, $value);
                    }
                }),
        ];
    }

    protected function userRatingFor(User $actor, int $discussionId): ?int
    {
        $cache = $this->actorRatingsFor($actor);

        if (array_key_exists($discussionId, $cache->ratings)) {
            return $cache->ratings[$discussionId];
        }
        if ($cache->complete) {
            return null;
        }
        if (! array_key_exists($discussionId, $cache->misses)) {
            $rating = Rating::query()->where('user_id', $actor->id)->where('discussion_id', $discussionId)->value('rating');
            $cache->misses[$discussionId] = $rating === null ? null : (int) $rating;
        }

        return $cache->misses[$discussionId];
    }

    /**
     * @return object{ratings: array<int, int>, complete: bool, misses: array<int, int|null>}
     */
    protected function actorRatingsFor(User $actor): object
    {
        if (! isset($this->actorRatings[$actor])) {
            $rows = Rating::query()->where('user_id', $actor->id)->orderByDesc('id')->limit(self::PRELOAD_CAP + 1)->pluck('rating', 'discussion_id');

            $this->actorRatings[$actor] = (object) [
                'ratings' => $rows->take(self::PRELOAD_CAP)->map(fn ($rating) => (int) $rating)->all(),
                'complete' => $rows->count() <= self::PRELOAD_CAP,
                'misses' => [],
            ];
        }

        return $this->actorRatings[$actor];
    }
}
