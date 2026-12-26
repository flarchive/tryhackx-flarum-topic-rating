<?php

namespace TryHackX\TopicRating\Job;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Notification\Notification;
use Flarum\Notification\NotificationSyncer;
use Flarum\Queue\AbstractJob;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;
use TryHackX\TopicRating\Notification\NewRatingsBlueprint;
use TryHackX\TopicRating\Rating;

/**
 * One notification per topic and day for its author: how many new ratings and the average, without names.
 */
class NotifyAuthor extends AbstractJob
{
    public function __construct(protected int $discussionId, protected ?string $since)
    {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications, RatingPolicy $policy, AuthorModeResolver $authorModes): void
    {
        $discussion = Discussion::query()->with('user')->find($this->discussionId);
        $author = $discussion?->user;

        if (! $author || ! $policy->showsScore($author, $discussion) || $authorModes->resolve($discussion) === AuthorMode::AUTHOR_ONLY) {
            return;
        }

        $open = Notification::query()
            ->where('type', NewRatingsBlueprint::getType())
            ->where('user_id', $author->id)
            ->where('subject_id', $discussion->id)
            ->where('is_deleted', false)
            ->latest('id')
            ->first();

        if ($open && Carbon::parse($open->data['since'] ?? 0)->isBefore(Carbon::now()->subDay())) {
            $open = null;
        }

        $since = $open?->data['since'] ?? $this->since;

        if (! $since) {
            return;
        }

        $count = Rating::query()
            ->where('discussion_id', $discussion->id)
            ->where('user_id', '!=', $author->id)
            ->where('created_at', '>=', Carbon::parse($since)->setTimezone('UTC')->startOfSecond())
            ->count();

        if (! $count) {
            if ($open) {
                $open->is_deleted = true;
                $open->save();
            }
        } elseif ($open) {
            $open->data = ['count' => $count, 'average' => (float) $discussion->rating_average, 'since' => $since];

            if ($this->since) {
                $open->created_at = Carbon::now();
                $open->read_at = null;
            }

            $open->save();
        } else {
            $notifications->sync(new NewRatingsBlueprint($discussion, $count, (float) $discussion->rating_average, $since), [$author]);
        }

        Notification::forgetCachedCounts([$author->id]);
    }
}
