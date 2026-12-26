<?php

namespace TryHackX\TopicRating\Access;

use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Group\Group;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;
use TryHackX\TopicRating\AuthorMode;
use TryHackX\TopicRating\AuthorModeResolver;

class RatingPolicy extends AbstractPolicy
{
    protected ?array $cachedBypassGroups = null;

    /** @var \WeakMap<User, array<int, string>> */
    protected \WeakMap $cachedActorGroupIds;

    /** @var \WeakMap<User, User> */
    protected \WeakMap $activatedActors;

    /** @var \WeakMap<Discussion, \WeakMap<User, string>> */
    protected \WeakMap $displayModes;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected ExtensionManager $extensions,
        protected AuthorModeResolver $authorModes,
        protected TagRules $tagRules,
        protected NewcomerGuard $newcomers
    ) {
        $this->cachedActorGroupIds = new \WeakMap();
        $this->activatedActors = new \WeakMap();
        $this->displayModes = new \WeakMap();
    }

    public function rate(User $actor, Discussion $discussion): string
    {
        if (! $this->ratingEnabled() || $discussion->rating_disabled || $this->isFrozen($discussion) || $this->authorRuleBlocks($actor, $discussion)) {
            return $this->deny();
        }

        $effective = $this->effectiveActor($actor);

        if ($effective->id && ! $effective->is_email_confirmed && ! $effective->isAdmin()) {
            return $this->deny();
        }

        if ($this->actorBypassesGlobal($effective)) {
            return $this->forceAllow();
        }

        if ($this->newcomers->blocks($effective)) {
            return $this->deny();
        }

        $allow = $effective === $actor ? $this->allow() : $this->forceAllow();

        if (! $this->extensions->isEnabled('flarum-tags')) {
            return $this->actorHasPermission($effective, 'discussion.rate') ? $allow : $this->deny();
        }

        $tags = $this->loadDiscussionTags($discussion);

        if ($tags->isEmpty()) {
            return $this->untaggedRatingEnabled() && $this->actorHasPermission($effective, 'discussion.rate') ? $allow : $this->deny();
        }

        $groups = $this->actorGroupIds($effective);

        foreach ($this->tagRules->statesFor($tags) as $config) {
            if ($config['state'] === 'groups' && array_intersect($groups, array_map('strval', $config['groups'] ?? []))) {
                return $this->forceAllow();
            }

            if ($config['state'] === 'enabled' && $this->hasRatePermission($effective, $tags)) {
                return $allow;
            }
        }

        return $this->deny();
    }

    public function displayMode(User $actor, Discussion $discussion): string
    {
        $this->displayModes[$discussion] ??= new \WeakMap();

        return $this->displayModes[$discussion][$actor] ??= $this->computeDisplayMode($actor, $discussion);
    }

    public function showsScore(User $actor, Discussion $discussion): bool
    {
        if (! $discussion->rating_disabled && in_array($this->displayMode($actor, $discussion), ['rate', 'readonly'], true)) {
            return true;
        }

        return $actor->can('rate.reset', $discussion);
    }

    protected function computeDisplayMode(User $actor, Discussion $discussion): string
    {
        if (! $this->ratingEnabled() || $this->ratingForcedHidden($discussion)) {
            return 'hidden';
        }

        if ($actor->can('rate', $discussion)) {
            return 'rate';
        }

        if ($this->settings->get('tryhackx-topic-rating.hide_disabled_ratings', true) && $this->isRatingDisabled($discussion)) {
            return 'hidden';
        }

        if ($this->isFrozen($discussion) || $this->authorRuleBlocks($actor, $discussion) || $this->newcomers->blocks($actor)) {
            return 'readonly';
        }

        $mode = (string) $this->settings->get('tryhackx-topic-rating.display_when_restricted', 'readonly');

        return in_array($mode, ['readonly', 'hidden', 'message'], true) ? $mode : 'readonly';
    }

    public function effectiveActor(User $actor, bool $force = false): User
    {
        if (! $actor->id || $actor->is_email_confirmed || (! $force && ! $this->settings->get('tryhackx-topic-rating.allow_unactivated', false))) {
            return $actor;
        }

        return $this->activatedActors[$actor] ??= tap(
            User::query()->findOrFail($actor->id),
            fn (User $user) => $user->is_email_confirmed = true
        );
    }

    public function isRatingDisabled(Discussion $discussion): bool
    {
        if ($discussion->rating_disabled) {
            return true;
        }

        if (! $this->extensions->isEnabled('flarum-tags')) {
            return false;
        }

        $tags = $this->loadDiscussionTags($discussion);

        if ($tags->isEmpty()) {
            return ! $this->untaggedRatingEnabled();
        }

        return $this->tagRules->allDisabled($tags);
    }

    /**
     * The result stays, but nobody can add, change or withdraw a rating.
     */
    public function isFrozen(Discussion $discussion): bool
    {
        return $discussion->rating_frozen
            || ($discussion->is_locked && $this->extensions->isEnabled('flarum-lock') && $this->settings->get('tryhackx-topic-rating.freeze_locked'));
    }

    public function seesRaters(User $actor, ?Discussion $discussion = null): bool
    {
        return $actor->hasPermission('tryhackx-topic-rating.viewRaters')
            || ($discussion !== null && ($actor->can('rate.remove', $discussion) || $actor->can('rate.reset', $discussion)));
    }

    public function seesRatingsOf(User $actor, User $person): bool
    {
        return $actor->id === $person->id || ($person->getPreference('tryhackxShowRatings') && $this->seesRaters($actor));
    }

    public function authorRuleBlocks(User $actor, Discussion $discussion): bool
    {
        return match ($this->authorModes->resolve($discussion)) {
            AuthorMode::EXCLUDE => $this->isAuthor($actor, $discussion),
            AuthorMode::AUTHOR_ONLY => ! $this->isAuthor($actor, $discussion),
            default => false,
        };
    }

    public function isAuthor(User $actor, Discussion $discussion): bool
    {
        return $actor->id && $discussion->user_id && (int) $discussion->user_id === (int) $actor->id;
    }

    public function ratingEnabled(): bool
    {
        return (bool) $this->settings->get('tryhackx-topic-rating.enabled', true);
    }

    public function untaggedRatingEnabled(): bool
    {
        return (bool) $this->settings->get('tryhackx-topic-rating.untagged_enabled', true);
    }

    public function ratingForcedHidden(Discussion $discussion): bool
    {
        return $this->extensions->isEnabled('flarum-tags')
            && ! $this->untaggedRatingEnabled()
            && $this->loadDiscussionTags($discussion)->isEmpty();
    }

    public function actorBypassesGlobal(User $actor): bool
    {
        return (bool) array_intersect($this->actorGroupIds($actor), $this->getBypassGroups());
    }

    protected function hasRatePermission(User $actor, $tags): bool
    {
        $restricted = $tags->filter(fn ($tag) => (bool) $tag->is_restricted);

        return $restricted->isEmpty()
            ? $this->actorHasPermission($actor, 'discussion.rate')
            : $restricted->every(fn ($tag) => $this->actorHasPermission($actor, 'tag'.$tag->id.'.discussion.rate'));
    }

    protected function actorHasPermission(User $actor, string $permission): bool
    {
        if ($actor->isAdmin() && ! in_array('1', $this->getBypassGroups(), true)) {
            return in_array($permission, $actor->getPermissions(), true);
        }

        return $actor->hasPermission($permission);
    }

    /**
     * @return array<int, string>
     */
    protected function getBypassGroups(): array
    {
        if ($this->cachedBypassGroups === null) {
            $decoded = json_decode((string) $this->settings->get('tryhackx-topic-rating.bypass_groups', '["1"]'), true);
            $this->cachedBypassGroups = is_array($decoded) ? array_map('strval', $decoded) : [];
        }

        return $this->cachedBypassGroups;
    }

    /**
     * @return array<int, string>
     */
    protected function actorGroupIds(User $actor): array
    {
        if (! isset($this->cachedActorGroupIds[$actor])) {
            $ids = $actor->id ? array_map('strval', array_diff($actor->permissionGroupIds(), [Group::GUEST_ID])) : [];

            if ($actor->isAdmin() && ! in_array('1', $ids, true)) {
                $ids[] = '1';
            }

            $this->cachedActorGroupIds[$actor] = $ids;
        }

        return $this->cachedActorGroupIds[$actor];
    }

    protected function loadDiscussionTags(Discussion $discussion)
    {
        try {
            return $discussion->relationLoaded('tags') ? $discussion->getRelation('tags') : $discussion->tags()->get();
        } catch (\PDOException $e) {
            throw $e;
        } catch (\Throwable) {
            return collect();
        }
    }
}
