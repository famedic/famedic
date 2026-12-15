@php
    $article = $props['article'];
@endphp
@include('blog.fallback._layout-start')
<main class="mx-auto max-w-3xl px-6 py-10">
    @if (! empty($props['preview']))
        <p class="mb-6 rounded-lg bg-amber-100 p-3 text-sm text-amber-900">Vista previa ({{ $props['preview']['status_label'] }}). Esta página no es pública.</p>
    @endif
    <article class="space-y-6">
        <header class="space-y-3">
            @if (! empty($article['category']))
                @if (! empty($article['category']['url']))
                    <a href="{{ $article['category']['url'] }}" class="text-sm font-semibold uppercase tracking-wide text-famedic-light">{{ $article['category']['name'] }}</a>
                @else
                    <p class="text-sm font-semibold uppercase tracking-wide text-famedic-light">{{ $article['category']['name'] }}</p>
                @endif
            @endif
            <h1 class="font-poppins text-3xl font-semibold text-famedic-dark sm:text-4xl">{{ $article['title'] }}</h1>
            @if (! empty($article['excerpt']))
                <p class="text-lg text-zinc-600">{{ $article['excerpt'] }}</p>
            @endif
            <p class="text-sm text-zinc-500">
                @if (! empty($article['author']))
                    Por
                    @if (! empty($article['author']['url']))
                        <a href="{{ $article['author']['url'] }}" rel="author">{{ $article['author']['name'] }}</a>
                    @else
                        {{ $article['author']['name'] }}
                    @endif
                    ·
                @endif
                @if (! empty($article['published_at']))
                    <time datetime="{{ $article['published_at'] }}">{{ $article['published_label'] }}</time>
                @endif
            </p>
        </header>

        @if (! empty($article['cover']))
            <img src="{{ $article['cover']['url'] }}" alt="{{ $article['cover']['alt'] }}" class="w-full rounded-2xl" @if($article['cover']['width']) width="{{ $article['cover']['width'] }}" height="{{ $article['cover']['height'] }}" @endif>
        @endif

        <div class="prose prose-zinc max-w-none">
            @foreach ($article['blocks'] as $block)
                @switch($block['type'])
                    @case('paragraph')
                        {!! $block['html'] !!}
                        @break
                    @case('heading')
                        <h{{ $block['level'] }} id="{{ $block['anchor'] }}">{{ $block['text'] }}</h{{ $block['level'] }}>
                        @break
                    @case('list')
                        @if ($block['style'] === 'ordered')
                            <ol>@foreach ($block['items'] as $item)<li>{!! $item !!}</li>@endforeach</ol>
                        @else
                            <ul>@foreach ($block['items'] as $item)<li>{!! $item !!}</li>@endforeach</ul>
                        @endif
                        @break
                    @case('quote')
                        <blockquote><p>{!! $block['html'] !!}</p>@if ($block['cite'])<cite>{{ $block['cite'] }}</cite>@endif</blockquote>
                        @break
                    @case('image')
                        <figure>
                            <img src="{{ $block['media']['url'] }}" alt="{{ $block['alt'] }}" loading="lazy" @if($block['media']['width']) width="{{ $block['media']['width'] }}" height="{{ $block['media']['height'] }}" @endif>
                            @if ($block['caption'])<figcaption>{{ $block['caption'] }}</figcaption>@endif
                        </figure>
                        @break
                    @case('video')
                        <figure>
                            <video controls preload="none" @if($block['media']['poster_url']) poster="{{ $block['media']['poster_url'] }}" @endif>
                                <source src="{{ $block['media']['url'] }}" @if($block['media']['mime']) type="{{ $block['media']['mime'] }}" @endif>
                            </video>
                            @if ($block['caption'] || $block['title'])<figcaption>{{ $block['title'] ?? $block['caption'] }}</figcaption>@endif
                        </figure>
                        @break
                    @case('audio')
                        <figure>
                            <audio controls preload="none" src="{{ $block['media']['url'] }}"></audio>
                            @if ($block['caption'] || $block['title'])<figcaption>{{ $block['title'] ?? $block['caption'] }}</figcaption>@endif
                        </figure>
                        @break
                    @case('embed')
                    @case('social')
                        <p><a href="{{ $block['url'] }}" target="_blank" rel="noopener noreferrer">Ver en {{ $block['provider_label'] }}</a>@if ($block['caption']) — {{ $block['caption'] }}@endif</p>
                        @break
                    @case('cta')
                        <aside class="not-prose my-6 rounded-2xl bg-famedic-dark p-6 text-white">
                            @if ($block['text'])<p class="mb-3">{{ $block['text'] }}</p>@endif
                            <a href="{{ $block['href'] }}" class="inline-block rounded-full bg-famedic-lime px-5 py-2 font-semibold text-famedic-darker">{{ $block['label'] }}</a>
                        </aside>
                        @break
                    @case('steps')
                        @if (! empty($block['title']))<h3>{{ $block['title'] }}</h3>@endif
                        <ol>
                            @foreach ($block['items'] as $item)
                                <li><strong>{{ $item['title'] }}</strong> {{ $item['text'] }}</li>
                            @endforeach
                        </ol>
                        @break
                    @case('highlights')
                        @if (! empty($block['title']))<h2>{{ $block['title'] }}</h2>@endif
                        <ul>
                            @foreach ($block['items'] as $item)
                                <li>{{ $item['text'] }}</li>
                            @endforeach
                        </ul>
                        @break
                @endswitch
            @endforeach
        </div>

        <p class="text-sm">
            Compartir:
            <a href="{{ $article['share']['whatsapp_url'] }}" target="_blank" rel="noopener noreferrer">WhatsApp</a> ·
            <a href="{{ $article['share']['facebook_url'] }}" target="_blank" rel="noopener noreferrer">Facebook</a>
        </p>
    </article>

    @if (! empty($props['related']))
        <section class="mt-12 space-y-4" aria-labelledby="related-heading">
            <h2 id="related-heading" class="font-poppins text-xl font-semibold text-famedic-dark">Artículos relacionados</h2>
            <div class="grid gap-6 sm:grid-cols-2">
                @foreach ($props['related'] as $card)
                    @include('blog.fallback._card', ['card' => $card])
                @endforeach
            </div>
        </section>
    @endif
</main>
