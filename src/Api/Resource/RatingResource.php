<?php

namespace TryHackX\TopicRating\Api\Resource;

use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\ShownRatings;

/**
 * Lists the ratings of one topic (`discussion_id`) or of one person (`user_id`), never all of them.
 *
 * @extends AbstractDatabaseResource<Rating>
 */
class RatingResource extends AbstractDatabaseResource
{
    public function __construct(
        protected RatingPolicy $policy,
        protected ShownRatings $shown,
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function type(): string
    {
        return 'discussion-ratings';
    }

    public function model(): string
    {
        return Rating::class;
    }

    public function scope(Builder $query, Context $context): void
    {
        $params = $context->request->getQueryParams();
        $actor = RequestUtil::getActor($context->request);
        $discussion = Discussion::query()->whereVisibleTo($actor)->find((int) ($params['discussion_id'] ?? 0));

        if ($discussion && $this->policy->showsScore($actor, $discussion) && $this->policy->seesRaters($actor, $discussion)) {
            $this->shown->limit($query, $discussion);

            return;
        }

        $person = isset($params['discussion_id']) ? null : User::query()->find((int) ($params['user_id'] ?? 0));

        if ($person && $this->policy->ratingEnabled() && $this->policy->seesRatingsOf($actor, $person)) {
            $query->where('user_id', $person->id)->whereIn('discussion_id', Discussion::query()
                ->whereVisibleTo($actor)
                ->when($actor->id !== $person->id, fn (Builder $topics) => $topics->where('rating_disabled', false))
                ->select('id'));

            return;
        }

        $query->whereRaw('1 = 0');
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultSort('-updatedAt,-id')
                ->defaultInclude(['user'])
                ->paginate(10, 50),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('rating')
                ->get(fn (Rating $rating) => (int) $rating->rating),
            Schema\Str::make('comment')
                ->nullable()
                ->get(fn (Rating $rating) => $this->settings->get('tryhackx-topic-rating.comments_enabled') ? $rating->comment : null),
            Schema\DateTime::make('createdAt'),
            Schema\DateTime::make('updatedAt'),
            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),
            Schema\Relationship\ToOne::make('discussion')
                ->type('discussions')
                ->includable(),
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('createdAt'),
            SortColumn::make('updatedAt'),
            SortColumn::make('rating'),
            SortColumn::make('id'),
        ];
    }
}
