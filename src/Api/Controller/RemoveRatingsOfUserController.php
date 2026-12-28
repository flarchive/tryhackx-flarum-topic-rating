<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingWriter;

class RemoveRatingsOfUserController implements RequestHandlerInterface
{
    public function __construct(protected RatingWriter $writer)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertAdmin();

        $userId = (int) $request->getAttribute('routeParameters')['id'];

        return new JsonResponse(['removed' => $this->writer->removeAllOfUser($actor, $userId), 'left' => Rating::query()->where('user_id', $userId)->count()]);
    }
}
