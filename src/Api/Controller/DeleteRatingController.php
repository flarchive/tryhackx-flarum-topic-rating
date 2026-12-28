<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\RatingWriter;

class DeleteRatingController implements RequestHandlerInterface
{
    public function __construct(protected RatingWriter $writer, protected RatingPolicy $policy, protected TranslatorInterface $translator)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $discussion = Discussion::whereVisibleTo($actor)->findOrFail((int) Arr::get($request->getParsedBody(), 'data.attributes.discussionId'));
        $actor->assertPermission($this->policy->ratingEnabled());

        if (! $discussion->rating_disabled && $this->policy->isFrozen($discussion)) {
            throw new ValidationException(['rating' => $this->translator->trans('tryhackx-topic-rating.api.rating_frozen')]);
        }

        $this->writer->withdraw($actor, $discussion);

        return new EmptyResponse(204);
    }
}
