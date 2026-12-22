<?php

namespace App\Http\Requests\Admin\Blog;

use App\Models\BlogArticle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validación de forma (tipos y longitudes). La autorización se aplica en el
 * controlador con BlogArticlePolicy y las reglas de negocio (bloques, medios,
 * CTA, requisitos de publicación) en BlogArticleService.
 */
class SaveBlogArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'cover_media_id' => ['nullable', 'integer'],
            'cover_alt' => ['nullable', 'string', 'max:255'],
            'blog_author_profile_id' => ['nullable', 'integer'],
            'blog_category_id' => ['nullable', 'integer'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'comments_mode' => ['nullable', 'string', Rule::in(BlogArticle::COMMENTS_MODES)],
            'reactions_mode' => ['nullable', 'string', Rule::in(BlogArticle::REACTIONS_MODES)],
            'blocks' => ['nullable', 'array', 'max:200'],
            'published_at' => ['nullable', 'date'],
            'action' => ['nullable', 'in:save,publish'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'título',
            'excerpt' => 'resumen',
            'cover_alt' => 'texto alternativo de la portada',
            'seo_title' => 'título SEO',
            'seo_description' => 'descripción SEO',
        ];
    }
}
