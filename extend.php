<?php

namespace TryHackX\TopicRating;

use Flarum\Api\Endpoint;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Gdpr\Extend\UserData;
use Flarum\Tags\Event\Deleting;
use Flarum\Tags\Event\DiscussionWasTagged;
use TryHackX\TopicRating\Access\RatingPolicy;
use TryHackX\TopicRating\Access\RatingThrottler;
use TryHackX\TopicRating\Api\Controller;
use TryHackX\TopicRating\Api\DiscussionRatingFields;
use TryHackX\TopicRating\Api\ForumRatingFields;
use TryHackX\TopicRating\Api\Resource\RatingResource;
use TryHackX\TopicRating\Api\UserRatingFields;
use TryHackX\TopicRating\Console\RecalculateRatingsCommand;
use TryHackX\TopicRating\Data\Ratings;
use TryHackX\TopicRating\Listener\CleanupTagConfig;
use TryHackX\TopicRating\Listener\RefreshScoresWhenAuthorModeChanges;
use TryHackX\TopicRating\Listener\RefreshScoreWhenRetagged;
use TryHackX\TopicRating\Listener\ReleaseRatingsOfDeletedUser;
use TryHackX\TopicRating\Notification\NewRatingsBlueprint;
use TryHackX\TopicRating\Provider\TopicRatingServiceProvider;

$oneOf = fn (array $values, string $default) => fn ($value): string => in_array($value, $values, true) ? $value : $default;

$avatars = $oneOf(['show', 'with_image', 'always', 'hide'], 'show');

