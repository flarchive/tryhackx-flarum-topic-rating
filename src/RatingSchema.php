<?php

namespace TryHackX\TopicRating;

use Flarum\Discussion\Discussion;
use Flarum\Frontend\Document;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Guest;
use TryHackX\TopicRating\Access\RatingPolicy;

/**
 * Tells search engines the score of a topic, only in the tags chosen in the panel.
 */
class RatingSchema
{
    public const TYPES = ['Movie', 'TVSeries', 'VideoGame', 'SoftwareApplication', 'Book', 'MusicAlbum', 'Product'];

    public function __construct(protected SettingsRepositoryInterface $settings, protected RatingPolicy $policy)
    {
    }

    public function __invoke(Document $document): void
    {
        $chosen = array_filter((array) json_decode((string) $this->settings->get('tryhackx-topic-rating.schema_tags'), true), fn ($type) => in_array($type, self::TYPES, true));

        if (! $chosen || data_get($document->payload, 'apiDocument.data.type') !== 'discussions') {
            return;
        }

        $discussion = Discussion::query()->whereVisibleTo(new Guest())->find(data_get($document->payload, 'apiDocument.data.id'));
        $least = max(1, (int) $this->settings->get('tryhackx-topic-rating.schema_min'));

        if (! $discussion || $discussion->rating_count < $least || ! $this->policy->showsScore(new Guest(), $discussion)) {
            return;
        }

        $tag = $discussion->tags?->first(fn ($tag) => isset($chosen[$tag->id]));

        if (! $tag) {
            return;
        }

        $data = [
            '@context' => 'https://schema.org',
            '@type' => $chosen[$tag->id],
            'name' => $discussion->title,
            'url' => $document->canonicalUrl,
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => round($discussion->rating_average, 1),
                'bestRating' => 5,
                'worstRating' => 0.5,
                'ratingCount' => (int) $discussion->rating_count,
            ],
        ];

        $document->head['tryhackx-topic-rating'] = '<script type="application/ld+json">'
            .json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_THROW_ON_ERROR)
            .'</script>';
    }
}
