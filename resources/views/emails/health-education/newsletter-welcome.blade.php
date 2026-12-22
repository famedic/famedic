@php
    $primary = $template->primary_color ?: '#1D6FE0';
    $accent = $template->accent_color ?: '#0B2A5B';
    $bg = $template->background_color ?: '#F4F7FB';
    $preheader = $template->preheader ?: 'Gracias por suscribirte al boletín de Educación en Salud de Famedic.';
    $logoUrl = $logoUrl ?? (rtrim((string) config('famedic.email_public_url', url('/')), '/').'/images/logo.png');
    $contentImageUrl = $contentImageUrl ?? null;
    $contentImageCaption = $contentImageCaption ?? null;
    // Saludo personalizado: usa el primer nombre del suscriptor cuando lo conocemos.
    $subscriberFirstName = trim((string) (\Illuminate\Support\Str::of((string) ($subscriber->name ?? ''))->trim()->explode(' ')->first() ?? ''));
    $subscriberFirstName = $subscriberFirstName !== '' ? \Illuminate\Support\Str::ucfirst($subscriberFirstName) : null;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>{{ $template->subject }}</title>
</head>
<body style="margin:0;padding:0;background-color:{{ $bg }};font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1E293B;-webkit-font-smoothing:antialiased;">
    {{-- Preheader oculto para la vista previa de la bandeja --}}
    <div style="display:none;font-size:1px;color:{{ $bg }};line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">
        {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:{{ $bg }};margin:0;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width:600px;width:100%;background-color:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E2E8F0;">
                    {{-- Encabezado --}}
                    <tr>
                        <td style="background-color:{{ $accent }};padding:22px 28px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                                <tr>
                                    <td style="vertical-align:middle;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                {{-- Logo sobre superficie blanca para que sea legible en todos los temas --}}
                                                <td style="vertical-align:middle;padding:0 12px 0 0;">
                                                    <a href="{{ $homeUrl }}" style="text-decoration:none;">
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="background-color:#FFFFFF;border-radius:10px;">
                                                            <tr>
                                                                <td style="padding:6px 8px;background-color:#FFFFFF;border-radius:10px;">
                                                                    <img src="{{ $logoUrl }}" alt="Famedic" height="32" style="display:block;border:0;height:32px;width:auto;outline:none;text-decoration:none;color:#0B2A5B;font-size:13px;font-weight:700;">
                                                                </td>
                                                            </tr>
                                                        </table>
                                                    </a>
                                                </td>
                                                <td style="vertical-align:middle;">
                                                    <a href="{{ $homeUrl }}" style="color:#FFFFFF;text-decoration:none;font-size:18px;font-weight:700;letter-spacing:-0.01em;">
                                                        Famedic
                                                    </a>
                                                    @if (filled($template->eyebrow_text))
                                                        <div style="margin-top:4px;font-size:11px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#E2E8F0;">
                                                            {{ $template->eyebrow_text }}
                                                        </div>
                                                    @endif
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td align="right" style="vertical-align:middle;">
                                        <span style="display:inline-block;padding:4px 10px;border-radius:999px;background-color:rgba(255,255,255,0.14);color:#FFFFFF;font-size:11px;font-weight:600;">
                                            Boletín
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Banner opcional de temporada --}}
                    @if ($bannerUrl)
                        <tr>
                            <td style="padding:0;line-height:0;background-color:#F8FAFC;">
                                <img src="{{ $bannerUrl }}" alt="{{ $template->name }}" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0;">
                            </td>
                        </tr>
                    @endif

                    {{-- Cuerpo principal --}}
                    <tr>
                        <td style="padding:32px 28px 24px 28px;">
                            <h1 style="margin:0 0 14px 0;font-size:24px;line-height:1.3;font-weight:700;color:{{ $accent }};">
                                {{ $template->greeting }}
                            </h1>

                            @if ($subscriberFirstName)
                                <p style="margin:0 0 14px 0;font-size:17px;line-height:1.5;font-weight:600;color:#0B2A5B;">
                                    Hola, {{ $subscriberFirstName }}:
                                </p>
                            @endif

                            @if (filled($template->intro_text))
                                <p style="margin:0 0 16px 0;font-size:15px;line-height:1.65;color:#334155;">
                                    {!! nl2br(e($template->intro_text)) !!}
                                </p>
                            @endif

                            @if (filled($template->body_text))
                                <p style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#475569;">
                                    {!! nl2br(e($template->body_text)) !!}
                                </p>
                            @endif

                            {{-- Imagen de contenido opcional --}}
                            @if ($contentImageUrl)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:4px 0 24px 0;">
                                    <tr>
                                        <td align="center" style="padding:0;">
                                            <img src="{{ $contentImageUrl }}" alt="{{ $contentImageCaption ?: $template->name }}" width="520" style="display:block;width:100%;max-width:520px;height:auto;border:0;border-radius:12px;outline:none;text-decoration:none;">
                                        </td>
                                    </tr>
                                    @if ($contentImageCaption)
                                        <tr>
                                            <td align="center" style="padding:8px 4px 0 4px;font-size:12px;line-height:1.5;color:#64748B;font-style:italic;">
                                                {{ $contentImageCaption }}
                                            </td>
                                        </tr>
                                    @endif
                                </table>
                            @endif

                            {{-- Bloque de origen de suscripción --}}
                            @if ($template->show_source_context)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 24px 0;background-color:{{ $bg }};border-left:4px solid {{ $primary }};border-radius:8px;">
                                    <tr>
                                        <td style="padding:14px 16px;">
                                            @if ($sourceArticle)
                                                <div style="font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.04em;color:#64748B;margin-bottom:4px;">
                                                    Te suscribiste desde el artículo
                                                </div>
                                                <div style="font-size:15px;font-weight:700;line-height:1.4;color:{{ $accent }};">
                                                    <a href="{{ $sourceArticle->slug ? route('blog.show', $sourceArticle->slug) : $homeUrl }}" style="color:{{ $primary }};text-decoration:none;">
                                                        {{ $sourceArticle->title }}
                                                    </a>
                                                </div>
                                                @if ($sourceArticle->category?->name)
                                                    <div style="margin-top:4px;font-size:12px;color:#64748B;">
                                                        Tema: {{ $sourceArticle->category->name }}
                                                    </div>
                                                @endif
                                            @else
                                                <div style="font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.04em;color:#64748B;margin-bottom:4px;">
                                                    Origen de tu suscripción
                                                </div>
                                                <div style="font-size:15px;font-weight:700;line-height:1.4;color:{{ $accent }};">
                                                    Te suscribiste desde: {{ $sourceLabel }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- Botón CTA principal --}}
                            @if (filled($template->cta_label) && filled($template->cta_url))
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 26px 0;">
                                    <tr>
                                        <td align="center" style="border-radius:999px;background-color:{{ $primary }};">
                                            <a href="{{ $template->cta_url }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:999px;">
                                                {{ $template->cta_label }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- Artículos recomendados --}}
                            @if ($template->show_recommended_articles && $recommendedArticles->isNotEmpty())
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:4px 0 8px 0;border-top:1px solid #E2E8F0;padding-top:20px;">
                                    <tr>
                                        <td style="padding-bottom:10px;">
                                            <div style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:0.05em;color:{{ $accent }};">
                                                Lecturas recomendadas para ti
                                            </div>
                                        </td>
                                    </tr>
                                    @foreach ($recommendedArticles as $item)
                                        <tr>
                                            <td style="padding:8px 0;border-bottom:1px solid #F1F5F9;">
                                                @if (! empty($item['category']))
                                                    <div style="font-size:11px;font-weight:600;color:{{ $primary }};margin-bottom:2px;">
                                                        {{ $item['category'] }}
                                                    </div>
                                                @endif
                                                <a href="{{ $item['url'] }}" style="font-size:14px;font-weight:600;line-height:1.4;color:#0F172A;text-decoration:none;">
                                                    {{ $item['title'] }} &rarr;
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif
                        </td>
                    </tr>

                    {{-- Pie de correo y enlace de baja --}}
                    <tr>
                        <td style="background-color:#F8FAFC;border-top:1px solid #E2E8F0;padding:20px 28px;text-align:center;">
                            @if (filled($template->footer_text))
                                <p style="margin:0 0 12px 0;font-size:12px;line-height:1.6;color:#64748B;">
                                    {!! nl2br(e($template->footer_text)) !!}
                                </p>
                            @endif
                            <p style="margin:0;font-size:12px;line-height:1.6;color:#64748B;">
                                Correo registrado: <strong style="color:#334155;">{{ $subscriber->email }}</strong>
                                &nbsp;&middot;&nbsp;
                                <a href="{{ $unsubscribeUrl }}" style="color:{{ $primary }};text-decoration:underline;font-weight:600;">
                                    Darse de baja del boletín
                                </a>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
