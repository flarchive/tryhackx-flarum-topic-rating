<?php

namespace TryHackX\TopicRating;

use Flarum\Extension\ExtensionManager;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class RatingRecalculator
{
    public const CHUNK = 5000;
    public const BATCH = 1000;

    public function __construct(
        protected ConnectionInterface $db,
        protected ExtensionManager $extensions
    ) {
    }

    public function write(int $discussionId, callable $change): mixed
    {
        return $this->db->transaction(function () use ($discussionId, $change) {
            $this->db->table('discussions')->where('id', $discussionId)->lockForUpdate()->value('id');

            $result = $change();

            $this->recalculateMany([$discussionId]);

            return $result;
        }, 3);
    }

    /**
     * @return array<int, int> ids of the discussions this person has rated
     */
    public function ratedBy(int $userId): array
    {
        return $this->db->table('discussion_ratings')->where('user_id', $userId)->orderBy('discussion_id')->pluck('discussion_id')->all();
    }

    /**
     * @param array<int, int|string>|null $discussionIds null = every discussion this person has rated
     * @param (callable(int): void)|null $record told in the same transaction how many ratings are gone
     */
    public function takeBack(int $userId, ?array $discussionIds = null, ?callable $record = null): void
    {
        foreach (array_chunk(self::cleanIds($discussionIds ?? $this->ratedBy($userId)), self::BATCH) as $batch) {
            $this->db->transaction(function () use ($userId, $batch, $record): void {
                $this->db->table('discussions')->whereIn('id', $batch)->orderBy('id')->lockForUpdate()->pluck('id');

                $removed = $this->db->table('discussion_ratings')->where('user_id', $userId)->whereIn('discussion_id', $batch)->delete();

                $this->recalculateMany($batch);

                if ($record) {
                    $record($removed);
                }
            }, 3);
        }
    }

    /**
     * @param array<int, int|string> $ids
     */
    public function recalculateMany(array $ids): void
    {
        foreach (array_chunk(self::cleanIds($ids), self::CHUNK) as $chunk) {
            $only = fn (Builder $q) => $q->whereIn('id', $chunk);

            $this->applyBuildingBlocks($only);
            $this->applyEffective($only);
        }
    }

    public function recalculateAll(): void
    {
        $this->eachIdRange(function (int $from, int $to) {
            $range = fn (Builder $q) => $q->whereBetween('id', [$from, $to]);

            $this->applyBuildingBlocks(function (Builder $q) use ($range) {
                $range($q);
                $q->where(function (Builder $w) {
                    $w->whereIn('id', $this->db->table('discussion_ratings')->select('discussion_id'))
                        ->orWhere('rating_count', '>', 0)
                        ->orWhere('community_rating_count', '>', 0)
                        ->orWhereNotNull('author_rating')
                        ->orWhereNotNull('last_rated_at');
                });
            });
            $this->applyEffective($range);
        });
    }

    /**
     * @param array<int, int|string>|null $ids null = every discussion
     */
    public function refreshEffective(?array $ids = null): void
    {
        if ($ids !== null) {
            foreach (array_chunk(self::cleanIds($ids), self::CHUNK) as $chunk) {
                $this->applyEffective(fn (Builder $q) => $q->whereIn('id', $chunk));
            }

            return;
        }

        $this->eachIdRange(function (int $from, int $to) {
            $this->applyEffective(fn (Builder $q) => $q->whereBetween('id', [$from, $to]));
        });
    }

    protected function applyBuildingBlocks(callable $constrain): void
    {
        $grammar = $this->db->getQueryGrammar();
        $r = $grammar->wrapTable('discussion_ratings');
        $d = $grammar->wrapTable('discussions');

        $own = "$r.discussion_id = $d.id";
        $byAuthor = "$r.user_id = $d.user_id";
        $notByAuthor = "($d.user_id IS NULL OR $r.user_id <> $d.user_id)";

        $query = $this->db->table('discussions');
        $constrain($query);

        $query->update([
            'last_rated_at' => $this->db->raw("(SELECT MAX($r.updated_at) FROM $r WHERE $own)"),
            'author_rating' => $this->db->raw("(SELECT MAX($r.rating) FROM $r WHERE $own AND $byAuthor)"),
            'community_rating_count' => $this->db->raw("(SELECT COUNT(*) FROM $r WHERE $own AND $notByAuthor)"),
            'community_rating_sum' => $this->db->raw("(SELECT COALESCE(SUM($r.rating), 0) FROM $r WHERE $own AND $notByAuthor)"),
        ]);
    }

    protected function applyEffective(callable $constrain): void
    {
        [$mode, $scope] = $this->currentModeAndScope();

        $base = function () use ($constrain) {
            $query = $this->db->table('discussions');
            $constrain($query);

            return $query->where(function (Builder $w) {
                $w->where('community_rating_count', '>', 0)
                    ->orWhereNotNull('author_rating')
                    ->orWhere('rating_count', '>', 0);
            });
        };

        if (! $scope) {
            $base()->update(self::effectiveColumns($this->db, $mode));

            return;
        }

        $inScope = function (Builder $q) use ($scope) {
            $q->selectRaw('1')
                ->from('discussion_tag')
                ->whereColumn('discussion_tag.discussion_id', 'discussions.id')
                ->whereIn('discussion_tag.tag_id', $scope);
        };

        $base()->whereExists($inScope)->update(self::effectiveColumns($this->db, $mode));
        $base()->whereNotExists($inScope)->update(self::effectiveColumns($this->db, AuthorMode::DEFAULT));
    }

    /**
     * @return array<string, \Illuminate\Contracts\Database\Query\Expression>
     */
    public static function effectiveColumns(ConnectionInterface $connection, string $mode): array
    {
        $authorCount = '(CASE WHEN author_rating IS NULL THEN 0 ELSE 1 END)';

        switch (AuthorMode::normalize($mode)) {
            case AuthorMode::AUTHOR_ONLY:
                $count = $authorCount;
                $sum = 'COALESCE(author_rating, 0)';
                break;
            case AuthorMode::EXCLUDE:
            case AuthorMode::SEPARATE:
                $count = 'community_rating_count';
                $sum = 'community_rating_sum';
                break;
            default:
                $count = "(community_rating_count + $authorCount)";
                $sum = '(community_rating_sum + COALESCE(author_rating, 0))';
        }

        return [
            'rating_count' => $connection->raw($count),
            'rating_average' => $connection->raw("(CASE WHEN $count = 0 THEN 0 ELSE ROUND($sum / (2.0 * $count), 2) END)"),
        ];
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    protected function currentModeAndScope(): array
    {
        $raw = $this->db->table('settings')
            ->whereIn('key', [AuthorModeResolver::MODE_SETTING, AuthorModeResolver::TAGS_SETTING])
            ->pluck('value', 'key');

        $mode = AuthorMode::normalize($raw->get(AuthorModeResolver::MODE_SETTING, AuthorMode::DEFAULT));
        if ($mode === AuthorMode::DEFAULT) {
            return [$mode, []];
        }

        return [$mode, $this->extensions->isEnabled('flarum-tags')
            ? AuthorModeResolver::parseTagIds($raw->get(AuthorModeResolver::TAGS_SETTING, '[]'))
            : []];
    }

    protected function eachIdRange(callable $callback): void
    {
        $max = (int) $this->db->table('discussions')->max('id');

        for ($from = 1; $from <= $max; $from += self::CHUNK) {
            $callback($from, $from + self::CHUNK - 1);
        }
    }

    /**
     * @param array<int, int|string> $ids
     * @return array<int, int>
     */
    protected static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0)));
    }
}
