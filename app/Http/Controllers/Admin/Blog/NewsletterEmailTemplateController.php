<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterWelcomeMail;
use App\Models\BlogArticle;
use App\Models\BlogMedia;
use App\Models\NewsletterEmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\BlogContentValidator;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\NewsletterEmailTemplateResolver;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin: Plantillas de correo del boletín por temporada, vista previa en vivo y envío de prueba.
 */
class NewsletterEmailTemplateController extends Controller
{
    public function __construct(
        private readonly NewsletterEmailTemplateResolver $resolver,
        private readonly BlogMediaService $media,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeAccess($request);

        $now = now();
        $effectiveId = $this->resolver->currentEffectiveId($now);

        $templates = NewsletterEmailTemplate::query()
            ->with('bannerMedia')
            ->orderByDesc('is_default')
            ->orderByDesc('is_active')
            ->orderByDesc('priority')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (NewsletterEmailTemplate $template) use ($now, $effectiveId) {
                $status = $this->resolver->statusFor($template, $now);

                return [
                    'id' => $template->id,
                    'name' => $template->name,
                    'subject' => $template->subject,
                    'is_default' => $template->is_default,
                    'is_active' => $template->is_active,
                    'is_effective' => $effectiveId === $template->id,
                    'status' => $status,
                    'status_label' => NewsletterEmailTemplateResolver::STATUS_LABELS[$status] ?? $status,
                    'priority' => $template->priority,
                    'starts_at' => $template->starts_at?->toIso8601String(),
                    'ends_at' => $template->ends_at?->toIso8601String(),
                    'theme_preset' => $template->theme_preset,
                    'theme_label' => NewsletterEmailTemplateResolver::themePresets()[$template->theme_preset]['label'] ?? 'Personalizado',
                    'primary_color' => $template->primary_color,
                    'accent_color' => $template->accent_color,
                    'background_color' => $template->background_color,
                    'banner_url' => $this->media->url($template->bannerMedia, 'thumb', allowPrivate: true),
                    'updated_at' => $template->updated_at?->toIso8601String(),
                ];
            })
            ->all();

        return Inertia::render('Admin/Blog/NewsletterEmails/Index', [
            'templates' => $templates,
            'effectiveId' => $effectiveId,
            'usingBuiltInDefault' => $effectiveId === null,
            'capabilities' => ['manageAll' => true],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeAccess($request);

        $hasAnyDefault = NewsletterEmailTemplate::query()->where('is_default', true)->exists();
        $defaults = NewsletterEmailTemplateResolver::defaultAttributes();
        $defaults['is_default'] = ! $hasAnyDefault;
        $defaults['name'] = $hasAnyDefault ? 'Nueva plantilla de temporada' : $defaults['name'];

        return Inertia::render('Admin/Blog/NewsletterEmails/Edit', [
            'template' => [
                ...$defaults,
                'id' => null,
                'starts_at' => '',
                'ends_at' => '',
                'banner_media' => null,
                'content_media_id' => null,
                'content_media' => null,
                'content_image_caption' => '',
            ],
            'themePresets' => array_values(NewsletterEmailTemplateResolver::themePresets()),
            'mediaConfig' => $this->media->editorConfig(),
            'defaultTestEmail' => (string) ($request->user()?->email ?? ''),
            'capabilities' => ['manageAll' => true],
        ]);
    }

    public function store(Request $request, BlogContentValidator $validator): RedirectResponse
    {
        $this->authorizeAccess($request);

        $data = $this->validateTemplate($request);
        $bannerId = $validator->assertUsableMedia(
            $data['banner_media_id'] ?? null,
            'image',
            $request->user(),
            [],
            'banner_media_id',
        );
        $contentId = $validator->assertUsableMedia(
            $data['content_media_id'] ?? null,
            'image',
            $request->user(),
            [],
            'content_media_id',
        );

        $template = DB::transaction(function () use ($data, $bannerId, $contentId) {
            if (! empty($data['is_default'])) {
                NewsletterEmailTemplate::query()->where('is_default', true)->update(['is_default' => false]);
            }

            return NewsletterEmailTemplate::query()->create([
                ...$data,
                'banner_media_id' => $bannerId,
                'content_media_id' => $contentId,
            ]);
        });

        $mediaIds = array_filter([$bannerId, $contentId]);
        if ($mediaIds !== []) {
            $this->media->syncMedia($mediaIds);
        }

        return redirect()
            ->route('admin.blog.newsletter-emails.edit', $template)
            ->flashMessage('Plantilla de correo creada.');
    }

    public function edit(Request $request, NewsletterEmailTemplate $template): Response
    {
        $this->authorizeAccess($request);
        $template->loadMissing(['bannerMedia', 'contentMedia']);

        return Inertia::render('Admin/Blog/NewsletterEmails/Edit', [
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'is_default' => $template->is_default,
                'is_active' => $template->is_active,
                'starts_at' => $template->starts_at?->format('Y-m-d\TH:i') ?? '',
                'ends_at' => $template->ends_at?->format('Y-m-d\TH:i') ?? '',
                'priority' => $template->priority,
                'subject' => $template->subject,
                'preheader' => $template->preheader ?? '',
                'theme_preset' => $template->theme_preset,
                'primary_color' => $template->primary_color,
                'accent_color' => $template->accent_color,
                'background_color' => $template->background_color,
                'banner_media_id' => $template->banner_media_id,
                'banner_media' => $this->media->presentForEditor($template->bannerMedia),
                'content_media_id' => $template->content_media_id,
                'content_media' => $this->media->presentForEditor($template->contentMedia),
                'content_image_caption' => $template->content_image_caption ?? '',
                'eyebrow_text' => $template->eyebrow_text ?? '',
                'greeting' => $template->greeting,
                'intro_text' => $template->intro_text ?? '',
                'body_text' => $template->body_text ?? '',
                'show_source_context' => $template->show_source_context,
                'show_recommended_articles' => $template->show_recommended_articles,
                'cta_label' => $template->cta_label ?? '',
                'cta_url' => $template->cta_url ?? '',
                'footer_text' => $template->footer_text ?? '',
            ],
            'themePresets' => array_values(NewsletterEmailTemplateResolver::themePresets()),
            'mediaConfig' => $this->media->editorConfig(),
            'defaultTestEmail' => (string) ($request->user()?->email ?? ''),
            'capabilities' => ['manageAll' => true],
        ]);
    }

