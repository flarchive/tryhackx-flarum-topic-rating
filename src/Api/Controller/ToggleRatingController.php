<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\Access\RatingPolicy;

class ToggleRatingController implements RequestHandlerInterface
{
    public function __construct(protected RatingPolicy $policy)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $discussion = Discussion::whereVisibleTo($actor)->findOrFail(Arr::get($request->getQueryParams(), 'id'));
        $actor->assertCan('rate.toggle', $discussion);

        $state = Arr::get($request->getParsedBody(), 'state');
        $disabled = Arr::get($request->getParsedBody(), 'disabled');

        if (in_array($state, ['open', 'frozen', 'hidden'], true)) {
            $discussion->rating_disabled = $state === 'hidden';
            $discussion->rating_frozen = $state === 'frozen';
        } else {
            $discussion->rating_disabled = $disabled === null ? ! $discussion->rating_disabled : filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
        }

        $discussion->save();

        return new JsonResponse([
            'ratingDisabled' => (bool) $discussion->rating_disabled,
            'ratingFrozen' => $this->policy->isFrozen($discussion),
        ]);
    }
}
