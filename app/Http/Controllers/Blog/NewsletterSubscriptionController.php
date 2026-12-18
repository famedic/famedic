<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterWelcomeMail;
use App\Models\BlogArticle;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Formulario de boletín de Educación en Salud.
 *
 * - Idempotente: suscribirse de nuevo no genera error (reactiva si estaba de baja).
 * - Anti-spam: limitador "health-education-newsletter" + campo trampa "website".
 * - Encola el correo de bienvenida con el origen exacto (pantalla o artículo).
 */
class NewsletterSubscriptionController extends Controller
{
    public const HONEYPOT = 'website';

    public function store(Request $request): RedirectResponse
    {
        // Bots: el campo oculto viene lleno. Se responde igual que un éxito.
        if (filled($request->input(self::HONEYPOT))) {
            return back()->with('newsletter', ['status' => 'success', 'message' => '¡Gracias! Te suscribiste al boletín de Educación en Salud.'])
                ->flashMessage('¡Gracias! Te suscribiste al boletín de Educación en Salud.');
        }

        $data = $request->validateWithBag('newsletter', [
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'string', 'in:'.implode(',', array_keys(NewsletterSubscriber::SOURCES))],
            'article_id' => ['nullable', 'integer'],
        ], [
            'email.required' => 'Escribe tu correo electrónico.',
            'email.email' => 'Escribe un correo electrónico válido.',
            'email.max' => 'El correo electrónico es demasiado largo.',
        ]);

        $email = Str::lower(trim($data['email']));
        $articleId = isset($data['article_id']) && BlogArticle::query()->whereKey($data['article_id'])->exists()
            ? (int) $data['article_id']
            : null;

        $subscriber = NewsletterSubscriber::query()->firstOrNew(['email' => $email]);
        $alreadyActive = $subscriber->exists && $subscriber->isActive();

        if (! $alreadyActive) {
            $subscriber->fill([
                'name' => filled($data['name'] ?? null) ? trim($data['name']) : $subscriber->name,
                'source' => $data['source'] ?? ($articleId ? 'health_education_article' : 'health_education'),
                'source_url' => Str::limit((string) url()->previous(), 495, ''),
                'blog_article_id' => $articleId,
                'status' => NewsletterSubscriber::STATUS_ACTIVE,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 495, ''),
                'subscribed_at' => now(),
                'unsubscribed_at' => null,
            ])->save();

            try {
                Mail::to($subscriber->email)->queue(new NewsletterWelcomeMail($subscriber));
            } catch (Throwable $exception) {
                Log::warning('blog.newsletter.welcome_mail_queue_failed', [
                    'subscriber_id' => $subscriber->id,
                    'email' => $subscriber->email,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $message = $alreadyActive
            ? 'Ya estabas suscrito: seguirás recibiendo nuestros consejos de salud.'
            : '¡Gracias! Te suscribiste al boletín de Educación en Salud. Te enviamos un correo de bienvenida.';

        return back()
            ->with('newsletter', ['status' => 'success', 'message' => $message])
            ->flashMessage($message);
    }
}
