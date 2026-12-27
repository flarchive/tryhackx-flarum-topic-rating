<?php

namespace TryHackX\TopicRating\Tests\integration\api;

use Flarum\Group\Group;
use Flarum\Tags\Tag;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\TopicRating\Tests\integration\RatingTestCase;

class TagRulesTest extends RatingTestCase
{
    protected const UNCONFIRMED = 5;
    protected const VIP_USER = 6;
    protected const VIP = 5;

    protected const PRIMARY = 1;
    protected const PARENT = 2;
    protected const CHILD = 3;
    protected const SECONDARY = 4;
    protected const RESTRICTED = 5;
    protected const OTHER_PRIMARY = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-topic-rating');

        $this->prepareDatabase([
            User::class => [
                ['id' => self::UNCONFIRMED, 'username' => 'fresh', 'email' => 'fresh@machine.local', 'is_email_confirmed' => 0],
                ['id' => self::VIP_USER, 'username' => 'vip', 'email' => 'vip@machine.local', 'is_email_confirmed' => 1],
            ],
            Group::class => [
                ['id' => self::VIP, 'name_singular' => 'VIP', 'name_plural' => 'VIP'],
            ],
            'group_user' => [
                ['user_id' => self::VIP_USER, 'group_id' => self::VIP],
            ],
            Tag::class => [
                ['id' => self::PRIMARY, 'name' => 'Primary', 'slug' => 'primary', 'position' => 0, 'is_primary' => true],
                ['id' => self::PARENT, 'name' => 'Parent', 'slug' => 'parent', 'position' => 1, 'is_primary' => true],
                ['id' => self::CHILD, 'name' => 'Child', 'slug' => 'child', 'position' => 0, 'parent_id' => self::PARENT, 'is_primary' => true],
                ['id' => self::SECONDARY, 'name' => 'Secondary', 'slug' => 'secondary', 'position' => null, 'is_primary' => false],
                ['id' => self::RESTRICTED, 'name' => 'Restricted', 'slug' => 'restricted', 'position' => 2, 'is_primary' => true, 'is_restricted' => true],
                ['id' => self::OTHER_PRIMARY, 'name' => 'Other', 'slug' => 'other', 'position' => 3, 'is_primary' => true],
            ],
            'group_permission' => [
                ['group_id' => Group::GUEST_ID, 'permission' => 'tag'.self::RESTRICTED.'.viewForum'],
            ],
        ]);
    }

    protected function permissions(array $granted): void
    {
        $table = $this->database()->table('group_permission');
        $table->clone()->where('permission', 'like', '%discussion.rate%')->delete();

        foreach ($granted as $permission => $group) {
            $table->clone()->insert(['group_id' => $group, 'permission' => $permission]);
        }
    }

    public static function cases(): array
    {
        $rate = ['discussion.rate' => Group::MEMBER_ID];
        $off = ['state' => 'disabled'];
        $on = ['state' => 'enabled'];
        $vip = ['state' => 'groups', 'groups' => [self::VIP]];
        $inTag = ['tag'.self::RESTRICTED.'.discussion.rate' => Group::MEMBER_ID];
        $inTagVip = ['tag'.self::RESTRICTED.'.discussion.rate' => self::VIP];

        return [
            'primary tag, nothing configured' => [200, [self::PRIMARY], [], self::MEMBER, $rate],
            'no tags' => [200, [], [], self::MEMBER, $rate],
            'no tags, switched off' => [403, [], [], self::MEMBER, $rate, ['untagged_enabled' => '0']],
            'secondary alone, nothing configured' => [403, [self::SECONDARY], [], self::MEMBER, $rate],
            'secondary alone, another tag configured' => [403, [self::SECONDARY], [self::OTHER_PRIMARY => $off], self::MEMBER, $rate],
            'secondary alone, enabled' => [200, [self::SECONDARY], [self::SECONDARY => $on], self::MEMBER, $rate],
            'child inherits a disabled parent' => [403, [self::PARENT, self::CHILD], [self::PARENT => $off], self::MEMBER, $rate],
            'child without its parent on the topic' => [403, [self::CHILD], [self::PARENT => $off], self::MEMBER, $rate],
            'child enabled under a disabled parent' => [200, [self::PARENT, self::CHILD], [self::PARENT => $off, self::CHILD => $on], self::MEMBER, $rate],
            'child inherits the groups of its parent' => [403, [self::PARENT, self::CHILD], [self::PARENT => $vip], self::MEMBER, $rate],
            'child inherits the groups, member of the group' => [200, [self::PARENT, self::CHILD], [self::PARENT => $vip], self::VIP_USER, $rate],
            'empty group list lets nobody in' => [403, [self::PRIMARY], [self::PRIMARY => ['state' => 'groups', 'groups' => []]], self::MEMBER, $rate],
            'pair disabled' => [403, [self::PRIMARY, self::SECONDARY], [self::PRIMARY.'_'.self::SECONDARY => $off], self::MEMBER, $rate],
            'pair inherits the primary tag' => [200, [self::PRIMARY, self::SECONDARY], [], self::MEMBER, $rate],
            'pair of the parent applies to the child' => [403, [self::PARENT, self::CHILD, self::SECONDARY], [self::PARENT.'_'.self::SECONDARY => $off], self::MEMBER, $rate],
            'pair of the child wins' => [200, [self::PARENT, self::CHILD, self::SECONDARY], [self::PARENT.'_'.self::SECONDARY => $off, self::CHILD.'_'.self::SECONDARY => $on], self::MEMBER, $rate],
            'most permissive primary tag wins' => [200, [self::PRIMARY, self::OTHER_PRIMARY], [self::PRIMARY => $off], self::MEMBER, $rate],
            'restricted tag, only the global permission' => [403, [self::RESTRICTED], [], self::MEMBER, $rate],
            'restricted tag, tag permission only' => [200, [self::RESTRICTED], [], self::VIP_USER, $inTagVip],
            'restricted tag, group picked in the tree' => [200, [self::RESTRICTED], [self::RESTRICTED => $vip], self::VIP_USER, []],
            'restricted tag, bypass group' => [200, [self::RESTRICTED], [], self::VIP_USER, [], ['bypass_groups' => '["5"]']],
            'open tag, tag permission of another tag' => [403, [self::PRIMARY], [], self::VIP_USER, $inTagVip],
            'unconfirmed account' => [403, [self::PRIMARY], [], self::UNCONFIRMED, $rate],
            'unconfirmed account allowed' => [200, [self::PRIMARY], [], self::UNCONFIRMED, $rate, ['allow_unactivated' => '1']],
            'unconfirmed account allowed, another tag configured' => [200, [self::PRIMARY], [self::OTHER_PRIMARY => $off], self::UNCONFIRMED, $rate, ['allow_unactivated' => '1']],
            'unconfirmed account allowed, disabled tag' => [403, [self::PRIMARY], [self::PRIMARY => $off], self::UNCONFIRMED, $rate, ['allow_unactivated' => '1']],
            'unconfirmed account allowed, nobody may rate' => [403, [self::PRIMARY], [], self::UNCONFIRMED, [], ['allow_unactivated' => '1']],
            'unconfirmed account allowed, restricted tag' => [200, [self::RESTRICTED], [], self::UNCONFIRMED, $inTag, ['allow_unactivated' => '1']],
            'admin in the bypass group' => [200, [self::PRIMARY], [self::PRIMARY => $off], self::ADMIN, $rate],
            'admin outside the bypass group' => [403, [self::PRIMARY], [self::PRIMARY => $off], self::ADMIN, $rate, ['bypass_groups' => '[]']],
        ];
    }

    #[Test]
    #[DataProvider('cases')]
    public function tag_rules(int $expected, array $tags, array $config, int $user, array $permissions, array $settings = []): void
    {
        $this->setting('tryhackx-topic-rating.tag_config', json_encode((object) $config));

        foreach ($settings as $key => $value) {
            $this->setting('tryhackx-topic-rating.'.$key, $value);
        }

        $this->prepareDatabase([
            'discussion_tag' => array_map(fn (int $tag) => ['discussion_id' => self::REVIEW, 'tag_id' => $tag], $tags),
        ]);
        $this->permissions($permissions);

        $this->assertSame($expected, $this->rate($user, self::REVIEW, 8)->getStatusCode());
        $this->assertSame($expected === 200, $this->discussion(self::REVIEW, $user)['canRate']);
    }

    #[Test]
    public function a_primary_tag_is_known_by_its_position(): void
    {
        $this->prepareDatabase(['discussion_tag' => [['discussion_id' => self::REVIEW, 'tag_id' => self::PRIMARY]]]);
        $this->database()->table('tags')->where('id', self::PRIMARY)->update(['is_primary' => false]);

        $this->assertSame(200, $this->rate(self::MEMBER, self::REVIEW, 8)->getStatusCode());
    }

    #[Test]
    public function activation_is_suggested_only_when_it_would_help(): void
    {
        $this->setting('tryhackx-topic-rating.hide_disabled_ratings', '0');
        $this->setting('tryhackx-topic-rating.tag_config', json_encode([self::OTHER_PRIMARY => ['state' => 'disabled']]));
        $this->prepareDatabase(['discussion_tag' => [
            ['discussion_id' => self::REVIEW, 'tag_id' => self::PRIMARY],
            ['discussion_id' => self::OTHER, 'tag_id' => self::OTHER_PRIMARY],
        ]]);

        $this->assertTrue($this->discussion(self::REVIEW, self::UNCONFIRMED)['canRateRequiresActivation']);
        $this->assertFalse($this->discussion(self::OTHER, self::UNCONFIRMED)['canRateRequiresActivation']);
    }
}
