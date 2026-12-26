<?php

namespace TryHackX\TopicRating\Access;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Tag;
use Illuminate\Support\Collection;

/**
 * What the panel says about rating in topics with given tags.
 */
class TagRules
{
    /**
     * @var array<string, array{state: string, groups?: array<int, int|string>}>|null
     */
    protected ?array $config = null;

    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    /**
     * @param Collection<int, Tag> $tags
     */
    public function allDisabled(Collection $tags): bool
    {
        foreach ($this->statesFor($tags) as $config) {
            if ($config['state'] !== 'disabled') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param Collection<int, Tag> $tags
     *
     * @return array<int, array{state: string, groups?: array<int, int|string>}>
     */
    public function statesFor(Collection $tags): array
    {
        $config = $this->config();
        [$main, $secondary] = $tags->partition(fn ($tag) => $tag->position !== null || $tag->parent_id !== null);

        if ($main->isEmpty()) {
            return $secondary->map(fn ($tag) => $this->stateOr($config[(string) $tag->id] ?? null, ['state' => 'disabled']))->values()->all();
        }

        $parentIds = $main->pluck('parent_id')->filter()->all();
        $states = [];

        foreach ($main->reject(fn ($tag) => in_array($tag->id, $parentIds)) as $tag) {
            $inherited = $this->stateOr($tag->parent_id ? ($config[(string) $tag->parent_id] ?? null) : null, ['state' => 'enabled']);
            $own = $this->stateOr($config[(string) $tag->id] ?? null, $inherited);

            if ($secondary->isEmpty()) {
                $states[] = $own;
            }

            foreach ($secondary as $extra) {
                $fromParent = $this->stateOr($tag->parent_id ? ($config[$tag->parent_id.'_'.$extra->id] ?? null) : null, $own);
                $states[] = $this->stateOr($config[$tag->id.'_'.$extra->id] ?? null, $fromParent);
            }
        }

        return $states;
    }

    /**
     * @param array{state: string, groups?: array<int, int|string>} $fallback
     *
     * @return array{state: string, groups?: array<int, int|string>}
     */
    protected function stateOr(mixed $entry, array $fallback): array
    {
        return is_array($entry) && in_array($entry['state'] ?? null, ['enabled', 'disabled', 'groups'], true) ? $entry : $fallback;
    }

    /**
     * @return array<string, array{state: string, groups?: array<int, int|string>}>
     */
    protected function config(): array
    {
        if ($this->config === null) {
            $decoded = json_decode((string) $this->settings->get('tryhackx-topic-rating.tag_config', '{}'), true);
            $this->config = is_array($decoded) ? $decoded : [];
        }

        return $this->config;
    }
}
