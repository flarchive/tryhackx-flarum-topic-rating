<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class PeopleTest extends RatingTestCase
{
    /**
     * @return array<int, array<string, mixed>>
     */
    protected function ratingsOf(int $userId, ?int $asUser): array
    {
        $request = $this->request('GET', '/api/discussion-ratings', $asUser ? ['authenticatedAs' => $asUser] : [])
            ->withQueryParams(['user_id' => (string) $userId, 'sort' => '-rating,-updatedAt', 'include' => 'discussion']);

        return json_decode((string) $this->send($request)->getBody(), true)['data'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function notifications(int $userId): array
    {
        $body = json_decode((string) $this->send($this->request('GET', '/api/notifications', ['authenticatedAs' => $userId]))->getBody(), true);

        return array_values(array_filter(array_column($body['data'], 'attributes'), fn (array $row) => $row['contentType'] === 'tryhackxNewRatings'));
    }

    #[Test]
    public function names_can_be_kept_from_guests_and_the_result_stays(): void
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', 'tryhackx-topic-rating.viewRaters')->update(['group_id' => Group::MEMBER_ID]);
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 9));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 4));

        $this->assertSame([], $this->listedRaters(self::REVIEW));
        $this->assertSame([self::MEMBER, self::MEMBER2], $this->listedRaters(self::REVIEW, self::AUTHOR));

        $details = $this->poll(self::REVIEW, null, ['details' => '1']);
        $this->assertFalse($details['seesRaters']);
        $this->assertSame(['5' => 1, '4' => 0, '3' => 0, '2' => 1, '1' => 0], $details['spread']);
    }

    #[Test]
    public function the_spread_leaves_out_what_the_score_leaves_out(): void
    {
        $this->authorMode('separate');
        $this->assertRated($this->rate(self::AUTHOR, self::REVIEW, 10));
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 6));

        $this->assertSame(1, array_sum($this->poll(self::REVIEW, null, ['details' => '1'])['spread']));
    }

    #[Test]
    public function a_changed_rating_goes_to_the_top_of_the_list(): void
    {
        $this->insertRating(self::MEMBER, self::REVIEW, 9);
        $this->insertRating(self::MEMBER2, self::REVIEW, 4);
        $this->database()->table('discussion_ratings')->update(['updated_at' => '2026-01-01 00:00:00']);
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 8));

        $body = json_decode((string) $this->send($this->request('GET', '/api/discussion-ratings')->withQueryParams(['discussion_id' => (string) self::REVIEW]))->getBody(), true);
        $this->assertSame([8, 4], array_map(fn (array $row) => $row['attributes']['rating'], $body['data']));
    }

    #[Test]
    public function a_persons_ratings_are_private_until_they_share_them(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 6));
        $this->assertRated($this->rate(self::MEMBER, self::OTHER, 9));

        $this->assertSame([9, 6], array_map(fn (array $row) => $row['attributes']['rating'], $this->ratingsOf(self::MEMBER, self::MEMBER)));
        $this->assertSame([], $this->ratingsOf(self::MEMBER, self::MEMBER2));
        $this->assertSame([], $this->ratingsOf(self::MEMBER, null));

        $user = User::query()->findOrFail(self::MEMBER);
        $user->setPreference('tryhackxShowRatings', true);
        $user->save();
        $this->assertCount(2, $this->ratingsOf(self::MEMBER, self::MEMBER2));

        Discussion::query()->whereKey(self::OTHER)->update(['is_private' => true]);
        Discussion::query()->whereKey(self::REVIEW)->update(['rating_disabled' => true]);
        $this->assertSame([], $this->ratingsOf(self::MEMBER, self::MEMBER2));
    }

    #[Test]
    public function the_author_gets_one_notification_with_the_number_of_new_ratings(): void
    {
        $this->assertRated($this->rate(self::AUTHOR, self::REVIEW, 10));
        $this->assertSame([], $this->notifications(self::AUTHOR));

        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 8));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 6));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 4));

        $rows = $this->notifications(self::AUTHOR);
        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['content']['count']);
        $this->assertFalse($rows[0]['isRead']);

        $this->assertSame(204, $this->unrate(self::MEMBER, self::REVIEW)->getStatusCode());
        $this->assertSame(204, $this->unrate(self::MEMBER2, self::REVIEW)->getStatusCode());
        $this->assertSame([], $this->notifications(self::AUTHOR));
    }
}
