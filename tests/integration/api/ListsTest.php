<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Tags\Tag;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class ListsTest extends RatingTestCase
{
    protected const TOPICS = 12;
    protected const RATED = 5;
    protected const CLOSED = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags');
        $this->prepareDatabase([
            Tag::class => [
                ['id' => self::RATED, 'name' => 'Rated', 'slug' => 'rated', 'position' => 0, 'parent_id' => null, 'is_restricted' => false],
                ['id' => self::CLOSED, 'name' => 'Closed', 'slug' => 'closed', 'position' => 1, 'parent_id' => null, 'is_restricted' => false],
            ],
        ]);
        $this->authorMode('exclude', [self::CLOSED]);
        $this->setting('tryhackx-topic-rating.tag_config', json_encode([(string) self::CLOSED => ['state' => 'disabled']]));
    }

    /**
     * @return array<int, int> ids of topics that the member has rated, in turn with the one tag and with the other
     */
    protected function topics(): array
    {
        $this->app();
        $ids = range(101, 100 + self::TOPICS);
        $now = Carbon::now();

        foreach ($ids as $id) {
            $this->database()->table('discussions')->insert(['id' => $id, 'title' => 'Topic '.$id, 'slug' => 'topic-'.$id, 'created_at' => $now, 'last_posted_at' => $now, 'user_id' => self::AUTHOR]);
            $this->database()->table('discussion_tag')->insert(['discussion_id' => $id, 'tag_id' => $id % 2 ? self::RATED : self::CLOSED]);
            $this->insertRating(self::MEMBER, $id, 8);
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $params
     * @return array{array<string, mixed>, int} the answer, and how many times the tags of topics were read for it
     */
    protected function ask(string $path, array $params): array
    {
        $asked = 0;
        $listening = true;
        $this->database()->listen(function ($query) use (&$asked, &$listening): void {
            $asked += $listening && preg_match('/^select .(tags.\.\*, .discussion_tag|tag_id. from .discussion_tag)/', $query->sql) ? 1 : 0;
        });
        $response = $this->send($this->request('GET', $path, ['authenticatedAs' => self::MEMBER])->withQueryParams($params));
        $listening = false;
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return [json_decode((string) $response->getBody(), true), $asked];
    }

    /**
     * @param array<int, int> $ids
     * @param array<int, array<string, mixed>> $rows
     */
    protected function assertRules(array $ids, array $rows): void
    {
        $rows = array_column($rows, 'attributes', 'id');

        foreach ($ids as $id) {
            $this->assertSame($id % 2 ? [true, 'default'] : [false, 'exclude'], [$rows[$id]['canRate'], $rows[$id]['ratingAuthorMode']], "topic $id");
        }
    }

    #[Test]
    public function a_list_of_topics_reads_their_tags_once_whatever_it_is_asked_for(): void
    {
        $ids = $this->topics();

        foreach ([[], ['include' => 'user'], ['include' => 'user', 'fields' => ['discussions' => 'canRate,ratingAuthorMode']]] as $params) {
            [$body, $asked] = $this->ask('/api/discussions', $params);
            $this->assertRules($ids, $body['data']);
            $this->assertSame(1, $asked);
        }
    }

    #[Test]
    public function the_ratings_of_a_person_read_the_tags_of_their_topics_once(): void
    {
        $ids = $this->topics();
        [$body, $asked] = $this->ask('/api/discussion-ratings', ['user_id' => (string) self::MEMBER, 'include' => 'discussion', 'page' => ['limit' => '20']]);

        $this->assertCount(self::TOPICS, $body['data']);
        $this->assertRules($ids, array_filter($body['included'], fn (array $row) => $row['type'] === 'discussions'));
        $this->assertSame(1, $asked);
    }

    #[Test]
    public function an_open_topic_reads_its_tags_once_for_every_question_about_it(): void
    {
        [$rated, $closed] = $this->topics();

        [$body, $asked] = $this->ask('/api/discussion-ratings/poll', ['discussion_id' => (string) $rated]);
        $this->assertSame(['default', 1], [$body['ratingAuthorMode'], $asked]);

        [$body, $asked] = $this->ask('/api/discussion-ratings/poll', ['discussion_id' => (string) $closed]);
        $this->assertSame(['exclude', 1], [$body['ratingAuthorMode'], $asked]);
    }
}
