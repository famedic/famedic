<?php

namespace App\Mail;

use App\Models\BlogArticle;
use App\Models\NewsletterEmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\NewsletterEmailTemplateResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Correo de bienvenida del boletín de Educación en Salud.
 *
 * Resuelve automáticamente la plantilla de temporada vigente (o la base),
 * incluye el origen exacto de la suscripción (pantalla o artículo) y agrega
 * cabeceras RFC 8058 + enlace firmado para darse de baja.
 */
class NewsletterWelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public NewsletterSubscriber $subscriber,
        public ?NewsletterEmailTemplate $template = null,
        public bool $isPreview = false,
    ) {}

    public function resolvedTemplate(): NewsletterEmailTemplate
    {
        if ($this->template instanceof NewsletterEmailTemplate) {
            return $this->template;
        }

        return $this->template = app(NewsletterEmailTemplateResolver::class)->resolveForDate();
    }

    public function envelope(): Envelope
    {
        $template = $this->resolvedTemplate();

        return new Envelope(
            subject: $template->subject ?: NewsletterEmailTemplateResolver::defaultAttributes()['subject'],
        );
    }

    public function headers(): Headers
    {
        if ($this->isPreview || ! $this->subscriber->exists) {
            return new Headers();
        }

        $oneClickUrl = URL::signedRoute('blog.newsletter.unsubscribe.confirm', [
            'subscriber' => $this->subscriber->id,
        ]);

        return new Headers(
            text: [
                'List-Unsubscribe' => '<'.$oneClickUrl.'>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        );
    }

    public function content(): Content
    {
        $template = $this->resolvedTemplate();
        $mediaService = app(BlogMediaService::class);

        $bannerMedia = $template->relationLoaded('bannerMedia')
            ? $template->bannerMedia
            : ($template->banner_media_id ? $template->bannerMedia()->first() : null);

        $rawBannerUrl = $mediaService->url($bannerMedia, 'hero', allowPrivate: $this->isPreview);
        $bannerUrl = $rawBannerUrl
            ? (str_starts_with($rawBannerUrl, '/') ? url($rawBannerUrl) : $rawBannerUrl)
            : null;

        $contentMedia = $template->relationLoaded('contentMedia')
            ? $template->contentMedia
            : ($template->content_media_id ? $template->contentMedia()->first() : null);

        $rawContentUrl = $mediaService->url($contentMedia, 'content', allowPrivate: $this->isPreview);
        $contentImageUrl = $rawContentUrl
            ? (str_starts_with($rawContentUrl, '/') ? url($rawContentUrl) : $rawContentUrl)
            : null;
        $contentImageCaption = filled($template->content_image_caption) ? trim($template->content_image_caption) : null;

        // Logo oficial de Famedic (PNG; Gmail/Outlook no muestran SVG).
        // En envíos reales se usa el host público configurado para correos; en la
        // vista previa del admin, el host actual para que cargue en local.
        $logoBase = $this->isPreview
            ? rtrim(url('/'), '/')
            : rtrim((string) config('famedic.email_public_url', url('/')), '/');
        $logoUrl = $logoBase.'/images/logo.png';

        $sourceArticle = $this->resolveSourceArticle();
        $sourceLabel = NewsletterSubscriber::SOURCES[$this->subscriber->source]
            ?? NewsletterSubscriber::SOURCES['health_education'];

        $recommendedArticles = $template->show_recommended_articles
            ? $this->resolveRecommendedArticles($sourceArticle)
            : collect();

        $unsubscribeUrl = (! $this->isPreview && $this->subscriber->exists)
            ? URL::signedRoute('blog.newsletter.unsubscribe.show', ['subscriber' => $this->subscriber->id])
            : '#';

        return new Content(
            view: 'emails.health-education.newsletter-welcome',
            with: [
                'template' => $template,
                'subscriber' => $this->subscriber,
                'bannerUrl' => $bannerUrl,
                'contentImageUrl' => $contentImageUrl,
                'contentImageCaption' => $contentImageCaption,
                'logoUrl' => $logoUrl,
                'sourceLabel' => $sourceLabel,
                'sourceArticle' => $sourceArticle,
                'recommendedArticles' => $recommendedArticles,
                'unsubscribeUrl' => $unsubscribeUrl,
                'homeUrl' => route('blog.index'),
                'isPreview' => $this->isPreview,
            ],
        );
    }

    private function resolveSourceArticle(): ?BlogArticle
    {
        if ($this->subscriber->relationLoaded('article')) {
            return $this->subscriber->article;
        }

        if (! $this->subscriber->blog_article_id) {
            return null;
        }

        return $this->subscriber->article()->with('category')->first();
    }

    /**
     * @return Collection<int, array{title: string, category: ?string, url: string}>
     */
    private function resolveRecommendedArticles(?BlogArticle $exclude): Collection
    {
        return BlogArticle::query()
            ->publiclyVisible()
            ->with('category')
            ->when($exclude && $exclude->exists, fn ($q) => $q->whereKeyNot($exclude->id))
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (BlogArticle $article) => [
                'title' => $article->title,
                'category' => $article->category?->name,
                'url' => route('blog.show', $article->slug),
            ]);
    }
}
