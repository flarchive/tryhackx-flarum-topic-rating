<?php

namespace TryHackX\TopicRating\Data;

use Flarum\Gdpr\Data\Type;
use TryHackX\TopicRating\Rating;
use TryHackX\TopicRating\RatingRecalculator;

class Ratings extends Type
{
    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-topic-rating.lib.gdpr.export_description');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-topic-rating.lib.gdpr.delete_description');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-topic-rating.lib.gdpr.delete_description');
    }

    public function export(): ?array
    {
        $rows = Rating::query()->where('user_id', $this->user->id)->with('discussion:id,title')->orderBy('id')->get()->map(fn (Rating $rating): array => [
            'topic' => $rating->discussion?->title,
            'discussion_id' => $rating->discussion_id,
            'stars' => $rating->rating / 2,
            'opinion' => $rating->comment,
            'created_at' => $rating->created_at?->toIso8601String(),
            'updated_at' => $rating->updated_at?->toIso8601String(),
        ])->all();

        return $rows ? ['topic-ratings.json' => $this->encodeForExport($rows)] : null;
    }

    public function anonymize(): void
    {
        $ids = Rating::query()->where('user_id', $this->user->id)->pluck('discussion_id')->all();

        Rating::query()->where('user_id', $this->user->id)->delete();
        resolve(RatingRecalculator::class)->recalculateMany($ids);
    }

    public function delete(): void
    {
        $this->anonymize();
    }
}
