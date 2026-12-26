<?php

namespace TryHackX\TopicRating\Api\Controller;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingWriter;
use TryHackX\TopicRating\ShownRatings;

class PollRatingController implements RequestHandlerInterface
{
    public function __construct(
        protected AuthorModeResolver $authorModes,
        protected RatingPolicy $policy,
        protected ShownRatings $shown,
        protected RatingWriter $writer
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = $request->getQueryParams();
        $since = Arr::get($params, 'since');
        $actor = RequestUtil::getActor($request);
        $discussion = Discussion::whereVisibleTo($actor)->findOrFail((int) Arr::get($params, 'discussion_id'));
        $authorMode = $this->authorModes->resolve($discussion);
        $visible = $this->policy->showsScore($actor, $discussion);
        $own = $actor->id ? Rating::query()->where('discussion_id', $discussion->id)->where('user_id', $actor->id)->first() : null;

        $result = [
            'ratingAverage' => $visible ? (float) $discussion->rating_average : 0.0,
            'ratingCount' => $visible ? (int) $discussion->rating_count : 0,
            'lastRatedAt' => $visible && $discussion->last_rated_at ? Carbon::parse($discussion->last_rated_at)->toIso8601String() : null,
            'ratingDisabled' => (bool) $discussion->rating_disabled,
            'ratingFrozen' => $this->policy->isFrozen($discussion),
            'ratingAuthorMode' => $authorMode,
            'authorRating' => $visible && AuthorMode::exposesAuthorRating($authorMode) && $discussion->author_rating !== null
                ? (int) $discussion->author_rating
                : null,
            'serverTime' => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        if ($actor->can('rate.reset', $discussion)) {
            $result['ratingTotalCount'] = (int) $discussion->community_rating_count + ($discussion->author_rating !== null ? 1 : 0);
        }

        if ($actor->id) {
            $result['userRating'] = $own ? (int) $own->rating : null;
        }

        // Dates have whole seconds, so ">=" may repeat a rating but never misses one.
        if ($visible && is_string($since) && $since !== '' && ($sinceTime = strtotime($since)) !== false) {
            $result['hasNewRatings'] = Rating::query()->where('discussion_id', $discussion->id)->where('updated_at', '>=', gmdate('Y-m-d H:i:s', $sinceTime))->exists();
        }

        if (Arr::get($params, 'details')) {
            $result['spread'] = $visible ? $this->shown->spread($discussion) : null;
            $result['seesRaters'] = $this->policy->seesRaters($actor, $discussion);
            $result['mayComment'] = $this->writer->commentsAllowed($actor, $discussion);
            $result['userComment'] = $own?->comment;
        }

        return new JsonResponse($result);
    }
}
