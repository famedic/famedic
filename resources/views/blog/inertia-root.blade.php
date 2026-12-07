{{--
    Raíz de Inertia para las páginas públicas del blog.

    Si el servidor SSR de Inertia está disponible se usa su HTML (patrón
    existente: resources/js/ssr.jsx). Si no, se imprime un HTML inicial
    acotado al blog con el título, el contenido principal y los enlaces, para
    visitantes sin JavaScript y buscadores. React lo reemplaza al montar
    (ver data-server-fallback en resources/js/app.jsx).
--}}
@php
    if (! isset($__inertiaSsrDispatched)) {
        $__inertiaSsrDispatched = true;
        $__inertiaSsrResponse = app(\Inertia\Ssr\Gateway::class)->dispatch($page);
    }
@endphp
@if ($__inertiaSsrResponse)
    {!! $__inertiaSsrResponse->body !!}
@else
    <div id="app" data-page="{{ json_encode($page) }}" data-server-fallback="blog">
        @include('blog.fallback.'.$blogFallback['view'], ['props' => $blogFallback['props']])
    </div>
@endif
