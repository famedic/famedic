<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\HomePageContentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Flujo público firmado para darse de baja (y reactivar) del boletín.
 *
 * - GET muestra confirmación para evitar bajas accidentales por filtros antivirus.
 * - POST confirma la baja y también soporta RFC 8058 (List-Unsubscribe=One-Click).
 */
class NewsletterUnsubscribeController extends Controller
{
    public function show(NewsletterSubscriber $subscriber): InertiaResponse
    {
        $subscriber->loadMissing('article:id,title,slug');

        return Inertia::render('Blog/NewsletterUnsubscribe', [
            'subscriber' => [
                'email' => $subscriber->email,
                'status' => $subscriber->status,
                'is_active' => $subscriber->isActive(),
                'source_label' => NewsletterSubscriber::SOURCES[$subscriber->source]
                    ?? NewsletterSubscriber::SOURCES['health_education'],
                'article_title' => $subscriber->article?->title,
                'article_url' => $subscriber->article?->slug
                    ? route('blog.show', $subscriber->article->slug)
                    : null,
                'unsubscribed_at' => $subscriber->unsubscribed_at?->toIso8601String(),
            ],
            'confirmUrl' => URL::signedRoute('blog.newsletter.unsubscribe.confirm', ['subscriber' => $subscriber->id]),
            'resubscribeUrl' => URL::signedRoute('blog.newsletter.resubscribe', ['subscriber' => $subscriber->id]),
            'blogUrl' => route('blog.index'),
            'homeShell' => $this->homeShell(),
        ]);
    }

    public function confirm(Request $request, NewsletterSubscriber $subscriber): RedirectResponse|Response
    {
        if ($subscriber->isActive()) {
            $subscriber->forceFill([
                'status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED,
                'unsubscribed_at' => now(),
            ])->save();
        }

        // RFC 8058: clientes de correo como Gmail/Outlook envían POST con List-Unsubscribe=One-Click.
        if (
            $request->input('List-Unsubscribe') === 'One-Click'
            || (! $request->header('X-Inertia') && ($request->expectsJson() || ! $request->acceptsHtml()))
        ) {
            return response()->noContent();
        }

        return redirect()
            ->to(URL::signedRoute('blog.newsletter.unsubscribe.show', ['subscriber' => $subscriber->id]))
            ->flashMessage('Tu baja del boletín de Educación en Salud se confirmó correctamente.');
    }

    public function resubscribe(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $subscriber->forceFill([
            'status' => NewsletterSubscriber::STATUS_ACTIVE,
            'unsubscribed_at' => null,
            'subscribed_at' => now(),
        ])->save();

        return redirect()
            ->to(URL::signedRoute('blog.newsletter.unsubscribe.show', ['subscriber' => $subscriber->id]))
            ->flashMessage('¡Listo! Volviste a activar tu suscripción al boletín.');
    }

    private function homeShell(): array
    {
        $payload = app(HomePageContentService::class)->getPublicPayload();

        return [
            'header' => $payload['sections']['header']['content'] ?? [],
            'footer' => $payload['sections']['footer']['content'] ?? [],
        ];
    }
}
