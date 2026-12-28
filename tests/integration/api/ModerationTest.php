<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Flarum\Group\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class ModerationTest extends RatingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDatabase([
            'group_user' => [
                ['user_id' => self::MEMBER2, 'group_id' => Group::MODERATOR_ID],
            ],
        ]);
    }

    protected function toggle(int $user, array $body = []): array
    {
        $response = $this->send($this->request('POST', '/api/discussions/'.self::REVIEW.'/toggle-rating', [
            'authenticatedAs' => $user,
            'json' => $body,
        ]));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)['ratingDisabled'] ?? null];
    }

    protected function visibleScore(?int $user): array
    {
        $attributes = $this->discussion(self::REVIEW, $user);
        $poll = $this->poll(self::REVIEW, $user);

        return [
            $attributes['ratingCount'], (float) $attributes['ratingAverage'], $attributes['lastRatedAt'] !== null,
            $poll['ratingCount'], (float) $poll['ratingAverage'], $poll['lastRatedAt'] !== null,
            count($this->listedRaters(self::REVIEW, $user)),
        ];
    }

    #[Test]
    public function the_requested_state_is_set_not_flipped(): void
    {
        $this->assertSame([200, true], $this->toggle(self::MEMBER2, ['disabled' => true]));
        $this->assertSame([200, true], $this->toggle(self::MEMBER2, ['disabled' => true]));
        $this->assertSame([200, false], $this->toggle(self::MEMBER2, ['disabled' => false]));
        $this->assertSame([200, true], $this->toggle(self::MEMBER2));
        $this->assertSame(403, $this->toggle(self::MEMBER, ['disabled' => false])[0]);
    }

    #[Test]
    public function rating_a_disabled_topic_explains_why(): void
    {
        $this->toggle(self::MEMBER2, ['disabled' => true]);

        $this->assertSame(422, $this->rate(self::MEMBER, self::REVIEW, 8)->getStatusCode());
    }

    public static function hiddenScores(): array
    {
        return [
            'topic switched off' => [['hide_disabled_ratings' => '1'], true],
            'topic switched off, not hidden by the setting' => [['hide_disabled_ratings' => '0'], true],
            'master switch off' => [['enabled' => '0'], false],
        ];
    }

    #[Test]
    #[DataProvider('hiddenScores')]
    public function a_hidden_score_is_not_sent(array $settings, bool $disabled): void
    {
        foreach ($settings as $key => $value) {
            $this->setting('tryhackx-topic-rating.'.$key, $value);
        }

        $this->insertRating(self::AUTHOR, self::REVIEW, 8);
        $this->recalculator()->recalculateMany([self::REVIEW]);
        $this->database()->table('discussions')->where('id', self::REVIEW)->update(['rating_disabled' => $disabled]);

        $this->assertSame([0, 0.0, false, 0, 0.0, false, 0], $this->visibleScore(null));
        $this->assertSame([0, 0.0, false, 0, 0.0, false, 0], $this->visibleScore(self::MEMBER));
        $this->assertSame([1, 4.0, true, 1, 4.0, true, 1], $this->visibleScore(self::MEMBER2));
    }

    #[Test]
    public function an_own_rating_can_be_withdrawn_from_a_disabled_topic(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 8));
        $this->assertRated($this->rate(self::AUTHOR, self::REVIEW, 4));
        $this->toggle(self::MEMBER2, ['disabled' => true]);

        $this->assertSame(204, $this->unrate(self::MEMBER, self::REVIEW)->getStatusCode());
        $this->assertSame(404, $this->unrate(self::MEMBER, self::REVIEW)->getStatusCode());
        $this->assertSame(1, (int) $this->row(self::REVIEW)->rating_count);
        $this->assertEqualsWithDelta(2.0, (float) $this->row(self::REVIEW)->rating_average, 0.001);
    }

    #[Test]
    public function only_moderators_reset(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 8));

        $reset = fn (int $user) => $this->send($this->request('POST', '/api/discussions/'.self::REVIEW.'/reset-ratings', ['authenticatedAs' => $user]))->getStatusCode();

        $this->assertSame(403, $reset(self::MEMBER));
        $this->assertSame(200, $reset(self::MEMBER2));
        $this->assertSame(0, (int) $this->row(self::REVIEW)->rating_count);
    }
}
