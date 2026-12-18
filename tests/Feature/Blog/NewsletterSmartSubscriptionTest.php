<?php

use App\Mail\NewsletterWelcomeMail;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
    $this->withoutVite();
});

it('lets a logged-in user subscribe in one click without sending email or name', function () {
    Mail::fake();

    $user = User::factory()->create([
        'name' => 'Eulalio',
        'paternal_lastname' => 'Medina',
        'maternal_lastname' => null,
        'email' => 'Eulalio@Example.com',
    ]);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('newsletterViewer.is_authenticated', false)
            ->where('newsletterViewer.is_subscribed', false));

    $this->actingAs($user)
        ->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('newsletterViewer.is_authenticated', true)
            ->where('newsletterViewer.name', 'Eulalio Medina')
            ->where('newsletterViewer.email', 'Eulalio@Example.com')
            ->where('newsletterViewer.is_subscribed', false)
            ->where('newsletterViewer.unsubscribe_url', null));

    $this->actingAs($user)
        ->from(route('blog.index'))
        ->post(route('blog.newsletter.subscribe'), ['source' => 'health_education_home'])
        ->assertRedirect(route('blog.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('newsletter.status', 'success');

    $subscriber = NewsletterSubscriber::query()->where('email', 'eulalio@example.com')->firstOrFail();

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and($subscriber->user_id)->toBe($user->id)
        ->and($subscriber->name)->toBe('Eulalio Medina')
        ->and($subscriber->source)->toBe('health_education_home')
        ->and($subscriber->status)->toBe(NewsletterSubscriber::STATUS_ACTIVE);

    Mail::assertQueued(NewsletterWelcomeMail::class, 1);
    Mail::assertQueued(NewsletterWelcomeMail::class, fn (NewsletterWelcomeMail $mail) => str_contains($mail->render(), 'Hola, Eulalio:'));

    $article = blogPublishedArticle(['slug' => 'articulo-boletin-inteligente']);

    foreach ([route('blog.index'), route('blog.show', $article->slug), route('blog.articles')] as $url) {
        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('newsletterViewer.is_authenticated', true)
                ->where('newsletterViewer.is_subscribed', true)
                ->where('newsletterViewer.unsubscribe_url', fn ($signed) => is_string($signed)
                    && str_contains($signed, '/educacion-en-salud/boletin/baja/'.$subscriber->id)
                    && str_contains($signed, 'signature=')));
    }

    // Volver a pulsar no duplica ni reenvía la bienvenida.
    $this->actingAs($user)->post(route('blog.newsletter.subscribe'), [])->assertSessionHasNoErrors();
    expect(NewsletterSubscriber::count())->toBe(1);
    Mail::assertQueued(NewsletterWelcomeMail::class, 1);
});

