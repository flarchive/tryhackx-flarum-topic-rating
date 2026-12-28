<?php

namespace TryHackX\TopicRating\Notification;

use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\Locale\TranslatorInterface;
use Flarum\Notification\AlertableInterface;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Notification\MailableInterface;
use Flarum\User\User;

class NewRatingsBlueprint implements BlueprintInterface, AlertableInterface, MailableInterface
{
    public function __construct(public Discussion $discussion, public int $count, public float $average, public string $since)
    {
    }

    public function getSubject(): ?AbstractModel
    {
        return $this->discussion;
    }

    public function getFromUser(): ?User
    {
        return null;
    }

    /**
     * @return array{count: int, average: float, since: string}
     */
    public function getData(): array
    {
        return ['count' => $this->count, 'average' => $this->average, 'since' => $this->since];
    }

    public function getEmailViews(): array
    {
        return ['text' => 'tryhackx-topic-rating::emails.plain.newRatings', 'html' => 'tryhackx-topic-rating::emails.html.newRatings'];
    }

    public function getEmailSubject(TranslatorInterface $translator): string
    {
        return $translator->trans('tryhackx-topic-rating.email.new_ratings.subject', ['{title}' => $this->discussion->title]);
    }

    public static function getType(): string
    {
        return 'tryhackxNewRatings';
    }

    public static function getSubjectModel(): string
    {
        return Discussion::class;
    }
}
