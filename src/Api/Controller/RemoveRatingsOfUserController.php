<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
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

        return new JsonResponse(['removed' => $this->writer->removeAllOfUser($actor, (int) $request->getAttribute('routeParameters')['id'])]);
    }
}
