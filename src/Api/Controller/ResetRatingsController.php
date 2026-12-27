<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\RatingWriter;

class ResetRatingsController implements RequestHandlerInterface
{
    public function __construct(protected RatingWriter $writer)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $discussion = Discussion::whereVisibleTo($actor)->findOrFail(Arr::get($request->getQueryParams(), 'id'));
        $actor->assertCan('rate.reset', $discussion);

        return new JsonResponse(['success' => true, 'removed' => $this->writer->removeAllOfDiscussion($actor, $discussion)]);
    }
}
