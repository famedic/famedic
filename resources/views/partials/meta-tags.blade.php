@php
    $defaultDescription = 'Cuida tu salud y la de tu familia con Famedic. Accede a atención médica, estudios de laboratorio, servicios de salud y beneficios exclusivos con cobertura nacional.';
    $defaultOgDescription = 'Encuentra atención médica, estudios de laboratorio y beneficios para cuidar tu salud y la de tu familia.';
    $defaultTwitterDescription = 'Atención médica, estudios de laboratorio y beneficios para ti y tu familia.';
    $defaultUrl = 'https://famedic.com.mx/';
    $defaultImage = 'https://famedic.com.mx/images/og/famedic-og.png';
@endphp

<meta name="description" content="{{ $description ?? $defaultDescription }}">

@if(! empty($canonicalUrl))
<link rel="canonical" href="{{ $canonicalUrl }}">
@endif
@if(! empty($robots))
<meta name="robots" content="{{ $robots }}">
@endif

{{-- Open Graph / Facebook --}}
<meta property="og:type" content="{{ $ogType ?? 'website' }}">
<meta property="og:site_name" content="{{ $ogSiteName ?? 'Famedic' }}">
<meta property="og:url" content="{{ $ogUrl ?? $defaultUrl }}">
<meta property="og:title" content="{{ $ogTitle ?? 'Famedic | Salud al alcance de todos' }}">
<meta property="og:description" content="{{ $ogDescription ?? $defaultOgDescription }}">
<meta property="og:image" content="{{ $ogImage ?? $defaultImage }}">
<meta property="og:image:width" content="{{ $ogImageWidth ?? '1200' }}">
<meta property="og:image:height" content="{{ $ogImageHeight ?? '630' }}">
<meta property="og:image:alt" content="{{ $ogImageAlt ?? 'Famedic - Salud y tecnología a bajo costo' }}">

{{-- Twitter --}}
<meta name="twitter:card" content="{{ $twitterCard ?? 'summary_large_image' }}">
<meta name="twitter:title" content="{{ $twitterTitle ?? 'Famedic | Salud al alcance de todos' }}">
<meta name="twitter:description" content="{{ $twitterDescription ?? $defaultTwitterDescription }}">
<meta name="twitter:image" content="{{ $twitterImage ?? $ogImage ?? $defaultImage }}">

@if(isset($structuredData))
{{-- Structured Data --}}
<script type="application/ld+json">
@json($structuredData)
</script>
@endif
