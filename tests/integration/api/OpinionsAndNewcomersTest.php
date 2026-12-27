<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class OpinionsAndNewcomersTest extends RatingTestCase
{
    protected function opinion(int $userId, string $text): int
    {
        return $this->send($this->request('POST', '/api/discussion-ratings', [
            'authenticatedAs' => $userId,
            'json' => ['data' => ['attributes' => ['discussionId' => self::REVIEW, 'rating' => 7, 'comment' => $text]]],
        ]))->getStatusCode();
    }

    /**
     * @return array<int, string|null>
     */
    protected function opinions(): array
    {
        $response = $this->send($this->request('GET', '/api/discussion-ratings')->withQueryParams(['discussion_id' => (string) self::REVIEW]));

        return array_map(fn (array $row) => $row['attributes']['comment'], json_decode((string) $response->getBody(), true)['data']);
    }

    #[Test]
    public function opinions_are_off_until_turned_on(): void
    {
        $this->assertSame(422, $this->opinion(self::MEMBER, 'Good'));
        $this->assertSame([], $this->opinions());
        $this->assertFalse($this->poll(self::REVIEW, self::MEMBER, ['details' => '1'])['mayComment']);
    }

    #[Test]
    public function an_opinion_is_saved_changed_and_removed(): void
    {
        $this->setting('tryhackx-topic-rating.comments_enabled', '1');

        $this->assertSame(200, $this->opinion(self::MEMBER, "  Good \n\n start  "));
        $this->assertSame(['Good start'], $this->opinions());
        $this->assertSame('Good start', $this->poll(self::REVIEW, self::MEMBER, ['details' => '1'])['userComment']);

        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 9));
        $this->assertSame(['Good start'], $this->opinions(), 'a new number of stars keeps the opinion');

        $this->assertSame(422, $this->opinion(self::MEMBER, str_repeat('ż', 201)));
        $this->assertSame(200, $this->opinion(self::MEMBER, str_repeat('ż', 200)));
        $this->assertSame(200, $this->opinion(self::MEMBER, ''));
        $this->assertSame([null], $this->opinions());
    }

    #[Test]
    public function a_moderator_removes_the_opinion_and_the_stars_stay(): void
    {
        $this->setting('tryhackx-topic-rating.comments_enabled', '1');
        $this->prepareDatabase(['group_user' => [['user_id' => self::MEMBER2, 'group_id' => Group::MODERATOR_ID]]]);
        $this->assertSame(200, $this->opinion(self::MEMBER, 'Rude words'));
        $id = $this->database()->table('discussion_ratings')->value('id');

        $this->assertSame(403, $this->send($this->request('DELETE', "/api/discussion-ratings/$id/comment", ['authenticatedAs' => self::AUTHOR]))->getStatusCode());
        $this->assertSame(204, $this->send($this->request('DELETE', "/api/discussion-ratings/$id/comment", ['authenticatedAs' => self::MEMBER2]))->getStatusCode());
        $this->assertSame([null], $this->opinions());
        $this->assertSame(1, (int) $this->row(self::REVIEW)->rating_count);
    }

    #[Test]
    public function new_accounts_wait_and_see_for_how_long(): void
    {
        $this->setting('tryhackx-topic-rating.min_account_days', '7');
        $this->app();
        User::query()->whereKey(self::MEMBER)->update(['joined_at' => Carbon::now()->subDays(2)]);
        User::query()->whereKey(self::MEMBER2)->update(['joined_at' => Carbon::now()->subDays(8)]);

        $this->assertSame(403, $this->rate(self::MEMBER, self::REVIEW, 7)->getStatusCode());
        $this->assertSame('readonly', $this->discussion(self::REVIEW, self::MEMBER)['ratingDisplayMode']);
        $wait = fn (int $asUser) => json_decode((string) $this->send($this->request('GET', '/api', ['authenticatedAs' => $asUser]))->getBody(), true)['data']['attributes']['tryhackxTopicRatingWait'];
        $this->assertEqualsWithDelta(5 * 86400, Carbon::now()->diffInSeconds(Carbon::parse($wait(self::MEMBER)['until'])), 60);
        $this->assertNull($wait(self::MEMBER2));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 7));
    }

    #[Test]
    public function accounts_without_enough_posts_wait_but_chosen_groups_do_not(): void
    {
        $this->setting('tryhackx-topic-rating.min_posts', '3');

        $this->assertSame(403, $this->rate(self::MEMBER, self::REVIEW, 7)->getStatusCode());
        $this->assertRated($this->rate(self::ADMIN, self::REVIEW, 7));
    }

    #[Test]
    public function one_person_cannot_rate_without_end(): void
    {
        $this->setting('tryhackx-topic-rating.rate_limit', '3');

        foreach ([2, 4, 6] as $value) {
            $this->assertRated($this->rate(self::MEMBER, self::REVIEW, $value));
        }

        $this->assertSame(429, $this->rate(self::MEMBER, self::REVIEW, 8)->getStatusCode());
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 8));
    }

    #[Test]
    public function the_author_of_a_review_rates_it_while_writing(): void
    {
        $create = fn (int $value) => $this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => self::ADMIN,
            'json' => ['data' => ['type' => 'discussions', 'attributes' => ['title' => "Review $value", 'content' => 'A long enough text', 'initialRating' => $value]]],
        ]));

        $response = $create(9);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $id = (int) json_decode((string) $response->getBody(), true)['data']['id'];
        $this->assertSame([1, 9], [(int) $this->row($id)->rating_count, (int) $this->row($id)->author_rating]);
        $this->assertSame(422, $create(11)->getStatusCode());
    }
}
