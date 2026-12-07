<article class="overflow-hidden rounded-2xl border border-zinc-200 bg-white">
    @if (! empty($card['cover']))
        <img src="{{ $card['cover']['url'] }}" alt="{{ $card['cover']['alt'] }}" width="800" height="450" loading="lazy" class="aspect-video w-full object-cover">
    @endif
    <div class="space-y-2 p-5">
        @if (! empty($card['category']))
            <p class="text-xs font-semibold uppercase tracking-wide text-famedic-light">{{ $card['category']['name'] }}</p>
        @endif
        <h2 class="text-lg font-semibold text-famedic-dark"><a href="{{ $card['url'] }}">{{ $card['title'] }}</a></h2>
        @if (! empty($card['excerpt']))
            <p class="text-sm text-zinc-600">{{ $card['excerpt'] }}</p>
        @endif
        @if (! empty($card['published_at']))
            <p class="text-xs text-zinc-500"><time datetime="{{ $card['published_at'] }}">{{ $card['published_label'] }}</time></p>
        @endif
    </div>
</article>
