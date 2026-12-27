<x-mail::plain.notification>
<x-slot:body>
{!! $translator->trans('tryhackx-topic-rating.email.new_ratings.plain.body', [
'{title}' => $blueprint->discussion->title,
'{average}' => number_format($blueprint->average, 1),
'{url}' => $url->to('forum')->route('discussion', ['id' => $blueprint->discussion->id]),
]) !!}
</x-slot:body>
</x-mail::plain.notification>
