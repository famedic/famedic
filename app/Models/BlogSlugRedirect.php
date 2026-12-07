<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Slug histórico de un artículo o categoría ya publicado. Apunta al registro
 * (no al slug destino), por lo que nunca forma cadenas de redirecciones.
 */
class BlogSlugRedirect extends Model
{
    public const ARTICLE = 'article';

    public const CATEGORY = 'category';

    protected $guarded = [];
}
