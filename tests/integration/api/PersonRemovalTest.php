<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Extension\ExtensionManager;
use Flarum\Settings\DatabaseSettingsRepository;
use Illuminate\Contracts\Queue\Queue;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Job\RemoveRatingsOfUser;
use TryHackX\TopicRating\RatingRecalculator;
use TryHackX\TopicRating\RatingWriter;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class PersonRemovalTest extends RatingTestCase
{
    /**
     * @return array{int, array<string, int>|null}
     */
    protected function removeAllOf(int $userId): array
    {
        $response = $this->send($this->request('DELETE', '/api/discussion-ratings/of-user/'.$userId, ['authenticatedAs' => self::ADMIN]));

        return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
    }

    protected function ratingsOf(int $userId): int
    {
        return $this->database()->table('discussion_ratings')->where('user_id', $userId)->count();
    }

    /**
     * @return array<int, int>
     */
    protected function removals(): array
    {
        return $this->database()->table('discussion_rating_removals')->orderBy('id')->pluck('amount')->map(fn ($amount) => (int) $amount)->all();
    }

    /**
     * @return array<int, int> ids of new topics that the member has rated
     */
    protected function rateMany(int $amount): array
    {
        $this->app();
        $ids = range(1001, 1000 + $amount);
        $now = Carbon::now();

        foreach (array_chunk($ids, 200) as $chunk) {
            $this->database()->table('discussions')->insert(array_map(fn (int $id): array => ['id' => $id, 'title' => 'Topic '.$id, 'slug' => 'topic-'.$id, 'created_at' => $now, 'user_id' => self::AUTHOR], $chunk));
            $this->database()->table('discussion_ratings')->insert(array_map(fn (int $id): array => ['discussion_id' => $id, 'user_id' => self::MEMBER, 'rating' => 8, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        $this->recalculator()->recalculateMany($ids);

        return $ids;
    }

    #[Test]
    public function when_the_counting_fails_no_rating_is_lost(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 10));
        $this->assertRated($this->rate(self::MEMBER, self::OTHER, 4));
        $before = [$this->row(self::REVIEW), $this->row(self::OTHER)];
        $container = $this->app()->getContainer();
        $container->instance(RatingRecalculator::class, new class($this->database(), $container->make(DatabaseSettingsRepository::class), $container->make(ExtensionManager::class)) extends RatingRecalculator {
            public function recalculateMany(array $ids): void
            {
                throw new \RuntimeException('the database went away');
            }
        });

        $this->assertSame(500, $this->removeAllOf(self::MEMBER)[0]);
        $this->assertSame(2, $this->ratingsOf(self::MEMBER));
        $this->assertEquals($before, [$this->row(self::REVIEW), $this->row(self::OTHER)]);
        $this->assertSame([], $this->removals());
    }

    #[Test]
    public function very_many_ratings_go_in_parts_and_the_request_does_the_first_one(): void
    {
        $many = RatingRecalculator::BATCH + 200;
        $ids = $this->rateMany($many);
        $container = $this->app()->getContainer();
        $waiting = [];
        $queue = $this->createStub(Queue::class);
        $queue->method('push')->willReturnCallback(function (object $job) use (&$waiting): void {
            $waiting[] = $job;
        });
        $container->instance(Queue::class, $queue);

        $this->assertSame([200, ['removed' => $many, 'left' => 200]], $this->removeAllOf(self::MEMBER));
        $this->assertSame([RatingRecalculator::BATCH], $this->removals());
        $this->assertSame([0, 1], [(int) $this->row($ids[0])->rating_count, (int) $this->row(end($ids))->rating_count]);
        $this->assertCount(1, $waiting);
        $this->assertInstanceOf(RemoveRatingsOfUser::class, $waiting[0]);

        unserialize(serialize($waiting[0]))->handle($container->make(RatingWriter::class));
        $this->assertSame(0, $this->ratingsOf(self::MEMBER));
        $this->assertSame([$many], $this->removals());
        $this->assertSame(0, $this->database()->table('discussions')->where('rating_count', '>', 0)->count());
    }

    #[Test]
    public function without_a_worker_everything_is_gone_at_once(): void
    {
        $many = RatingRecalculator::BATCH + 1;
        $this->rateMany($many);

        $this->assertSame([200, ['removed' => $many, 'left' => 0]], $this->removeAllOf(self::MEMBER));
        $this->assertSame([$many], $this->removals());
        $this->assertSame([200, ['removed' => 0, 'left' => 0]], $this->removeAllOf(self::MEMBER));
        $this->assertSame([$many], $this->removals());
    }

    #[Test]
    public function erasing_a_person_with_flarum_gdpr_takes_the_ratings_out_of_the_scores(): void
    {
        $this->extension('flarum-gdpr');
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 10));
        $this->assertRated($this->rate(self::MEMBER2, self::REVIEW, 4));

        $response = $this->send($this->request('DELETE', '/api/users/'.self::MEMBER, ['authenticatedAs' => self::ADMIN]));
        $this->assertSame(204, $response->getStatusCode(), (string) $response->getBody());

        $this->assertNotNull($this->database()->table('users')->where('id', self::MEMBER)->value('id'), 'made anonymous, not deleted');
        $this->assertSame(0, $this->ratingsOf(self::MEMBER));
        $this->assertSame([1, 2.0], [(int) $this->row(self::REVIEW)->rating_count, (float) $this->row(self::REVIEW)->rating_average]);
    }

    #[Test]
    public function a_list_asks_once_for_the_ratings_of_its_reader(): void
    {
        $this->assertRated($this->rate(self::MEMBER, self::REVIEW, 7));
        $this->rateMany(60);
        $asked = [];
        $this->database()->listen(function ($query) use (&$asked): void {
            if (str_contains($query->sql, 'discussion_ratings') && str_contains($query->sql, 'user_id')) {
                $asked[] = count($query->bindings);
            }
        });
        $list = function (int $asUser): array {
            $response = $this->send($this->request('GET', '/api/discussions', ['authenticatedAs' => $asUser])->withQueryParams(['sort' => 'createdAt', 'page' => ['limit' => 20]]));
            $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

            return array_map(fn (array $row) => $row['attributes']['userRating'], json_decode((string) $response->getBody(), true)['data']);
        };

        $mine = $list(self::MEMBER);
        $this->assertCount(20, $mine);
        $this->assertContains(8, $mine);
        $this->assertCount(1, $asked);
        $this->assertLessThanOrEqual(21, $asked[0], 'the reader and the topics of this list');

        $this->assertSame([null], array_values(array_unique($list(self::MEMBER2))));
        $this->assertSame(7, $this->discussion(self::REVIEW, self::MEMBER)['userRating']);
        $this->assertNull($this->discussion(self::REVIEW, self::MEMBER2)['userRating']);
    }
}
