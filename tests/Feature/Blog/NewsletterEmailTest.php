<?php

use App\Mail\NewsletterWelcomeMail;
use App\Models\BlogMedia;
use App\Models\NewsletterEmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\NewsletterEmailTemplateResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutVite();
});

it('queues a welcome email with home source context on new signup and does not duplicate when already active', function () {
    Mail::fake();

    $this->post(route('blog.newsletter.subscribe'), [
        'name' => 'Lector de prueba', 'email' => 'lector@example.com',
        'source' => 'health_education_home',
    ])->assertRedirect();

    $subscriber = NewsletterSubscriber::query()->where('email', 'lector@example.com')->firstOrFail();

    Mail::assertQueued(NewsletterWelcomeMail::class, 1);
    Mail::assertQueued(NewsletterWelcomeMail::class, function (NewsletterWelcomeMail $mail) use ($subscriber) {
        $html = $mail->render();
        $headers = $mail->headers()->text;

        return $mail->hasTo('lector@example.com')
            && str_contains($html, 'Home de Educación en Salud')
            && str_contains($html, 'Darse de baja del boletín')
            && str_contains($html, '/educacion-en-salud/boletin/baja/'.$subscriber->id)
            && isset($headers['List-Unsubscribe'], $headers['List-Unsubscribe-Post'])
            && $headers['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
    });

    // Re-enviar correo estando activo no vuelve a encolar correo de bienvenida.
    $this->post(route('blog.newsletter.subscribe'), [
        'name' => 'Lector de prueba', 'email' => 'lector@example.com',
        'source' => 'health_education_home',
    ])->assertRedirect();

    Mail::assertQueued(NewsletterWelcomeMail::class, 1);
});

it('includes the exact article title and link when subscribed from an article and re-sends on reactivation', function () {
    Mail::fake();

    $article = blogPublishedArticle([
        'title' => 'Guía completa de chequeo anual',
        'slug' => 'guia-completa-de-chequeo-anual',
    ]);

    $this->post(route('blog.newsletter.subscribe'), [
        'name' => 'Lector de prueba', 'email' => 'paciente@example.com',
        'source' => 'health_education_article',
        'article_id' => $article->id,
    ])->assertRedirect();

    Mail::assertQueued(NewsletterWelcomeMail::class, function (NewsletterWelcomeMail $mail) use ($article) {
        $html = $mail->render();

        return str_contains($html, 'Te suscribiste desde el artículo')
            && str_contains($html, $article->title)
            && str_contains($html, route('blog.show', $article->slug));
    });

    // Si se da de baja y vuelve a suscribirse, sí se envía bienvenida otra vez.
    NewsletterSubscriber::query()
        ->where('email', 'paciente@example.com')
        ->update(['status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED, 'unsubscribed_at' => now()]);

    $this->post(route('blog.newsletter.subscribe'), [
        'name' => 'Lector de prueba', 'email' => 'paciente@example.com',
        'source' => 'health_education_article',
        'article_id' => $article->id,
    ])->assertRedirect();

    Mail::assertQueued(NewsletterWelcomeMail::class, 2);
});

it('handles signed unsubscribe confirmation, RFC 8058 one-click POST, invalid signatures, and resubscribe', function () {
    $subscriber = NewsletterSubscriber::query()->create([
        'email' => 'baja@example.com',
        'source' => 'health_education_home',
        'status' => NewsletterSubscriber::STATUS_ACTIVE,
        'subscribed_at' => now(),
    ]);

    // Sin firma -> 403.
    $this->get('/educacion-en-salud/boletin/baja/'.$subscriber->id)->assertForbidden();
    $this->post('/educacion-en-salud/boletin/baja/'.$subscriber->id)->assertForbidden();

    // GET firmado muestra página de confirmación sin dar de baja todavía.
    $showUrl = URL::signedRoute('blog.newsletter.unsubscribe.show', ['subscriber' => $subscriber->id]);
    $this->get($showUrl)->assertOk();
    expect($subscriber->fresh()->isActive())->toBeTrue();

    // POST firmado normal confirma la baja.
    $confirmUrl = URL::signedRoute('blog.newsletter.unsubscribe.confirm', ['subscriber' => $subscriber->id]);
    $this->post($confirmUrl)->assertRedirect();
    expect($subscriber->fresh()->status)->toBe(NewsletterSubscriber::STATUS_UNSUBSCRIBED);
    expect($subscriber->fresh()->unsubscribed_at)->not->toBeNull();

    // POST firmado para reactivar.
    $resubUrl = URL::signedRoute('blog.newsletter.resubscribe', ['subscriber' => $subscriber->id]);
    $this->post($resubUrl)->assertRedirect();
    expect($subscriber->fresh()->isActive())->toBeTrue();
    expect($subscriber->fresh()->unsubscribed_at)->toBeNull();

    // RFC 8058 One-Click POST (sin Inertia ni CSRF) devuelve 204 y da de baja.
    $this->post($confirmUrl, ['List-Unsubscribe' => 'One-Click'])
        ->assertNoContent();
    expect($subscriber->fresh()->status)->toBe(NewsletterSubscriber::STATUS_UNSUBSCRIBED);
});

it('resolves seasonal templates by date window, priority, default fallback, and built-in fallback', function () {
    $resolver = app(NewsletterEmailTemplateResolver::class);
    $now = Carbon::parse('2026-12-20 12:00:00');

    // 1. Tabla vacía -> respaldo en memoria.
    $builtIn = $resolver->resolveForDate($now);
    expect($builtIn->exists)->toBeFalse();
    expect($resolver->currentEffectiveId($now))->toBeNull();

    $baseAttrs = NewsletterEmailTemplateResolver::defaultAttributes();

    // 2. Plantilla base en BD.
    $default = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Base',
        'is_default' => true,
        'is_active' => true,
    ]);
    expect($resolver->resolveForDate($now)->id)->toBe($default->id);
    expect($resolver->statusFor($default, $now))->toBe(NewsletterEmailTemplateResolver::STATUS_DEFAULT);

    // 3. Plantillas vencida, futura e inactiva NO ganan a la base.
    $expired = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Otoño vencida',
        'is_default' => false,
        'is_active' => true,
        'starts_at' => '2026-10-01 00:00:00',
        'ends_at' => '2026-11-30 23:59:59',
    ]);
    $scheduled = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Año Nuevo programada',
        'is_default' => false,
        'is_active' => true,
        'starts_at' => '2027-01-01 00:00:00',
        'ends_at' => '2027-01-15 23:59:59',
    ]);
    $inactive = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Navidad inactiva',
        'is_default' => false,
        'is_active' => false,
        'starts_at' => '2026-12-01 00:00:00',
        'ends_at' => '2026-12-31 23:59:59',
    ]);

    expect($resolver->statusFor($expired, $now))->toBe(NewsletterEmailTemplateResolver::STATUS_EXPIRED);
    expect($resolver->statusFor($scheduled, $now))->toBe(NewsletterEmailTemplateResolver::STATUS_SCHEDULED);
    expect($resolver->statusFor($inactive, $now))->toBe(NewsletterEmailTemplateResolver::STATUS_INACTIVE);
    expect($resolver->resolveForDate($now)->id)->toBe($default->id);

    // 4. Plantilla de temporada activa vence a la base; mayor prioridad desempata.
    $winterLow = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Invierno general',
        'is_default' => false,
        'is_active' => true,
        'priority' => 1,
        'starts_at' => '2026-12-01 00:00:00',
        'ends_at' => '2026-12-31 23:59:59',
    ]);
    expect($resolver->statusFor($winterLow, $now))->toBe(NewsletterEmailTemplateResolver::STATUS_ACTIVE_NOW);
    expect($resolver->resolveForDate($now)->id)->toBe($winterLow->id);

    $winterHigh = NewsletterEmailTemplate::query()->create([
        ...$baseAttrs,
        'name' => 'Especial Navidad',
        'is_default' => false,
        'is_active' => true,
        'priority' => 10,
        'starts_at' => '2026-12-15 00:00:00',
        'ends_at' => '2026-12-26 23:59:59',
    ]);
    expect($resolver->resolveForDate($now)->id)->toBe($winterHigh->id);
});

