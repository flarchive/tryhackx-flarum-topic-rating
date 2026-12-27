# Topic Rating

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/tryhackx/flarum-topic-rating.svg)](https://packagist.org/packages/tryhackx/flarum-topic-rating) [![Donate: XMR · BTC · ETH](https://img.shields.io/badge/donate-XMR%20%C2%B7%20BTC%20%C2%B7%20ETH-f26822.svg)](https://github.com/TryHackX/flarum-topic-rating#support-the-project)

A [Flarum](https://flarum.org) extension for **rating topics with stars**, from half a star to five: on the topic list, on the topic page and in a window that shows how people rated.

![The topic list with ratings](assets/list.webp)

## Support the project

Topic Rating is free and open source under the MIT license, written and maintained in spare time. If it is useful to you, please consider a donation. Any amount helps. Thank you!

<table>
  <thead>
    <tr><th>Currency</th><th>Network</th></tr>
  </thead>
  <tbody>
    <tr><td><b>Monero</b> (XMR)</td><td>Monero</td></tr>
    <tr><td colspan="2"><code>45hvee4Jv7qeAm6SrBzXb9YVjb8DkHtFtFh7qkDMxS9zYX3NRi1dV27MtSdVC5X8T1YVoiG8XFiJkh4p9UncqWGxHi4tiwk</code></td></tr>
    <tr><td><b>Bitcoin</b> (BTC)</td><td>Bitcoin (on-chain)</td></tr>
    <tr><td colspan="2"><code>bc1qncavcek4kknpvykedxas8kxash9kdng990qed2</code></td></tr>
    <tr><td><b>Ethereum</b> (ETH)</td><td>Ethereum (mainnet)</td></tr>
    <tr><td colspan="2"><code>0xa3d38d5Cf202598dd782C611e9F43f342C967cF5</code></td></tr>
  </tbody>
</table>

Send each coin only over the network named beside it; a transfer made over a different network may
never arrive. The same addresses are on the home page of
[tracker.tryhackx.org](https://tracker.tryhackx.org/), so each one can be checked against a second
source before you send.

## What it does

**Rating**
- Half stars with the mouse, a finger or the keyboard (arrows, Enter, Delete). On a phone, touching the small stars on the list opens a window with large ones, so nobody rates by accident.
- Your own rating stands below the stars, with a button to remove it. A second click on the same star does not remove it.
- Guests who click a star get the log-in window.
- Open topics refresh their ratings by themselves, less often while nothing changes and never in a hidden tab.

**The window with ratings**
- The average, five bars with the number of people for every star, and the list of people, the latest change first.
- Short opinions of up to 200 characters next to the stars, if you turn them on.

![The window with ratings](assets/window.webp)

**For readers and authors**
- A tab in the profile with one's own rated topics. It is private until its owner shares it in the settings.
- One notification a day per topic for its author: how many new ratings and the average, without names. E-mail only for those who turn it on.
- *Review mode*: the author's rating can count like any other, be forbidden, stand separately next to the average, or be the only one. In the last two, the author gives the stars while writing the topic.

**For moderators**
- Rating of a topic can be open, closed (the result stays) or hidden. Locked topics can have it closed by themselves.
- Delete a single rating, a single opinion, or all ratings of a topic. Administrators also get a list of the latest ratings, and delete all ratings of one person. Who deleted what is written down.
- Ratings from new accounts can wait: a least age of the account, a least number of posts, and a limit per minute.

**For search engines** (off by default)
- Topics with chosen tags can carry `AggregateRating` data. Use it only for real reviews.

## Who can rate

The first rule that fits decides:

1. The extension is off, or rating of the topic is hidden or closed: nobody.
2. The review mode excludes the person (the author, or everyone but the author): no.
3. The e-mail address is not confirmed: no, unless you allow it.
4. The person belongs to a group that can always rate: yes.
5. The account is too new or has too few posts: no.
6. Rules for tags. A main tag can allow everyone, nobody or chosen groups. A subtag follows its parent until it has its own rule, and a secondary tag can have its own rule below every main tag. When a topic has several tags, the most generous rule counts. In a restricted tag the group also needs the permission of that tag.
7. The permission *Rate topics*.

Who rated is visible to everyone, guests too, until you change the permission *See who rated a topic*. Others still see the average and the bars.

## Requirements

- Flarum `^2.1`, PHP `^8.3`

## Installation and updates

```sh
composer require tryhackx/flarum-topic-rating     # update: composer update tryhackx/flarum-topic-rating
php flarum migrate
php flarum cache:clear
```

Then turn the extension on in the administration panel.

## Settings

![The administration panel](assets/panel.webp)

| Setting | Default | What it does |
|---|---|---|
| Look on a computer / on a phone | Five stars at the end of the row | Or one star with a number, also after the title. |
| Number next to five stars | On a computer | The average and the number of people, for example 4.3 (12). |
| Short opinions | Off | Only for people who may reply in the topic without approval. |
| Refresh ratings by themselves | On, 8 s | 5 to 300 seconds. |
| Groups that can always rate | Administrators | Rules for tags and the protection do not stop them. |
| What people see who cannot rate | Stars that cannot be clicked | Or nothing, or a sentence. |
| Least age of the account, least posts | 0 | 0 turns it off. |
| Ratings per minute | 20 | For one person. |
| Locked topics have closed rating | Off | |
| The author's rating of an own topic | Counts like any other | See *Review mode* above. |
| Avatars, computer / phone | Show | Shared with [Thumb Sliders](https://github.com/TryHackX/flarum-thumb-sliders). |

## The command

`php flarum topic-rating:recalculate` counts every average again. You need it only after changing ratings directly in the database.

## Works with

[Thumb Sliders](https://github.com/TryHackX/flarum-thumb-sliders), [Homepage Blocks](https://github.com/TryHackX/flarum-homepage-blocks) (sorting and filters by rating), [FoF Discussion Views](https://github.com/FriendsOfFlarum/discussion-views), `flarum/tags`, `flarum/lock` and `flarum/gdpr` (ratings go into the export and are deleted with the account).

Other extensions can read `discussions.rating_average`, `rating_count` and `last_rated_at`.

## Development

This part is only for people who change the code. **The tests run on a throw-away database of their own (SQLite, unless you choose another one), never on the database of a forum.** An installed extension uses the database of your forum, and `php flarum migrate` makes its tables there.

```sh
composer install && composer test:setup && composer test
cd js && npm ci && npm test && npm run build
```

`js/src/forum/discussionListLayout.js`, `js/src/admin/avatars.js`, `less/discussion-list.less` and `locale/shared` are the same in Thumb Sliders; `shared.lock` keeps their checksums.

## License

[MIT](LICENSE)
