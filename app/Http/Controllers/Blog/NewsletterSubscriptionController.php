<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterWelcomeMail;
use App\Models\BlogArticle;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\NewsletterViewer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Formulario de boletín de Educación en Salud.
 *
 * - Visitantes: piden nombre y correo electrónico.
 * - Usuarios con sesión: suscripción en 1 clic con el nombre y correo de su cuenta,
 *   vinculando user_id. Si ya existía un registro con su correo, lo vincula.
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

        $user = $request->user();

        if ($user) {
            // 1 clic: no se piden nombre ni correo; se toman de la cuenta.
            $data = $request->validateWithBag('newsletter', [
                'source' => ['nullable', 'string', 'in:'.implode(',', array_keys(NewsletterSubscriber::SOURCES))],
                'article_id' => ['nullable', 'integer'],
            ]);

            $email = Str::lower(trim((string) $user->email));
            $name = NewsletterViewer::displayName($user);

            if ($email === '') {
                return back()->withErrors(['email' => 'Tu cuenta no tiene un correo electrónico registrado.'], 'newsletter');
            }
        } else {
            $data = $request->validateWithBag('newsletter', [
                'email' => ['required', 'string', 'email:rfc', 'max:255'],
                'name' => ['required', 'string', 'max:120'],
                'source' => ['nullable', 'string', 'in:'.implode(',', array_keys(NewsletterSubscriber::SOURCES))],
                'article_id' => ['nullable', 'integer'],
            ], [
                'email.required' => 'Escribe tu correo electrónico.',
                'email.email' => 'Escribe un correo electrónico válido.',
                'email.max' => 'El correo electrónico es demasiado largo.',
                'name.required' => 'Escribe tu nombre.',
                'name.max' => 'El nombre es demasiado largo.',
            ]);

            $email = Str::lower(trim($data['email']));
            $name = filled($data['name'] ?? null) ? trim($data['name']) : null;
        }

        $articleId = isset($data['article_id']) && BlogArticle::query()->whereKey($data['article_id'])->exists()
            ? (int) $data['article_id']
            : null;

        $subscriber = null;

        if ($user) {
            // Si la cuenta ya estaba vinculada con otro correo, se respeta ese registro.
            $subscriber = NewsletterSubscriber::query()->where('user_id', $user->id)->first();
        }

        $subscriber ??= NewsletterSubscriber::query()->firstOrNew(['email' => $email]);
        $alreadyActive = $subscriber->exists && $subscriber->isActive();

        if (! $alreadyActive) {
            $subscriber->fill([
                'name' => filled($name) ? $name : $subscriber->name,
                'source' => $data['source'] ?? ($articleId ? 'health_education_article' : 'health_education'),
                'source_url' => Str::limit((string) url()->previous(), 495, ''),
                'blog_article_id' => $articleId,
                'status' => NewsletterSubscriber::STATUS_ACTIVE,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 495, ''),
                'subscribed_at' => now(),
                'unsubscribed_at' => null,
            ]);

            if ($user && ($subscriber->user_id === null || (int) $subscriber->user_id === (int) $user->id)) {
                $subscriber->user_id = $user->id;
            }

            $subscriber->save();

            try {
                Mail::to($subscriber->email)->queue(new NewsletterWelcomeMail($subscriber));
            } catch (Throwable $exception) {
                Log::warning('blog.newsletter.welcome_mail_queue_failed', [
                    'subscriber_id' => $subscriber->id,
                    'email' => $subscriber->email,
                    'error' => $exception->getMessage(),
                ]);
            }
        } elseif ($user) {
            // Ya activo: sólo vincula la cuenta y completa el nombre si faltaba (sin reenviar bienvenida).
            $changes = [];

            if ($subscriber->user_id === null) {
                $changes['user_id'] = $user->id;
            }

            if (blank($subscriber->name) && filled($name)) {
                $changes['name'] = $name;
            }

            if ($changes !== []) {
                $subscriber->forceFill($changes)->save();
            }
        }

        if ($alreadyActive) {
            $message = $user
                ? 'Ya estabas suscrito al boletín: seguirás recibiendo nuestros consejos de salud.'
                : 'Ya estabas suscrito: seguirás recibiendo nuestros consejos de salud.';
        } else {
            $message = $user
                ? '¡Listo! Te suscribiste al boletín de Educación en Salud. Te enviamos un correo de bienvenida.'
                : '¡Gracias! Te suscribiste al boletín de Educación en Salud. Te enviamos un correo de bienvenida.';
        }

        return back()
            ->with('newsletter', ['status' => 'success', 'message' => $message])
            ->flashMessage($message);
    }
}
