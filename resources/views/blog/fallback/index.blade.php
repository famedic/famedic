@php
    $paginator = $props['articles'];
    $heading = $props['category']['name'] ?? ($props['author']['name'] ?? ($props['home']['hero_title'] ?? 'Educación en Salud').' '.($props['home']['hero_highlight'] ?? ''));
    $intro = $props['category']['description'] ?? ($props['author']['bio'] ?? ($props['home']['hero_subtitle'] ?? 'Guías, consejos y contenido confiable de especialistas para ti y tu familia.'));
@endphp
@include('blog.fallback._layout-start')
<main class="mx-auto max-w-6xl space-y-8 px-6 py-10">
    <header class="space-y-3">
        <h1 class="font-poppins text-3xl font-semibold text-famedic-dark">{{ $heading }}</h1>
        @if ($intro)
            <p class="max-w-3xl text-zinc-600">{{ $intro }}</p>
        @endif
    </header>

    @if (! empty($props['categories']))
        <nav aria-label="Temas de Educación en Salud">
            <ul class="flex flex-wrap gap-2">
                <li><a href="{{ route('blog.index') }}" class="rounded-full border px-3 py-1 text-sm">Todos</a></li>
                @foreach ($props['categories'] as $category)
                    <li><a href="{{ $category['url'] }}" class="rounded-full border px-3 py-1 text-sm">{{ $category['name'] }}</a></li>
                @endforeach
            </ul>
        </nav>
    @endif

    @if ($paginator->isEmpty())
        <p class="rounded-2xl border border-dashed border-zinc-300 p-10 text-center text-zinc-600">Aún no hay artículos publicados.</p>
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($paginator->items() as $card)
                @include('blog.fallback._card', ['card' => $card])
            @endforeach
        </div>

        @if ($paginator->hasPages())
            <nav class="flex justify-between text-sm" aria-label="Paginación">
                @if ($paginator->previousPageUrl())
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Anterior</a>
                @else
                    <span></span>
                @endif
                <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
                @if ($paginator->nextPageUrl())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente</a>
                @endif
            </nav>
        @endif
    @endif
</main>
