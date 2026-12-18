<?php

namespace App\Services\Blog;

use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Estado del boletín para quien visita Educación en Salud.
 *
 * Permite mostrar el formulario con nombre y correo a visitantes, la
 * suscripción en 1 clic a usuarios con sesión y el estado "Ya estás suscrito".
 */
class NewsletterViewer
{
    /**
     * @return array{is_authenticated: bool, name: ?string, email: ?string, is_subscribed: bool, unsubscribe_url: ?string}
     */
    public function for(?User $user): array
    {
        if (! $user) {
            return [
                'is_authenticated' => false,
                'name' => null,
                'email' => null,
                'is_subscribed' => false,
                'unsubscribe_url' => null,
            ];
        }

        $subscriber = $this->subscriptionFor($user);
        $isSubscribed = $subscriber !== null && $subscriber->isActive();

        return [
            'is_authenticated' => true,
            'name' => self::displayName($user),
            'email' => $user->email,
            'is_subscribed' => $isSubscribed,
            'unsubscribe_url' => $isSubscribed
                ? URL::signedRoute('blog.newsletter.unsubscribe.show', ['subscriber' => $subscriber->id])
                : null,
        ];
    }

    /**
     * Suscripción del usuario: primero por cuenta vinculada y después por su correo.
     * Prefiere un registro activo si hubiera más de uno.
     */
    public function subscriptionFor(User $user): ?NewsletterSubscriber
    {
        $email = Str::lower(trim((string) $user->email));

        return NewsletterSubscriber::query()
            ->where(function ($query) use ($user, $email) {
                $query->where('user_id', $user->id);

                if ($email !== '') {
                    $query->orWhere('email', $email);
                }
            })
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [NewsletterSubscriber::STATUS_ACTIVE])
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])
            ->first();
    }

    /** Nombre completo del usuario (nombre + apellidos) con respaldo seguro. */
    public static function displayName(User $user): ?string
    {
        $fullName = trim((string) $user->full_name);

        if ($fullName === '') {
            $fullName = trim((string) $user->name);
        }

        return $fullName !== '' ? Str::limit($fullName, 120, '') : null;
    }
}
