<?php

namespace App\Services\Blog;

use App\Models\NewsletterEmailTemplate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Resuelve qué plantilla de correo del boletín está vigente en una fecha dada.
 *
 * Orden de precedencia:
 *  1. Plantilla de temporada activa (is_active = true, is_default = false) cuya
 *     ventana [starts_at, ends_at] incluye el instante solicitado, ordenada por
 *     priority DESC, starts_at DESC, id DESC.
 *  2. Plantilla marcada como base (is_default = true).
 *  3. Plantilla predeterminada en memoria (si todavía no hay registros en BD).
 */
class NewsletterEmailTemplateResolver
{
    public const STATUS_ACTIVE_NOW = 'active_now';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DEFAULT = 'default';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_LABELS = [
        self::STATUS_ACTIVE_NOW => 'Activa ahora',
        self::STATUS_SCHEDULED => 'Programada',
        self::STATUS_EXPIRED => 'Vencida',
        self::STATUS_DEFAULT => 'Plantilla base',
        self::STATUS_INACTIVE => 'Inactiva',
    ];

    /**
     * Paletas de color pensadas para clientes de correo (Gmail, Outlook, Apple Mail).
     *
     * @return array<string, array{key: string, label: string, primary_color: string, accent_color: string, background_color: string}>
     */
    public static function themePresets(): array
    {
        return [
            NewsletterEmailTemplate::PRESET_CLASSIC => [
                'key' => NewsletterEmailTemplate::PRESET_CLASSIC,
                'label' => 'Clásico Famedic',
                'primary_color' => '#1D6FE0',
                'accent_color' => '#0B2A5B',
                'background_color' => '#F4F7FB',
            ],
            NewsletterEmailTemplate::PRESET_SPRING => [
                'key' => NewsletterEmailTemplate::PRESET_SPRING,
                'label' => 'Primavera',
                'primary_color' => '#16A34A',
                'accent_color' => '#14532D',
                'background_color' => '#F0FDF4',
            ],
            NewsletterEmailTemplate::PRESET_SUMMER => [
                'key' => NewsletterEmailTemplate::PRESET_SUMMER,
                'label' => 'Verano',
                'primary_color' => '#0284C7',
                'accent_color' => '#0C4A6E',
                'background_color' => '#F0F9FF',
            ],
            NewsletterEmailTemplate::PRESET_AUTUMN => [
                'key' => NewsletterEmailTemplate::PRESET_AUTUMN,
                'label' => 'Otoño',
                'primary_color' => '#D97706',
                'accent_color' => '#78350F',
                'background_color' => '#FFFBEB',
            ],
            NewsletterEmailTemplate::PRESET_WINTER => [
                'key' => NewsletterEmailTemplate::PRESET_WINTER,
                'label' => 'Invierno / Navidad',
                'primary_color' => '#B91C1C',
                'accent_color' => '#14532D',
                'background_color' => '#FEF2F2',
            ],
            NewsletterEmailTemplate::PRESET_CUSTOM => [
                'key' => NewsletterEmailTemplate::PRESET_CUSTOM,
                'label' => 'Personalizado',
                'primary_color' => '#1D6FE0',
                'accent_color' => '#0B2A5B',
                'background_color' => '#F4F7FB',
            ],
        ];
    }

    /**
     * Valores base en español para crear nuevas plantillas o como respaldo en memoria.
     *
     * @return array<string, mixed>
     */
    public static function defaultAttributes(): array
    {
        return [
            'name' => 'Bienvenida base — Educación en Salud',
            'is_default' => true,
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
            'priority' => 0,
            'subject' => '¡Bienvenido al boletín de Educación en Salud de Famedic!',
            'preheader' => 'Gracias por suscribirte. Recibirás consejos prácticos y artículos revisados por especialistas.',
            'theme_preset' => NewsletterEmailTemplate::PRESET_CLASSIC,
            'primary_color' => '#1D6FE0',
            'accent_color' => '#0B2A5B',
            'background_color' => '#F4F7FB',
            'banner_media_id' => null,
            'content_media_id' => null,
            'content_image_caption' => null,
            'eyebrow_text' => 'EDUCACIÓN EN SALUD · FAMEDIC',
            'greeting' => '¡Gracias por suscribirte!',
            'intro_text' => 'Nos da mucho gusto tenerte en nuestra comunidad de Educación en Salud. Aquí recibirás guías claras, consejos de prevención y artículos pensados para ayudarte a cuidar tu bienestar y el de tu familia.',
            'body_text' => 'Cada envío reúne recomendaciones prácticas sobre chequeos preventivos, nutrición, salud familiar y temas relevantes de temporada, sin saturar tu bandeja.',
            'show_source_context' => true,
            'show_recommended_articles' => true,
            'cta_label' => 'Explorar Educación en Salud',
            'cta_url' => route('blog.index'),
            'footer_text' => 'Recibes este correo porque te registraste en el boletín de Educación en Salud de Famedic. Si ya no deseas recibir nuestros correos, puedes darte de baja en cualquier momento.',
        ];
    }

    public function builtInDefault(): NewsletterEmailTemplate
    {
        return new NewsletterEmailTemplate(self::defaultAttributes());
    }

    public function resolveForDate(?CarbonInterface $at = null): NewsletterEmailTemplate
    {
        $now = $at ? Carbon::instance($at) : now();

        $seasonal = NewsletterEmailTemplate::query()
            ->with(['bannerMedia', 'contentMedia'])
            ->where('is_active', true)
            ->where('is_default', false)
            ->where(function ($query) use ($now) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderByDesc('priority')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();

        if ($seasonal) {
            return $seasonal;
        }

        $default = NewsletterEmailTemplate::query()
            ->with(['bannerMedia', 'contentMedia'])
            ->where('is_default', true)
            ->orderByDesc('id')
            ->first();

        return $default ?? $this->builtInDefault();
    }

    public function currentEffectiveId(?CarbonInterface $at = null): ?int
    {
        $resolved = $this->resolveForDate($at);

        return $resolved->exists ? (int) $resolved->id : null;
    }

    public function statusFor(NewsletterEmailTemplate $template, ?CarbonInterface $at = null): string
    {
        $now = $at ? Carbon::instance($at) : now();

        if ($template->is_default) {
            return self::STATUS_DEFAULT;
        }

        if (! $template->is_active) {
            return self::STATUS_INACTIVE;
        }

        if ($template->starts_at && $template->starts_at->gt($now)) {
            return self::STATUS_SCHEDULED;
        }

        if ($template->ends_at && $template->ends_at->lt($now)) {
            return self::STATUS_EXPIRED;
        }

        return self::STATUS_ACTIVE_NOW;
    }
}