    public function update(Request $request, NewsletterEmailTemplate $template, BlogContentValidator $validator): RedirectResponse
    {
        $this->authorizeAccess($request);

        $data = $this->validateTemplate($request);
        $bannerId = $validator->assertUsableMedia(
            $data['banner_media_id'] ?? null,
            'image',
            $request->user(),
            array_filter([$template->banner_media_id]),
            'banner_media_id',
        );
        $contentId = $validator->assertUsableMedia(
            $data['content_media_id'] ?? null,
            'image',
            $request->user(),
            array_filter([$template->content_media_id]),
            'content_media_id',
        );

        $previousBannerId = $template->banner_media_id;
        $previousContentId = $template->content_media_id;

        DB::transaction(function () use ($template, $data, $bannerId, $contentId) {
            if (! empty($data['is_default'])) {
                NewsletterEmailTemplate::query()
                    ->whereKeyNot($template->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $template->forceFill([
                ...$data,
                'banner_media_id' => $bannerId,
                'content_media_id' => $contentId,
            ])->save();
        });

        $this->media->syncMedia(array_filter([$previousBannerId, $bannerId, $previousContentId, $contentId]));

        return redirect()
            ->route('admin.blog.newsletter-emails.edit', $template)
            ->flashMessage('Plantilla de correo actualizada.');
    }

    public function destroy(Request $request, NewsletterEmailTemplate $template): RedirectResponse
    {
        $this->authorizeAccess($request);

        $mediaIds = array_filter([$template->banner_media_id, $template->content_media_id]);
        $template->delete();

        if ($mediaIds !== []) {
            $this->media->syncMedia($mediaIds);
        }

        return redirect()
            ->route('admin.blog.newsletter-emails.index')
            ->flashMessage('Plantilla eliminada.');
    }

    public function duplicate(Request $request, NewsletterEmailTemplate $template): RedirectResponse
    {
        $this->authorizeAccess($request);

        $copy = $template->replicate();
        $copy->name = mb_substr($template->name.' (copia)', 0, 120);
        $copy->is_default = false;
        $copy->is_active = false;
        $copy->save();

        $mediaIds = array_filter([$copy->banner_media_id, $copy->content_media_id]);
        if ($mediaIds !== []) {
            $this->media->syncMedia($mediaIds);
        }

        return redirect()
            ->route('admin.blog.newsletter-emails.edit', $copy)
            ->flashMessage('Plantilla duplicada. Ajusta sus fechas y actívala cuando esté lista.');
    }

    public function setDefault(Request $request, NewsletterEmailTemplate $template): RedirectResponse
    {
        $this->authorizeAccess($request);

        DB::transaction(function () use ($template) {
            NewsletterEmailTemplate::query()->where('is_default', true)->update(['is_default' => false]);
            $template->forceFill(['is_default' => true, 'is_active' => true])->save();
        });

        return back()->flashMessage('Plantilla marcada como base.');
    }

    public function toggleActive(Request $request, NewsletterEmailTemplate $template): RedirectResponse
    {
        $this->authorizeAccess($request);

        $template->forceFill(['is_active' => ! $template->is_active])->save();

        return back()->flashMessage($template->is_active ? 'Plantilla activada.' : 'Plantilla desactivada.');
    }

    public function preview(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);

        $context = $request->input('context') === 'article' ? 'article' : 'home';
        $template = $this->buildUnsavedTemplate($request);
        $subscriber = $this->sampleSubscriber($context, (string) ($request->user()?->email ?? 'ejemplo@famedic.com.mx'));

        $mail = new NewsletterWelcomeMail($subscriber, $template, isPreview: true);

        return response()->json([
            'subject' => $mail->envelope()->subject,
            'html' => $mail->render(),
        ]);
    }

    public function sendTest(Request $request): JsonResponse
    {
        $this->authorizeAccess($request);

        $validated = $request->validate([
            'test_email' => ['required', 'string', 'email:rfc', 'max:255'],
            'context' => ['nullable', 'string', Rule::in(['home', 'article'])],
        ], [
            'test_email.required' => 'Escribe un correo de destino para la prueba.',
            'test_email.email' => 'Escribe un correo de destino válido.',
        ]);

        $context = ($validated['context'] ?? 'home') === 'article' ? 'article' : 'home';
        $template = $this->buildUnsavedTemplate($request);
        $subscriber = $this->sampleSubscriber($context, $validated['test_email']);

        try {
            $mail = (new NewsletterWelcomeMail($subscriber, $template, isPreview: true))->to($validated['test_email']);
            Mail::sendNow($mail);
        } catch (Throwable $exception) {
            return response()->json([
                'ok' => false,
                'message' => 'No se pudo enviar el correo de prueba: '.$exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Correo de prueba enviado a '.$validated['test_email'].'.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTemplate(Request $request): array
    {
        $presetKeys = array_keys(NewsletterEmailTemplateResolver::themePresets());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'priority' => ['nullable', 'integer', 'min:-100', 'max:100'],
            'subject' => ['required', 'string', 'max:200'],
            'preheader' => ['nullable', 'string', 'max:255'],
            'theme_preset' => ['required', 'string', Rule::in($presetKeys)],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'banner_media_id' => ['nullable', 'integer'],
            'content_media_id' => ['nullable', 'integer'],
            'content_image_caption' => ['nullable', 'string', 'max:255'],
            'eyebrow_text' => ['nullable', 'string', 'max:120'],
            'greeting' => ['required', 'string', 'max:200'],
            'intro_text' => ['nullable', 'string', 'max:2000'],
            'body_text' => ['nullable', 'string', 'max:3000'],
            'show_source_context' => ['boolean'],
            'show_recommended_articles' => ['boolean'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'string', 'url', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Escribe un nombre para identificar la plantilla.',
            'subject.required' => 'Escribe el asunto del correo.',
            'greeting.required' => 'Escribe el saludo principal.',
            'ends_at.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            'cta_url.url' => 'La URL del botón debe ser un enlace válido (https://...).',
        ]);

        return [
            'name' => trim($data['name']),
            'is_default' => (bool) ($data['is_default'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'starts_at' => $data['starts_at'] ?: null,
            'ends_at' => $data['ends_at'] ?: null,
            'priority' => (int) ($data['priority'] ?? 0),
            'subject' => trim($data['subject']),
            'preheader' => filled($data['preheader'] ?? null) ? trim($data['preheader']) : null,
            'theme_preset' => $data['theme_preset'],
            'primary_color' => strtoupper($data['primary_color']),
            'accent_color' => strtoupper($data['accent_color']),
            'background_color' => strtoupper($data['background_color']),
            'banner_media_id' => $data['banner_media_id'] ?? null,
            'content_media_id' => $data['content_media_id'] ?? null,
            'content_image_caption' => filled($data['content_image_caption'] ?? null) ? trim($data['content_image_caption']) : null,
            'eyebrow_text' => filled($data['eyebrow_text'] ?? null) ? trim($data['eyebrow_text']) : null,
            'greeting' => trim($data['greeting']),
            'intro_text' => filled($data['intro_text'] ?? null) ? trim($data['intro_text']) : null,
            'body_text' => filled($data['body_text'] ?? null) ? trim($data['body_text']) : null,
            'show_source_context' => (bool) ($data['show_source_context'] ?? true),
            'show_recommended_articles' => (bool) ($data['show_recommended_articles'] ?? true),
            'cta_label' => filled($data['cta_label'] ?? null) ? trim($data['cta_label']) : null,
            'cta_url' => filled($data['cta_url'] ?? null) ? trim($data['cta_url']) : null,
            'footer_text' => filled($data['footer_text'] ?? null) ? trim($data['footer_text']) : null,
        ];
    }

    private function buildUnsavedTemplate(Request $request): NewsletterEmailTemplate
    {
        $defaults = NewsletterEmailTemplateResolver::defaultAttributes();
        $hex = fn (string $key): string => is_string($request->input($key)) && preg_match('/^#[0-9A-Fa-f]{6}$/', $request->input($key))
            ? strtoupper($request->input($key))
            : $defaults[$key];

        $template = new NewsletterEmailTemplate([
            'name' => mb_substr((string) ($request->input('name') ?: $defaults['name']), 0, 120),
            'subject' => mb_substr((string) ($request->input('subject') ?: $defaults['subject']), 0, 200),
            'preheader' => $request->has('preheader') ? (string) $request->input('preheader') : $defaults['preheader'],
            'theme_preset' => (string) ($request->input('theme_preset') ?: $defaults['theme_preset']),
            'primary_color' => $hex('primary_color'),
            'accent_color' => $hex('accent_color'),
            'background_color' => $hex('background_color'),
            'eyebrow_text' => $request->has('eyebrow_text') ? (string) $request->input('eyebrow_text') : $defaults['eyebrow_text'],
            'greeting' => mb_substr((string) ($request->input('greeting') ?: $defaults['greeting']), 0, 200),
            'intro_text' => $request->has('intro_text') ? (string) $request->input('intro_text') : $defaults['intro_text'],
            'body_text' => $request->has('body_text') ? (string) $request->input('body_text') : $defaults['body_text'],
            'show_source_context' => $request->has('show_source_context') ? (bool) $request->boolean('show_source_context') : true,
            'show_recommended_articles' => $request->has('show_recommended_articles') ? (bool) $request->boolean('show_recommended_articles') : true,
            'cta_label' => $request->has('cta_label') ? (string) $request->input('cta_label') : $defaults['cta_label'],
            'cta_url' => $request->has('cta_url') ? (string) $request->input('cta_url') : $defaults['cta_url'],
            'footer_text' => $request->has('footer_text') ? (string) $request->input('footer_text') : $defaults['footer_text'],
        ]);

        $template->content_image_caption = $request->has('content_image_caption')
            ? mb_substr(trim((string) $request->input('content_image_caption')), 0, 255)
            : null;

        $contentId = $request->integer('content_media_id');
        if ($contentId > 0) {
            $contentMedia = BlogMedia::query()->ready()->whereKey($contentId)->first();
            if ($contentMedia) {
                $template->content_media_id = $contentMedia->id;
                $template->setRelation('contentMedia', $contentMedia);
            }
        }

        $bannerId = $request->integer('banner_media_id');
        if ($bannerId > 0) {
            $media = BlogMedia::query()->ready()->whereKey($bannerId)->first();
            if ($media) {
                $template->banner_media_id = $media->id;
                $template->setRelation('bannerMedia', $media);
            }
        }

        return $template;
    }

    private function sampleSubscriber(string $context, string $email): NewsletterSubscriber
    {
        $subscriber = new NewsletterSubscriber([
            'email' => $email,
            'source' => $context === 'article' ? 'health_education_article' : 'health_education_home',
            'status' => NewsletterSubscriber::STATUS_ACTIVE,
        ]);

        if ($context === 'article') {
            $article = BlogArticle::query()->publiclyVisible()->with('category')->orderByDesc('published_at')->first();
            if (! $article) {
                $article = new BlogArticle([
                    'title' => 'Cómo interpretar tus resultados de biometría hemática',
                    'slug' => '',
                ]);
            }
            $subscriber->setRelation('article', $article);
        } else {
            $subscriber->setRelation('article', null);
        }

        return $subscriber;
    }

    private function authorizeAccess(Request $request): void
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);
    }
}
