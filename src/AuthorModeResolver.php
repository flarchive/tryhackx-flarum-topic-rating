<?php

namespace TryHackX\TopicRating;

use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Settings\SettingsRepositoryInterface;

class AuthorModeResolver
{
    public const MODE_SETTING = 'tryhackx-topic-rating.author_mode';
    public const TAGS_SETTING = 'tryhackx-topic-rating.author_mode_tags';

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected ExtensionManager $extensions
    ) {
    }

    public function configuredMode(): string
    {
        return AuthorMode::normalize($this->settings->get(self::MODE_SETTING, AuthorMode::DEFAULT));
    }

    /**
     * @return array<int, string>
     */
    public function scopeTagIds(): array
    {
        if (! $this->extensions->isEnabled('flarum-tags')) {
            return [];
        }

        return self::parseTagIds($this->settings->get(self::TAGS_SETTING, '[]'));
    }

    public function resolve(Discussion $discussion): string
    {
        $mode = $this->configuredMode();
        if ($mode === AuthorMode::DEFAULT) {
            return $mode;
        }

        $scope = $this->scopeTagIds();
        if (! $scope) {
            return $mode;
        }

        return array_intersect($this->discussionTagIds($discussion), $scope)
            ? $mode
            : AuthorMode::DEFAULT;
    }

    /**
     * @return array<int, string>
     */
    public static function parseTagIds(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded)) {
            return [];
        }

        $ids = [];
        foreach ($decoded as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $ids[(string) (int) $id] = true;
            }
        }

        return array_map('strval', array_keys($ids));
    }

    /**
     * @return array<int, string>
     */
    protected function discussionTagIds(Discussion $discussion): array
    {
        if ($discussion->relationLoaded('tags')) {
            return $discussion->getRelation('tags')->pluck('id')->map(fn ($id) => (string) $id)->all();
        }

        if (! $discussion->exists) {
            return [];
        }

        return $discussion->getConnection()
            ->table('discussion_tag')
            ->where('discussion_id', $discussion->id)
            ->pluck('tag_id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }
}
