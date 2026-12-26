<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class FrozenAndRemovalTest extends RatingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDatabase(['group_user' => [['user_id' => self::MEMBER2, 'group_id' => Group::MODERATOR_ID]]]);
    }

    protected function state(string $state, int $asUser = self::MEMBER2): int
    {
        return $this->send($this->request('POST', '/api/discussions/'.self::REVIEW.'/toggle-rating', ['authenticatedAs' => $asUser, 'json' => ['state' => $state]]))->getStatusCode();
    }

    protected function delete(string $path, int $asUser): int
    {
        return $this->send($this->request('DELETE', "/api/discussion-ratings/$path", ['authenticatedAs' => $asUser]))->getStatusCode();
    }

    protected function ratingId(int $userId): int
    {
        return (int) $this->database()->table('discussion_ratings')->where('user_id', $userId)->value('id');
    }

    #[Test]
    public function a_closed_rating_keeps_the_result_and_takes_nothing_new(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 8));
        $this->assertSame(403, $this->state('frozen', self::MEMBER));
        $this->assertSame(200, $this->state('frozen'));

        $topic = $this->discussion(self::REVIEW, self::MEMBER);
        $this->assertSame([true, false, 'readonly', 1, 4.0], [$topic['ratingFrozen'], $topic['canRate'], $topic['ratingDisplayMode'], $topic['ratingCount'], (float) $topic['ratingAverage']]);
        $this->assertSame('readonly', $this->discussion(self::REVIEW, self::ADMIN)['ratingDisplayMode']);
        $this->assertSame(422, $this->rate(self::ADMIN, self::REVIEW, 2)->getStatusCode());
        $this->assertSame(422, $this->unrate(self::MEMBER, self::REVIEW)->getStatusCode());

        $this->assertSame(200, $this->state('hidden'));
        $this->assertSame(204, $this->unrate(self::MEMBER, self::REVIEW)->getStatusCode(), 'a hidden rating can be withdrawn');

        $this->assertSame(200, $this->state('open'));
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 6));
    }

    #[Test]
    public function locked_topics_can_have_closed_rating(): void
    {
        $this->extension('flarum-lock');
        $this->setting('tryhackx-topic-rating.freeze_locked', '1');
        $this->app();
        Discussion::query()->whereKey(self::REVIEW)->update(['is_locked' => true]);

        $this->assertTrue($this->discussion(self::REVIEW, self::MEMBER)['ratingFrozen']);
        $this->assertFalse($this->discussion(self::OTHER, self::MEMBER)['ratingFrozen']);
    }

    #[Test]
    public function a_moderator_removes_a_single_rating(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 1));
        $this->assertRated($this->rate(self::ADMIN, self::REVIEW, 9));
        $id = $this->ratingId(self::MEMBER);

        $this->assertSame(403, $this->delete((string) $id, self::AUTHOR));
        $this->assertSame(204, $this->delete((string) $id, self::MEMBER2));
        $this->assertSame(404, $this->delete((string) $id, self::MEMBER2));
        $this->assertSame([1, 4.5], [(int) $this->row(self::REVIEW)->rating_count, (float) $this->row(self::REVIEW)->rating_average]);

        $log = $this->database()->table('discussion_rating_removals')->first();
        $this->assertSame([self::MEMBER2, self::MEMBER, self::REVIEW, 1], [$log->actor_id, $log->user_id, $log->discussion_id, $log->amount]);
    }

    #[Test]
    public function an_admin_sees_the_latest_ratings_and_removes_all_of_one_person(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 1));
        $this->assertRated($this->rate(self::MEMBER, self::OTHER, 1));
        $this->assertRated($this->rate(self::ADMIN, self::OTHER, 10));

        $list = fn (int $asUser) => $this->send($this->request('GET', '/api/discussion-ratings/recent', ['authenticatedAs' => $asUser]));
        $this->assertSame(403, $list(self::MEMBER2)->getStatusCode());
        $rows = json_decode((string) $list(self::ADMIN)->getBody(), true)['data'];
        $this->assertCount(3, $rows);
        $this->assertSame([2], array_values(array_unique(array_column(array_filter($rows, fn ($row) => $row['user']['id'] === self::MEMBER), 'userTotal'))));

        $this->assertSame(403, $this->delete('of-user/'.self::MEMBER, self::MEMBER2));
        $this->assertSame(200, $this->delete('of-user/'.self::MEMBER, self::ADMIN));
        $this->assertSame([0, 1], [(int) $this->row(self::REVIEW)->rating_count, (int) $this->row(self::OTHER)->rating_count]);
        $this->assertSame(2, json_decode((string) $list(self::ADMIN)->getBody(), true)['removals'][0]['amount']);
    }
}
