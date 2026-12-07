<?php

namespace App\Console\Commands;

use App\Services\Blog\BlogMediaService;
use Illuminate\Console\Command;

/**
 * Limpieza de medios del blog: cargas firmadas que nunca se confirmaron y
 * medios sin referencias tras el periodo de gracia (config/blog.php).
 * Nunca elimina un medio referenciado por un artículo o un perfil.
 */
class PruneBlogMediaCommand extends Command
{
    protected $signature = 'blog:prune-media {--dry-run : Sólo reporta lo que se eliminaría}';

    protected $description = 'Elimina cargas abandonadas y medios del blog sin referencias';

    public function handle(BlogMediaService $media): int
    {
        $stats = $media->prune((bool) $this->option('dry-run'));

        $this->info(sprintf(
            '%sPendientes: %d · Sin referencias: %d · Omitidos: %d',
            $this->option('dry-run') ? '[dry-run] ' : '',
            $stats['pending'],
            $stats['unreferenced'],
            $stats['skipped'],
        ));

        return self::SUCCESS;
    }
}
