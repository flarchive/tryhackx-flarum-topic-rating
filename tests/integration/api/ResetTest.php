<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class ResetTest extends RatingTestCase
{
    #[Test]
    public function resetting_the_author_mode_re_derives_the_scores(): void
    {
        $this->authorMode('author_only');
        $this->insertRating(self::MEMBER, self::REVIEW, 2);
        $this->assertRated($this->rate(self::AUTHOR, self::REVIEW, 10));
        $this->assertSame(1, (int) $this->row(self::REVIEW)->rating_count);

        $response = $this->send($this->request('DELETE', '/api/settings', [
            'authenticatedAs' => self::ADMIN,
            'json' => ['keys' => ['tryhackx-topic-rating.author_mode'], 'extensionId' => 'tryhackx-topic-rating'],
        ]));

        $this->assertSame(204, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(2, (int) $this->row(self::REVIEW)->rating_count);
        $this->assertEqualsWithDelta(3.0, (float) $this->row(self::REVIEW)->rating_average, 0.001);
    }
}