it('restricts newsletter email template management to blog.manage.all admins', function () {
    blogWriter();

    $this->get(route('admin.blog.newsletter-emails.index'))->assertForbidden();
    $this->get(route('admin.blog.newsletter-emails.create'))->assertForbidden();
    $this->post(route('admin.blog.newsletter-emails.preview'), [])->assertForbidden();
    $this->post(route('admin.blog.newsletter-emails.send-test'), ['test_email' => 'a@b.com'])->assertForbidden();
});

it('allows blog admins to CRUD, duplicate, setDefault, preview live HTML, and send test emails', function () {
    Mail::fake();
    blogAdmin();

    $article = blogPublishedArticle(['title' => 'Artículo de prueba para preview']);
    $defaults = NewsletterEmailTemplateResolver::defaultAttributes();

    // Crear plantilla base.
    $this->post(route('admin.blog.newsletter-emails.store'), [
        ...$defaults,
        'name' => 'Base Famedic',
        'is_default' => true,
        'is_active' => true,
        'subject' => 'Bienvenido base',
    ])->assertRedirect();

    $first = NewsletterEmailTemplate::query()->where('name', 'Base Famedic')->firstOrFail();
    expect($first->is_default)->toBeTrue();

    // Index y edit cargan OK.
    $this->get(route('admin.blog.newsletter-emails.index'))->assertOk();
    $this->get(route('admin.blog.newsletter-emails.edit', $first))->assertOk();

    // Duplicar crea copia inactiva y no base.
    $this->post(route('admin.blog.newsletter-emails.duplicate', $first))->assertRedirect();
    $copy = NewsletterEmailTemplate::query()->whereKeyNot($first->id)->firstOrFail();
    expect($copy->is_default)->toBeFalse();
    expect($copy->is_active)->toBeFalse();

    // Toggle activa la copia.
    $this->patch(route('admin.blog.newsletter-emails.toggle', $copy))->assertRedirect();
    expect($copy->fresh()->is_active)->toBeTrue();

    // Marcar copia como base desmarca la anterior.
    $this->post(route('admin.blog.newsletter-emails.default', $copy))->assertRedirect();
    expect($copy->fresh()->is_default)->toBeTrue();
    expect($first->fresh()->is_default)->toBeFalse();

    // Actualizar plantilla.
    $this->put(route('admin.blog.newsletter-emails.update', $first), [
        ...$defaults,
        'name' => 'Navidad 2026',
        'is_default' => false,
        'is_active' => true,
        'theme_preset' => 'winter',
        'primary_color' => '#B91C1C',
        'accent_color' => '#14532D',
        'background_color' => '#FEF2F2',
        'subject' => 'Felices fiestas desde Famedic',
        'greeting' => '¡Felices fiestas!',
    ])->assertRedirect();
    expect($first->fresh()->name)->toBe('Navidad 2026');

    // Preview en vivo (contexto home y contexto article).
    $homePreview = $this->postJson(route('admin.blog.newsletter-emails.preview'), [
        'subject' => 'Asunto en vivo',
        'greeting' => 'Hola desde el preview',
        'context' => 'home',
    ])->assertOk();
    expect($homePreview->json('subject'))->toBe('Asunto en vivo');
    expect($homePreview->json('html'))->toContain('Hola desde el preview');
    expect($homePreview->json('html'))->toContain('Home de Educación en Salud');

    $articlePreview = $this->postJson(route('admin.blog.newsletter-emails.preview'), [
        'subject' => 'Asunto artículo',
        'greeting' => 'Hola lector',
        'context' => 'article',
    ])->assertOk();
    expect($articlePreview->json('html'))->toContain($article->title);

    // Envío de correo de prueba síncrono.
    $this->postJson(route('admin.blog.newsletter-emails.send-test'), [
        'test_email' => 'pruebas@famedic.com.mx',
        'context' => 'article',
        'subject' => 'Prueba de Navidad',
        'greeting' => 'Saludo de prueba',
    ])->assertOk()->assertJson(['ok' => true]);

    Mail::assertSent(NewsletterWelcomeMail::class, function (NewsletterWelcomeMail $mail) {
        return $mail->hasTo('pruebas@famedic.com.mx')
            && $mail->envelope()->subject === 'Prueba de Navidad';
    });

    // Eliminar plantilla.
    $this->delete(route('admin.blog.newsletter-emails.destroy', $first))->assertRedirect();
    expect(NewsletterEmailTemplate::query()->whereKey($first->id)->exists())->toBeFalse();
});


