<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingWriter;

class RemoveRatingController implements RequestHandlerInterface
{
    public function __construct(protected RatingWriter $writer)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $params = $request->getAttribute('routeParameters');
        $rating = Rating::query()->findOrFail((int) $params['id']);

        $actor->assertCan('rate.remove', Discussion::whereVisibleTo($actor)->findOrFail($rating->discussion_id));

        if (($params['part'] ?? null) === 'comment') {
            $this->writer->removeComment($rating);
        } else {
            $this->writer->remove($actor, $rating);
        }

        return new EmptyResponse(204);
    }
}
