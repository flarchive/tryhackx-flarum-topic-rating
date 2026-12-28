<?php

namespace TryHackX\TopicRating\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;
use TryHackX\TopicRating\OwnRatings;
use TryHackX\TopicRating\RatingWriter;

class DiscussionRatingFields
{
    public function __construct(
        protected RatingPolicy $policy,
        protected AuthorModeResolver $authorModes,
        protected RatingWriter $writer,
        protected OwnRatings $own
    ) {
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
                ->get(fn (Discussion $discussion, Context $context) => $context->getActor()->id ? $this->own->of($context->getActor(), $discussion) : null),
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
}
