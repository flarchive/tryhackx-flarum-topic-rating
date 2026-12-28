<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\RatingWriter;

class CreateRatingController implements RequestHandlerInterface
{
    public function __construct(protected RatingWriter $writer, protected RatingPolicy $policy, protected TranslatorInterface $translator)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $data = Arr::get($request->getParsedBody(), 'data.attributes', []);
        $comment = Arr::get($data, 'comment');
        $discussion = Discussion::whereVisibleTo($actor)->findOrFail((int) Arr::get($data, 'discussionId'));

        if ($discussion->rating_disabled || $this->policy->isFrozen($discussion)) {
            throw new ValidationException([
                'rating' => $this->translator->trans('tryhackx-topic-rating.api.'.($discussion->rating_disabled ? 'rating_disabled' : 'rating_frozen')),
            ]);
        }

        $actor->assertCan('rate', $discussion);

        $rating = $this->writer->rate($actor, $discussion, (int) Arr::get($data, 'rating'), is_string($comment) ? $comment : null);

        return new JsonResponse(['rating' => (int) $rating->rating, 'comment' => $rating->comment, 'discussionId' => $discussion->id]);
    }
}
