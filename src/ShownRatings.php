<?php

namespace TryHackX\TopicRating;

use Flarum\Discussion\Discussion;
use Illuminate\Database\Eloquent\Builder;

/**
 * The ratings that make up the score of a topic: without the author's own when it is left out or
 * shown separately, and only the author's when nobody else rates.
 */
class ShownRatings
{
    public function __construct(protected AuthorModeResolver $authorModes)
    {
    }

    /**
     * @param Builder<Rating> $query
     *
     * @return Builder<Rating>
     */
    public function limit(Builder $query, Discussion $discussion): Builder
    {
        $query->where('discussion_id', $discussion->id);

        return match ($this->authorModes->resolve($discussion)) {
            AuthorMode::EXCLUDE, AuthorMode::SEPARATE => $discussion->user_id ? $query->where('user_id', '!=', $discussion->user_id) : $query,
            AuthorMode::AUTHOR_ONLY => $query->where('user_id', $discussion->user_id ?? 0),
            default => $query,
        };
    }

    /**
     * @return array<int, int> stars => how many people gave them, from 5 down to 1
     */
    public function spread(Discussion $discussion): array
    {
        $counts = $this->limit(Rating::query(), $discussion)->selectRaw('rating, count(*) as people')->groupBy('rating')->toBase()->pluck('people', 'rating');
        $spread = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

        foreach ($counts as $rating => $people) {
            $spread[max(1, min(5, intdiv((int) $rating + 1, 2)))] += (int) $people;
        }

        return $spread;
    }
}
