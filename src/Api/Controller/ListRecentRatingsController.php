<?php

namespace TryHackX\TopicRating\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\TopicRating\Rating;

class ListRecentRatingsController implements RequestHandlerInterface
{
    private const PAGE = 25;
    private const REMOVALS = 10;

    public function __construct(protected ConnectionInterface $db, protected UrlGenerator $url, protected SlugManager $slugs)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $params = $request->getQueryParams();
        $offset = max(0, (int) Arr::get($params, 'offset'));
        $userId = (int) Arr::get($params, 'user');

        $ratings = Rating::query()
            ->when($userId, fn ($query) => $query->where('user_id', $userId))
            ->with(['user', 'discussion'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit(self::PAGE + 1)
            ->get();
        $shown = $ratings->take(self::PAGE);
        $totals = Rating::query()->whereIn('user_id', $shown->pluck('user_id')->unique())->groupBy('user_id')->selectRaw('user_id, count(*) as total')->toBase()->pluck('total', 'user_id');

        return new JsonResponse([
            'data' => $shown->map(fn (Rating $rating) => [
                'id' => $rating->id,
                'rating' => (int) $rating->rating,
                'comment' => $rating->comment,
                'updatedAt' => $rating->updated_at?->toIso8601String(),
                'user' => $this->user($rating->user),
                'userTotal' => (int) ($totals[$rating->user_id] ?? 0),
                'topic' => $this->topic($rating->discussion),
            ])->values(),
            'more' => $ratings->count() > self::PAGE,
            'removals' => $offset || $userId ? [] : $this->removals(),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function removals(): array
    {
        $rows = $this->db->table('discussion_rating_removals')->orderByDesc('id')->limit(self::REMOVALS)->get();
        $users = User::query()->findMany($rows->pluck('actor_id')->merge($rows->pluck('user_id'))->filter()->unique())->keyBy('id');
        $topics = Discussion::query()->findMany($rows->pluck('discussion_id')->filter()->unique())->keyBy('id');

        return $rows->map(fn ($row) => [
            'id' => $row->id,
            'actor' => $this->user($users[$row->actor_id] ?? null),
            'user' => $row->user_id ? $this->user($users[$row->user_id] ?? null) : null,
            'topic' => $row->discussion_id ? $this->topic($topics[$row->discussion_id] ?? null) : null,
            'amount' => (int) $row->amount,
            'createdAt' => str_replace(' ', 'T', (string) $row->created_at).'Z',
        ])->all();
    }

    /**
     * @return array{id: int|null, name: string|null, url: string|null}
     */
    protected function user(?User $user): array
    {
        return [
            'id' => $user?->id,
            'name' => $user?->display_name,
            'url' => $user ? $this->url->to('forum')->route('user', ['username' => $this->slugs->forResource(User::class)->toSlug($user)]) : null,
        ];
    }

    /**
     * @return array{title: string|null, url: string|null}
     */
    protected function topic(?Discussion $discussion): array
    {
        return [
            'title' => $discussion?->title,
            'url' => $discussion ? $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion)]) : null,
        ];
    }
}
