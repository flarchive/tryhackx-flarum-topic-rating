<?php

namespace TryHackX\TopicRating;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\TopicRating\Job\NotifyAuthor;
use TryHackX\TopicRating\Job\RemoveRatingsOfUser;

class RatingWriter
{
    public const COMMENT_LENGTH = 200;

    public function __construct(
        protected RatingRecalculator $recalculator,
        protected ConnectionInterface $db,
        protected SettingsRepositoryInterface $settings,
        protected ExtensionManager $extensions,
        protected TranslatorInterface $translator,
        protected Queue $queue
    ) {
    }

    /**
     * @param string|null $comment null leaves the opinion as it is, an empty text removes it
     */
    public function rate(User $actor, Discussion $discussion, int $value, ?string $comment = null): Rating
    {
        if ($value < 1 || $value > 10) {
            throw new ValidationException(['rating' => $this->translator->trans('tryhackx-topic-rating.api.rating_out_of_range')]);
        }

        $comment = $comment === null ? null : trim((string) preg_replace('/\s+/u', ' ', $comment));

        if ($comment) {
            $this->assertMayComment($actor, $discussion, $comment);
        }

        $rating = $this->recalculator->write($discussion->id, function () use ($actor, $discussion, $value, $comment): Rating {
            $rating = Rating::query()->where('discussion_id', $discussion->id)->where('user_id', $actor->id)->first() ?? new Rating();
            $rating->discussion_id = $discussion->id;
            $rating->user_id = $actor->id;
            $rating->rating = $value;

            if ($comment !== null) {
                $rating->comment = $comment ?: null;
            }

            $rating->save();

            return $rating;
        });

        if ($rating->wasRecentlyCreated) {
            $this->tellAuthor($discussion, $rating->created_at);
        }

        return $rating;
    }

    public function withdraw(User $actor, Discussion $discussion): void
    {
        $this->recalculator->write($discussion->id, fn () => Rating::query()
            ->where('discussion_id', $discussion->id)
            ->where('user_id', $actor->id)
            ->firstOrFail()
            ->delete());

        $this->tellAuthor($discussion);
    }

    public function remove(User $actor, Rating $rating): void
    {
        $this->recalculator->write($rating->discussion_id, fn () => $rating->delete());
        $this->log($actor, 1, $rating->user_id, $rating->discussion_id);

        if ($rating->discussion) {
            $this->tellAuthor($rating->discussion);
        }
    }

    public function removeComment(Rating $rating): void
    {
        $rating->timestamps = false;
        $rating->comment = null;
        $rating->save();
    }

    public function removeAllOfDiscussion(User $actor, Discussion $discussion): int
    {
        $removed = (int) $this->recalculator->write($discussion->id, fn () => Rating::query()->where('discussion_id', $discussion->id)->delete());

        if ($removed) {
            $this->log($actor, $removed, null, $discussion->id);
            $this->tellAuthor($discussion);
        }

        return $removed;
    }

    public function removeAllOfUser(User $actor, int $userId): int
    {
        $ids = $this->recalculator->ratedBy($userId);

        if (! $ids) {
            return 0;
        }

        $removalId = 0;

        $this->recalculator->takeBack($userId, array_slice($ids, 0, RatingRecalculator::BATCH), function (int $removed) use ($actor, $userId, &$removalId): void {
            $removalId = $this->log($actor, $removed, $userId, null);
        });

        if (count($ids) > RatingRecalculator::BATCH) {
            $this->queue->push(new RemoveRatingsOfUser($userId, $removalId));
        }

        return count($ids);
    }

    public function removeRestOfUser(int $userId, int $removalId): void
    {
        $this->recalculator->takeBack($userId, null, function (int $removed) use ($removalId): void {
            $this->db->table('discussion_rating_removals')->where('id', $removalId)->increment('amount', $removed);
        });
    }

    public function commentsAllowed(User $actor, Discussion $discussion): bool
    {
        return (bool) $this->settings->get('tryhackx-topic-rating.comments_enabled')
            && $actor->can('reply', $discussion)
            && (! $this->extensions->isEnabled('flarum-approval') || $actor->can('replyWithoutApproval', $discussion));
    }

    protected function assertMayComment(User $actor, Discussion $discussion, string $comment): void
    {
        if (! $this->commentsAllowed($actor, $discussion)) {
            throw new ValidationException(['comment' => $this->translator->trans('tryhackx-topic-rating.api.comment_not_allowed')]);
        }

        if (mb_strlen($comment) > self::COMMENT_LENGTH) {
            throw new ValidationException(['comment' => $this->translator->trans('tryhackx-topic-rating.api.comment_too_long', ['{max}' => self::COMMENT_LENGTH])]);
        }
    }

    protected function log(User $actor, int $amount, ?int $userId, ?int $discussionId): int
    {
        return $this->db->table('discussion_rating_removals')->insertGetId([
            'actor_id' => $actor->id,
            'user_id' => $userId,
            'discussion_id' => $discussionId,
            'amount' => $amount,
            'created_at' => Carbon::now(),
        ]);
    }

    protected function tellAuthor(Discussion $discussion, ?Carbon $since = null): void
    {
        if ($discussion->user_id) {
            $this->queue->push(new NotifyAuthor($discussion->id, $since?->toIso8601String()));
        }
    }
}