it('links an existing subscriber found by email to the logged-in account without duplicating it', function () {
    Mail::fake();

    $user = User::factory()->create(['name' => 'Ana', 'paternal_lastname' => 'Ruiz', 'maternal_lastname' => null, 'email' => 'ana@example.com']);

    $existing = NewsletterSubscriber::create([
        'email' => 'ana@example.com',
        'name' => null,
        'status' => NewsletterSubscriber::STATUS_ACTIVE,
        'subscribed_at' => now()->subMonth(),
    ]);

    $this->actingAs($user)
        ->get(route('blog.index'))
        ->assertInertia(fn (Assert $page) => $page->where('newsletterViewer.is_subscribed', true));

    $this->actingAs($user)
        ->post(route('blog.newsletter.subscribe'), ['source' => 'health_education_home'])
        ->assertSessionHasNoErrors();

    $existing->refresh();

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and($existing->user_id)->toBe($user->id)
        ->and($existing->name)->toBe('Ana Ruiz')
        ->and($existing->status)->toBe(NewsletterSubscriber::STATUS_ACTIVE);

    Mail::assertNothingQueued();

    // Si estaba dado de baja, el 1 clic lo reactiva y vincula.
    $existing->forceFill(['status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED, 'unsubscribed_at' => now(), 'user_id' => null])->save();

    $this->actingAs($user)->post(route('blog.newsletter.subscribe'), [])->assertSessionHasNoErrors();

    $existing->refresh();
    expect(NewsletterSubscriber::count())->toBe(1)
        ->and($existing->user_id)->toBe($user->id)
        ->and($existing->status)->toBe(NewsletterSubscriber::STATUS_ACTIVE);
    Mail::assertQueued(NewsletterWelcomeMail::class, 1);
});

it('requires name and email from visitors and personalizes the welcome email', function () {
    Mail::fake();

    $this->post(route('blog.newsletter.subscribe'), ['email' => 'visitante@example.com'])
        ->assertSessionHasErrorsIn('newsletter', ['name']);
    expect(NewsletterSubscriber::count())->toBe(0);

    $this->post(route('blog.newsletter.subscribe'), [
        'name' => 'Carlos López',
        'email' => 'Visitante@Example.com',
        'source' => 'health_education_home',
    ])->assertSessionHasNoErrors();

    $subscriber = NewsletterSubscriber::query()->where('email', 'visitante@example.com')->firstOrFail();

    expect($subscriber->user_id)->toBeNull()
        ->and($subscriber->name)->toBe('Carlos López')
        ->and($subscriber->isRegistered())->toBeFalse();

    Mail::assertQueued(NewsletterWelcomeMail::class, function (NewsletterWelcomeMail $mail) {
        return str_contains($mail->render(), 'Hola, Carlos:');
    });
});

it('filters subscribers by type in the admin and exports the type column in csv', function () {
    blogAdmin();

    $user = User::factory()->create(['email' => 'cuenta@example.com']);

    NewsletterSubscriber::create(['email' => 'cuenta@example.com', 'name' => 'Cuenta', 'user_id' => $user->id, 'status' => 'active', 'subscribed_at' => now()]);
    NewsletterSubscriber::create(['email' => 'visita1@example.com', 'name' => 'Visita Uno', 'status' => 'active', 'subscribed_at' => now()]);
    NewsletterSubscriber::create(['email' => 'visita2@example.com', 'name' => 'Visita Dos', 'status' => 'unsubscribed', 'subscribed_at' => now(), 'unsubscribed_at' => now()]);

    $this->get(route('admin.blog.subscribers.index', ['type' => 'registered']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Subscribers/Index')
            ->has('subscribers.data', 1)
            ->where('subscribers.data.0.email', 'cuenta@example.com')
            ->where('subscribers.data.0.type', 'registered')
            ->where('subscribers.data.0.type_label', 'Usuario Famedic')
            ->where('filters.type', 'registered')
            ->where('counts.registered', 1)
            ->where('counts.visitors', 2));

    $this->get(route('admin.blog.subscribers.index', ['type' => 'visitor', 'status' => 'active']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('subscribers.data', 1)
            ->where('subscribers.data.0.email', 'visita1@example.com')
            ->where('subscribers.data.0.type_label', 'Visitante'));

    $this->get(route('admin.blog.subscribers.index', ['type' => 'visitor', 'search' => 'Dos']))
        ->assertInertia(fn (Assert $page) => $page->has('subscribers.data', 1)->where('subscribers.data.0.email', 'visita2@example.com'));

    $csv = $this->get(route('admin.blog.subscribers.export', ['type' => 'visitor']))->assertOk()->streamedContent();
    expect($csv)->toContain('Correo,Nombre,Tipo')
        ->toContain('visita1@example.com')
        ->toContain('visita2@example.com')
        ->toContain('Visitante')
        ->not->toContain('cuenta@example.com');

    $csvRegistered = $this->get(route('admin.blog.subscribers.export', ['type' => 'registered']))->assertOk()->streamedContent();
    expect($csvRegistered)->toContain('cuenta@example.com,Cuenta,"Usuario Famedic"')
        ->not->toContain('visita1@example.com');
});
