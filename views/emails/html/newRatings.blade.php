<x-mail::html.notification>
    <x-slot:body>
        {!! $formatter->convert($translator->trans('tryhackx-topic-rating.email.new_ratings.html.body', [
            '{title}' => $blueprint->discussion->title,
            '{average}' => number_format($blueprint->average, 1),
            '{url}' => $url->to('forum')->route('discussion', ['id' => $blueprint->discussion->id]),
        ])) !!}
    </x-slot:body>
</x-mail::html.notification>