$style = $oneOf(['full_meta', 'full_title', 'single_filled_meta', 'single_filled_title', 'single_bucket_meta', 'single_bucket_title'], 'full_meta');

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less')
        ->route('/u/{username}/ratings', 'user.ratings'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),
    new Extend\Locales(__DIR__.'/locale/shared'),

    (new Extend\View())
        ->namespace('tryhackx-topic-rating', __DIR__.'/views'),

    (new Extend\Model(Discussion::class))
        ->hasMany('ratings', Rating::class, 'discussion_id')
        ->cast('last_rated_at', 'datetime')
        ->cast('rating_disabled', 'boolean')
        ->cast('rating_frozen', 'boolean'),

    (new Extend\ServiceProvider())
        ->register(TopicRatingServiceProvider::class),

    new Extend\ApiResource(RatingResource::class),

    (new Extend\ApiResource(DiscussionResource::class))
        ->fields(DiscussionRatingFields::class),

    (new Extend\ApiResource(UserResource::class))
        ->fields(UserRatingFields::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(ForumRatingFields::class),

    (new Extend\Routes('api'))
        ->post('/discussion-ratings', 'discussion-ratings.create', Controller\CreateRatingController::class)
        ->delete('/discussion-ratings', 'discussion-ratings.delete', Controller\DeleteRatingController::class)
        ->get('/discussion-ratings/poll', 'discussion-ratings.poll', Controller\PollRatingController::class)
        ->get('/discussion-ratings/recent', 'discussion-ratings.recent', Controller\ListRecentRatingsController::class)
        ->delete('/discussion-ratings/of-user/{id:[0-9]+}', 'discussion-ratings.remove-user', Controller\RemoveRatingsOfUserController::class)
        ->delete('/discussion-ratings/{id:[0-9]+}[/{part:comment}]', 'discussion-ratings.remove', Controller\RemoveRatingController::class)
        ->post('/discussions/{id}/toggle-rating', 'discussions.toggle-rating', Controller\ToggleRatingController::class)
        ->post('/discussions/{id}/reset-ratings', 'discussions.reset-ratings', Controller\ResetRatingsController::class),

    (new Extend\ThrottleApi())
        ->set('tryhackx-topic-rating', RatingThrottler::class),

    (new Extend\Policy())
        ->modelPolicy(Discussion::class, RatingPolicy::class),

    (new Extend\Notification())
        ->type(NewRatingsBlueprint::class, ['alert']),

    (new Extend\User())
        ->registerPreference('tryhackxShowRatings', 'boolval', false),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new UserData())->addType(Ratings::class),
        ])
        ->whenExtensionEnabled('flarum-tags', fn () => [
            (new Extend\Frontend('forum'))
                ->content(RatingSchema::class, -100),
            (new Extend\Event())
                ->listen(Deleting::class, CleanupTagConfig::class)
                ->listen(DiscussionWasTagged::class, RefreshScoreWhenRetagged::class),
            (new Extend\ApiResource(DiscussionResource::class))
                ->endpoint([Endpoint\Index::class, Endpoint\Show::class], fn (Endpoint\Index|Endpoint\Show $endpoint) => $endpoint->eagerLoad(['tags'])),
            (new Extend\ApiResource(RatingResource::class))
                ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint->eagerLoadWhenIncluded(['discussion' => ['discussion.tags']])),
        ]),

    (new Extend\Event())
        ->subscribe(RefreshScoresWhenAuthorModeChanges::class)
        ->subscribe(ReleaseRatingsOfDeletedUser::class),

    (new Extend\Console())
        ->command(RecalculateRatingsCommand::class),

    (new Extend\Settings())
        ->default('tryhackx-topic-rating.enabled', true)
        ->default('tryhackx-topic-rating.allow_unactivated', false)
        ->default('tryhackx-topic-rating.show_on_list', true)
        ->default('tryhackx-topic-rating.rate_on_list', true)
        ->default('tryhackx-topic-rating.show_number_desktop', true)
        ->default('tryhackx-topic-rating.show_number_mobile', false)
        ->default('tryhackx-topic-rating.list_style_desktop', 'full_meta')
        ->default('tryhackx-topic-rating.list_style_mobile', 'full_meta')
        ->default('tryhackx-topic-rating.hide_empty_for_nonvoters', false)
        ->default('tryhackx-topic-rating.single_clickable', true)
        ->default('tryhackx-topic-rating.single_modal_rate', false)
        ->default('tryhackx-topic-rating.comments_enabled', false)
        ->default('tryhackx-topic-rating.realtime_enabled', true)
        ->default('tryhackx-topic-rating.poll_interval', 8)
        ->default('tryhackx-topic-rating.tag_config', '{}')
        ->default('tryhackx-topic-rating.untagged_enabled', true)
        ->default('tryhackx-topic-rating.display_when_restricted', 'readonly')
        ->default('tryhackx-topic-rating.hide_disabled_ratings', true)
        ->default('tryhackx-topic-rating.bypass_groups', '["1"]')
        ->default('tryhackx-topic-rating.min_account_days', 0)
        ->default('tryhackx-topic-rating.min_posts', 0)
        ->default('tryhackx-topic-rating.rate_limit', 20)
        ->default('tryhackx-topic-rating.freeze_locked', false)
        ->default('tryhackx-topic-rating.show_moderation_controls', false)
        ->default('tryhackx-topic-rating.author_mode', AuthorMode::DEFAULT)
        ->default('tryhackx-topic-rating.author_mode_tags', '[]')
        ->default('tryhackx-topic-rating.schema_tags', '{}')
        ->default('tryhackx-topic-rating.schema_min', 3)
        ->serializeToForum('tryhackxTopicRatingEnabled', 'tryhackx-topic-rating.enabled', 'boolval')
        ->serializeToForum('tryhackxTopicRatingShowOnList', 'tryhackx-topic-rating.show_on_list', 'boolval')
        ->serializeToForum('tryhackxTopicRatingRateOnList', 'tryhackx-topic-rating.rate_on_list', 'boolval')
        ->serializeToForum('tryhackxTopicRatingShowNumberDesktop', 'tryhackx-topic-rating.show_number_desktop', 'boolval')
        ->serializeToForum('tryhackxTopicRatingShowNumberMobile', 'tryhackx-topic-rating.show_number_mobile', 'boolval')
        ->serializeToForum('tryhackxTopicRatingListStyleDesktop', 'tryhackx-topic-rating.list_style_desktop', $style)
        ->serializeToForum('tryhackxTopicRatingListStyleMobile', 'tryhackx-topic-rating.list_style_mobile', $style)
        ->serializeToForum('tryhackxTopicRatingHideEmptyForNonVoters', 'tryhackx-topic-rating.hide_empty_for_nonvoters', 'boolval')
        ->serializeToForum('tryhackxTopicRatingSingleClickable', 'tryhackx-topic-rating.single_clickable', 'boolval')
        ->serializeToForum('tryhackxTopicRatingSingleModalRate', 'tryhackx-topic-rating.single_modal_rate', 'boolval')
        ->serializeToForum('tryhackxTopicRatingShowModerationControls', 'tryhackx-topic-rating.show_moderation_controls', 'boolval')
        ->serializeToForum('tryhackxTopicRatingRealtimeEnabled', 'tryhackx-topic-rating.realtime_enabled', 'boolval')
        ->serializeToForum('tryhackxTopicRatingPollInterval', 'tryhackx-topic-rating.poll_interval', fn ($value): int => (int) $value ? max(5, min(300, (int) $value)) : 8)
        ->serializeToForum('tryhackxTopicRatingAuthorMode', AuthorModeResolver::MODE_SETTING, AuthorMode::normalize(...))
        ->serializeToForum('tryhackxTopicRatingAuthorModeTags', AuthorModeResolver::TAGS_SETTING, AuthorModeResolver::parseTagIds(...))
        ->serializeToForum('tryhackxAvatarModeDesktop', 'tryhackx-avatars.mode_desktop', $avatars)
        ->serializeToForum('tryhackxAvatarModeMobile', 'tryhackx-avatars.mode_mobile', $avatars),
];
