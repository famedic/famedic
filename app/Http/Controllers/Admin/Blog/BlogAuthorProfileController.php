<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\Administrator;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Services\Blog\BlogAuthorProfiles;
use App\Services\Blog\BlogContentValidator;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\BlogSlugs;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BlogAuthorProfileController extends Controller
{
    public function __construct(
        private readonly BlogSlugs $slugs,
        private readonly BlogMediaService $media,
        private readonly BlogContentValidator $validator,
        private readonly BlogAuthorProfiles $profiles,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', BlogAuthorProfile::class);

        $profiles = BlogAuthorProfile::query()
            ->with(['administrator.user:id,name,paternal_lastname'])
            ->withCount([
                'articles',
                'articles as published_articles_count' => fn ($query) => $query->publiclyVisible(),
            ])
            ->orderBy('display_name')
            ->get()
            ->map(fn (BlogAuthorProfile $profile) => [
                'id' => $profile->id,
                'display_name' => $profile->display_name,
                'slug' => $profile->slug,
                'headline' => $profile->headline,
                'is_active' => $profile->is_active,
                'account' => $profile->administrator?->user
                    ? trim($profile->administrator->user->name.' '.$profile->administrator->user->paternal_lastname)
                    : null,
                'articles_count' => $profile->articles_count,
                'published_articles_count' => $profile->published_articles_count,
                'public_url' => $profile->is_active && $profile->published_articles_count > 0 ? route('blog.author', $profile->slug) : null,
                'edit_url' => route('admin.blog.authors.edit', $profile),
            ]);

        return Inertia::render('Admin/Blog/Authors/Index', [
            'profiles' => $profiles,
            'reassignOptions' => $profiles->map(fn ($p) => ['value' => $p['id'], 'label' => $p['display_name']])->values(),
        ]);
    }

    /** "Mi perfil público": el Escritor edita su propio perfil. */
    public function own(Request $request)
    {
        abort_unless(BlogAccess::canAccess($request->user()), 403);

        $profile = $this->profiles->forAdministrator($request->user()->administrator);

        return redirect()->route('admin.blog.authors.edit', $profile);
    }

    public function create(Request $request)
    {
        $this->authorize('create', BlogAuthorProfile::class);

        return Inertia::render('Admin/Blog/Authors/Edit', [
            'profile' => null,
            ...$this->formOptions($request, null),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', BlogAuthorProfile::class);

        $data = $this->validated($request, null, true);
        $profile = BlogAuthorProfile::create($data);
        $this->media->syncMedia([$profile->photo_media_id]);

        return redirect()->route('admin.blog.authors.edit', $profile)->flashMessage('Perfil creado.');
    }

    public function edit(Request $request, BlogAuthorProfile $author)
    {
        $this->authorize('update', $author);

        $author->load('photo');

        return Inertia::render('Admin/Blog/Authors/Edit', [
            'profile' => [
                'id' => $author->id,
                'display_name' => $author->display_name,
                'slug' => $author->slug,
                'headline' => $author->headline ?? '',
                'bio' => $author->bio ?? '',
                'photo_media_id' => $author->photo_media_id,
                'photo_media' => $this->media->presentForEditor($author->photo),
                'photo_alt' => $author->photo_alt ?? '',
                'is_active' => $author->is_active,
                'administrator_id' => $author->administrator_id,
                'is_own' => $author->isOwnedBy($request->user()->administrator),
                'public_url' => $author->is_active && $author->publicArticles()->exists() ? route('blog.author', $author->slug) : null,
            ],
            ...$this->formOptions($request, $author),
        ]);
    }

    public function update(Request $request, BlogAuthorProfile $author)
    {
        $this->authorize('update', $author);

        $manage = $request->user()->can('manage', $author);
        $previousPhoto = $author->photo_media_id;
        $data = $this->validated($request, $author, $manage);

        $author->update($data);
        $this->media->syncMedia([$previousPhoto, $author->photo_media_id]);

        // Activar/desactivar un perfil cambia la visibilidad de su foto.
        return back()->flashMessage('Perfil actualizado.');
    }

    /**
     * Sólo sin artículos; si tiene, se reasignan a otro perfil antes de eliminarlo.
     */
    public function destroy(Request $request, BlogAuthorProfile $author)
    {
        $this->authorize('delete', $author);

        $data = $request->validate([
            'reassign_to' => ['nullable', 'integer', 'exists:blog_author_profiles,id'],
        ]);
        $targetId = isset($data['reassign_to']) ? (int) $data['reassign_to'] : null;

        if ($targetId === $author->id) {
            throw ValidationException::withMessages(['reassign_to' => 'Elige un perfil distinto.']);
        }

        if ($author->articles()->exists() && ! $targetId) {
            throw ValidationException::withMessages(['reassign_to' => 'El perfil tiene artículos: desactívalo o reasígnalos a otro autor antes de eliminarlo.']);
        }

        $photo = $author->photo_media_id;

        DB::transaction(function () use ($author, $targetId) {
            if ($targetId) {
                BlogArticle::query()->where('blog_author_profile_id', $author->id)->update(['blog_author_profile_id' => $targetId]);
            }

            $author->delete();
        });

        $this->media->syncMedia([$photo]);

        return redirect()->route('admin.blog.authors.index')->flashMessage('Perfil eliminado.');
    }

    private function validated(Request $request, ?BlogAuthorProfile $profile, bool $manage): array
    {
        $rules = [
            'display_name' => ['required', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'photo_media_id' => ['nullable', 'integer'],
            'photo_alt' => ['nullable', 'string', 'max:255'],
        ];

        if ($manage) {
            $rules += [
                'slug' => ['nullable', 'string', 'max:160', 'regex:'.BlogSlugs::PATTERN],
                'is_active' => ['required', 'boolean'],
                'administrator_id' => [
                    'nullable', 'integer', 'exists:administrators,id',
                    Rule::unique('blog_author_profiles', 'administrator_id')->ignore($profile?->id),
                ],
            ];
        }

        $data = $request->validate($rules, [
            'slug.regex' => 'El slug sólo admite minúsculas, números y guiones.',
            'administrator_id.unique' => 'Esa cuenta ya tiene un perfil de autor.',
        ]);

        $attached = $profile?->photo_media_id ? [(int) $profile->photo_media_id] : [];
        $photoId = $this->validator->assertUsableMedia($data['photo_media_id'] ?? null, 'image', $request->user(), $attached, 'photo_media_id');

        $clean = [
            'display_name' => trim($data['display_name']),
            'headline' => filled($data['headline'] ?? null) ? trim($data['headline']) : null,
            'bio' => filled($data['bio'] ?? null) ? trim($data['bio']) : null,
            'photo_media_id' => $photoId,
            'photo_alt' => filled($data['photo_alt'] ?? null) ? trim($data['photo_alt']) : null,
        ];

        if ($manage) {
            $requestedSlug = trim((string) ($data['slug'] ?? ''));
            $clean['slug'] = $requestedSlug !== ''
                ? $requestedSlug
                : ($profile?->slug ?? $this->slugs->uniqueAuthorSlug($this->slugs->make($clean['display_name'])));

            if (BlogAuthorProfile::query()->where('slug', $clean['slug'])->when($profile, fn ($q) => $q->whereKeyNot($profile->id))->exists()) {
                throw ValidationException::withMessages(['slug' => 'Este slug ya está en uso.']);
            }

            $clean['is_active'] = (bool) $data['is_active'];
            $clean['administrator_id'] = $data['administrator_id'] ?? null;
        } elseif (! $profile) {
            $clean['slug'] = $this->slugs->uniqueAuthorSlug($this->slugs->make($clean['display_name']));
        }

        return $clean;
    }

    private function formOptions(Request $request, ?BlogAuthorProfile $profile): array
    {
        $manage = $profile ? $request->user()->can('manage', $profile) : $request->user()->can('create', BlogAuthorProfile::class);

        return [
            'canManage' => $manage,
            'mediaConfig' => $this->media->editorConfig(),
            'aiAvailable' => filled(config('services.openai.key')),
            // Cuentas con acceso al blog para vincular (sólo nombre: sin correo ni teléfono).
            'administrators' => $manage
                ? Administrator::query()
                    ->with('user:id,name,paternal_lastname')
                    ->get()
                    ->filter(fn (Administrator $administrator) => BlogAccess::has($administrator, BlogAccess::ACCESS) || BlogAccess::has($administrator, BlogAccess::ALL))
                    ->map(fn (Administrator $administrator) => [
                        'value' => $administrator->id,
                        'label' => trim(($administrator->user?->name ?? '').' '.($administrator->user?->paternal_lastname ?? '')) ?: 'Administrador #'.$administrator->id,
                    ])
                    ->values()
                : [],
        ];
    }
}
