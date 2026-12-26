<?php

namespace TryHackX\TopicRating\Access;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;

/**
 * Keeps ratings from accounts made only to push a score up or down.
 */
class NewcomerGuard
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function blocks(User $actor): bool
    {
        return $this->wait($actor) !== null;
    }

    /**
     * @return array{until: string|null, posts: int|null}|null what is still missing, null when nothing is
     */
    public function wait(User $actor): ?array
    {
        if (! $actor->id) {
            return null;
        }

        $days = $this->number('min_account_days');
        $until = $days && $actor->joined_at ? $actor->joined_at->copy()->addDays($days) : null;
        $until = $until?->isFuture() ? $until->toIso8601String() : null;
        $posts = max(0, $this->number('min_posts') - (int) $actor->comment_count) ?: null;

        return $until || $posts ? ['until' => $until, 'posts' => $posts] : null;
    }

    protected function number(string $key): int
    {
        return max(0, (int) $this->settings->get("tryhackx-topic-rating.$key"));
    }
}
