<?php

namespace TryHackX\TopicRating\Tests\integration\forum;

use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class RatingSchemaTest extends RatingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags');
        $this->setting('tryhackx-topic-rating.schema_min', '2');
        $this->prepareDatabase([
            \Flarum\Tags\Tag::class => [['id' => 1, 'name' => 'Films', 'slug' => 'films', 'position' => 0]],
            'discussion_tag' => [['discussion_id' => self::REVIEW, 'tag_id' => 1], ['discussion_id' => self::OTHER, 'tag_id' => 1]],
        ]);
    }

    protected function schema(int $discussionId): ?array
    {
        $html = (string) $this->send($this->request('GET', "/d/$discussionId"))->getBody();

        return preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $found) ? json_decode($found[1], true) : null;
    }

    #[Test]
    public function only_topics_of_chosen_tags_with_enough_ratings_carry_it(): void
    {
        $this->setting('tryhackx-topic-rating.schema_tags', '{"1":"Movie"}');
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 9));
        $this->assertNull($this->schema(self::REVIEW));

        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 8));
        $schema = $this->schema(self::REVIEW);
        $this->assertSame(['Movie', 'A review'], [$schema['@type'], $schema['name']]);
        $this->assertSame([4.3, 2], [$schema['aggregateRating']['ratingValue'], $schema['aggregateRating']['ratingCount']]);
        $this->assertNull($this->schema(self::OTHER));
    }

    #[Test]
    public function it_is_off_by_default(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 9));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 8));

        $this->assertNull($this->schema(self::REVIEW));
    }
}