it('renders the Famedic logo in the welcome email header', function () {
    $subscriber = new NewsletterSubscriber([
        'email' => 'logo@famedic.com.mx',
        'source' => 'health_education_home',
        'status' => NewsletterSubscriber::STATUS_ACTIVE,
    ]);
    $subscriber->setRelation('article', null);

    $html = (new NewsletterWelcomeMail($subscriber, new NewsletterEmailTemplate(NewsletterEmailTemplateResolver::defaultAttributes())))->render();

    expect($html)->toContain('/images/logo.png')
        ->toContain('alt="Famedic"')
        ->toContain('height="32"');
    expect($html)->toMatch('#src="https?://[^"]+/images/logo\.png"#');
});

it('saves the content image and caption, promotes it to public media, and renders it in preview and email', function () {
    blogFakeCloudinary();
    $admin = blogAdmin();
    $media = blogReadyMedia($admin);

    $defaults = NewsletterEmailTemplateResolver::defaultAttributes();

    $this->post(route('admin.blog.newsletter-emails.store'), [
        ...$defaults,
        'name' => 'Plantilla con imagen',
        'is_default' => true,
        'content_media_id' => $media->id,
        'content_image_caption' => 'Chequeo anual en Famedic',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $template = NewsletterEmailTemplate::query()->where('name', 'Plantilla con imagen')->firstOrFail();
    expect($template->content_media_id)->toBe($media->id)
        ->and($template->content_image_caption)->toBe('Chequeo anual en Famedic');

    $media->refresh();
    expect($media->delivery_type)->toBe(BlogMedia::DELIVERY_PUBLIC)
        ->and($media->unreferenced_since)->toBeNull()
        ->and($media->isReferenced())->toBeTrue();

    $this->get(route('admin.blog.newsletter-emails.edit', $template))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('template.content_media_id', $media->id)
            ->where('template.content_image_caption', 'Chequeo anual en Famedic')
            ->where('template.content_media.id', $media->id));

    // Vista previa en vivo con la imagen sin guardar todavía.
    $preview = $this->postJson(route('admin.blog.newsletter-emails.preview'), [
        ...$defaults,
        'content_media_id' => $media->id,
        'content_image_caption' => 'Pie desde preview',
        'context' => 'home',
    ])->assertOk();
    expect($preview->json('html'))->toContain($media->public_id)
        ->toContain('Pie desde preview')
        ->toContain('/images/logo.png');

    // Correo real usando la plantilla guardada.
    $subscriber = new NewsletterSubscriber([
        'email' => 'imagen@famedic.com.mx',
        'source' => 'health_education_home',
        'status' => NewsletterSubscriber::STATUS_ACTIVE,
    ]);
    $subscriber->setRelation('article', null);
    $html = (new NewsletterWelcomeMail($subscriber, $template->fresh()))->render();
    expect($html)->toContain($media->public_id)
        ->toContain('Chequeo anual en Famedic')
        ->toContain('max-width:520px');

    // Duplicar conserva la imagen de contenido.
    $this->post(route('admin.blog.newsletter-emails.duplicate', $template))->assertRedirect();
    $copy = NewsletterEmailTemplate::query()->whereKeyNot($template->id)->firstOrFail();
    expect($copy->content_media_id)->toBe($media->id)
        ->and($copy->content_image_caption)->toBe('Chequeo anual en Famedic');

    // Quitar la imagen la deja sin referencia.
    $this->put(route('admin.blog.newsletter-emails.update', $template), [
        ...$defaults,
        'name' => 'Plantilla con imagen',
        'is_default' => true,
        'content_media_id' => null,
        'content_image_caption' => null,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($template->fresh()->content_media_id)->toBeNull();

    $this->delete(route('admin.blog.newsletter-emails.destroy', $copy))->assertRedirect();
    expect($media->fresh()->isReferenced())->toBeFalse();
});
