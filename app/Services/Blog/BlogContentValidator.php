<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogMedia;
use App\Models\User;
use App\Support\Blog\BlogAccess;
use App\Support\Blog\HealthEducationIcons;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Valida y normaliza la estructura de bloques del artículo.
 *
 * - Siempre (borrador o publicado): tipos conocidos, longitudes, URLs de
 *   embeds/redes de proveedores admitidos, destinos de CTA internos válidos y
 *   referencias a medios confirmados que el usuario puede usar.
 * - Al publicar (o al guardar un artículo publicado): además exige que cada
 *   bloque esté completo (alt en imágenes, etiqueta y destino en CTA, etc.).
 */
class BlogContentValidator
{
    public const TYPES = ['paragraph', 'heading', 'list', 'quote', 'image', 'video', 'audio', 'embed', 'social', 'cta', 'steps', 'highlights'];

    public const MAX_STEPS = 12;

    public const MAX_HIGHLIGHTS = 6;

    /**
     * Ids de medios referenciados por un bloque (incluye los pasos con imagen).
     *
     * @return list<mixed>
     */
    public static function blockMediaIds(mixed $block): array
    {
        if (! is_array($block)) {
            return [];
        }

        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        $ids = [$data['media_id'] ?? null];

        if (($block['type'] ?? null) === 'steps' && is_array($data['items'] ?? null)) {
            foreach ($data['items'] as $item) {
                $ids[] = is_array($item) ? ($item['media_id'] ?? null) : null;
            }
        }

        return $ids;
    }

    public const MAX_BLOCKS = 200;

    public function __construct(
        private readonly BlogEmbedParser $embeds,
        private readonly BlogCtaDestinations $destinations,
        private readonly BlogRichText $richText,
    ) {}

    /**
     * @return list<array{id:string,type:string,data:array}>
     */
    public function normalize(mixed $blocks, User $actor, ?BlogArticle $article, bool $forPublish, string $errorKey = 'blocks'): array
    {
        if ($blocks === null) {
            $blocks = [];
        }

        if (! is_array($blocks) || ! array_is_list($blocks)) {
            throw ValidationException::withMessages([$errorKey => 'El contenido debe ser una lista de bloques.']);
        }

        if (count($blocks) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages([$errorKey => 'El artículo admite como máximo '.self::MAX_BLOCKS.' bloques.']);
        }

        $errors = [];
        $normalized = [];
        $usedIds = [];

        $mediaIds = collect($blocks)
            ->flatMap(fn ($block) => self::blockMediaIds($block))
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT))
            ->map(fn ($id) => (int) $id)
            ->unique();
        $media = $mediaIds->isEmpty() ? collect() : BlogMedia::query()->whereIn('id', $mediaIds)->get()->keyBy('id');
        $attached = $article?->exists ? $article->media()->pluck('blog_media.id')->map(fn ($id) => (int) $id)->all() : [];

        foreach ($blocks as $index => $block) {
            $prefix = "{$errorKey}.{$index}";

            if (! is_array($block) || ! is_string($block['type'] ?? null) || ! in_array($block['type'], self::TYPES, true)) {
                $errors[$prefix] = 'Tipo de bloque no admitido.';

                continue;
            }

            $type = $block['type'];
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $id = is_string($block['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $block['id']) && ! isset($usedIds[$block['id']])
                ? $block['id']
                : (string) Str::uuid();
            $usedIds[$id] = true;

            try {
                $clean = match ($type) {
                    'paragraph' => ['text' => $this->string($data, 'text', 20000, 'El texto')],
                    'heading' => [
                        'text' => $this->string($data, 'text', 200, 'El encabezado'),
                        'level' => in_array((int) ($data['level'] ?? 2), [2, 3, 4], true) ? (int) ($data['level'] ?? 2) : 2,
                    ],
                    'list' => $this->listData($data),
                    'quote' => [
                        'text' => $this->string($data, 'text', 2000, 'La cita'),
                        'cite' => $this->string($data, 'cite', 200, 'La fuente'),
                    ],
                    'image' => [
                        'media_id' => $this->mediaId($data, 'image', $media, $actor, $attached),
                        'alt' => $this->string($data, 'alt', 255, 'El texto alternativo'),
                        'caption' => $this->string($data, 'caption', 500, 'El pie de imagen'),
                    ],
                    'video' => [
                        'media_id' => $this->mediaId($data, 'video', $media, $actor, $attached),
                        'title' => $this->string($data, 'title', 200, 'El título'),
                        'caption' => $this->string($data, 'caption', 500, 'El pie'),
                    ],
                    'audio' => [
                        'media_id' => $this->mediaId($data, 'audio', $media, $actor, $attached),
                        'title' => $this->string($data, 'title', 200, 'El título'),
                        'caption' => $this->string($data, 'caption', 500, 'El pie'),
                    ],
                    'embed' => $this->embedData($data),
                    'social' => $this->socialData($data),
                    'cta' => $this->ctaData($data),
                    'steps' => $this->stepsData($data, $media, $actor, $attached),
                    'highlights' => $this->highlightsData($data),
                };
            } catch (BlockFieldException $exception) {
                $errors["{$prefix}.{$exception->field}"] = $exception->getMessage();

                continue;
            }

            if ($forPublish && ($message = $this->incompleteMessage($type, $clean))) {
                $errors["{$prefix}.{$message[0]}"] = $message[1];
            }

            $normalized[] = ['id' => $id, 'type' => $type, 'data' => $clean];
        }

        if ($forPublish && ! collect($normalized)->contains(fn ($block) => ! $this->isEmpty($block))) {
            $errors[$errorKey] = 'Agrega contenido al artículo antes de publicarlo.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    /**
     * @return list<int>
     */
    public function mediaIds(array $blocks): array
    {
        return collect($blocks)
            ->flatMap(fn ($block) => self::blockMediaIds($block))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Valida una referencia de medio fuera de los bloques (portada, foto de perfil).
     */
    public function assertUsableMedia(mixed $mediaId, string $kind, User $actor, array $alreadyAttached, string $field): ?int
    {
        if ($mediaId === null || $mediaId === '') {
            return null;
        }

        $id = filter_var($mediaId, FILTER_VALIDATE_INT);
        $media = $id ? BlogMedia::find($id) : null;

        try {
            return $this->checkMedia($media, $id ?: 0, $kind, $actor, $alreadyAttached);
        } catch (BlockFieldException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }

    private function mediaId(array $data, string $kind, $media, User $actor, array $attached): ?int
    {
        $value = $data['media_id'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        return $this->checkMedia($id ? $media->get($id) : null, $id ?: 0, $kind, $actor, $attached);
    }

    private function checkMedia(?BlogMedia $media, int $id, string $kind, User $actor, array $attached): int
    {
        if (! $media) {
            throw new BlockFieldException('media_id', 'El medio seleccionado no existe.');
        }

        if (! $media->isReady()) {
            throw new BlockFieldException('media_id', 'El medio aún no termina de cargarse o no fue confirmado.');
        }

        if ($media->kind !== $kind) {
            throw new BlockFieldException('media_id', 'El medio no corresponde al tipo de bloque.');
        }

        $canUse = in_array($id, $attached, true)
            || BlogAccess::canManageAll($actor)
            || ((int) $media->uploaded_by_administrator_id === (int) $actor->administrator?->id);

        if (! $canUse) {
            throw new BlockFieldException('media_id', 'No tienes permiso para usar este medio.');
        }

        return $media->id;
    }

    private function listData(array $data): array
    {
        $items = $data['items'] ?? [];

        if (! is_array($items) || count($items) > 100) {
            throw new BlockFieldException('items', 'La lista admite hasta 100 elementos.');
        }

        $clean = [];
        foreach (array_values($items) as $i => $item) {
            if (! is_string($item) && $item !== null) {
                throw new BlockFieldException("items.{$i}", 'Elemento de lista no válido.');
            }

            $item = trim((string) $item);

            if (mb_strlen($item) > 1000) {
                throw new BlockFieldException("items.{$i}", 'Cada elemento admite hasta 1000 caracteres.');
            }

            $clean[] = $item;
        }

        return [
            'style' => ($data['style'] ?? 'unordered') === 'ordered' ? 'ordered' : 'unordered',
            'items' => $clean,
        ];
    }

    private function stepsData(array $data, $media, User $actor, array $attached): array
    {
        $items = $data['items'] ?? [];

        if (! is_array($items) || count($items) > self::MAX_STEPS) {
            throw new BlockFieldException('items', 'La lista de pasos admite hasta '.self::MAX_STEPS.' elementos.');
        }

        $clean = [];
        foreach (array_values($items) as $i => $item) {
            $item = is_array($item) ? $item : [];

            try {
                $clean[] = [
                    'icon' => HealthEducationIcons::icon(is_string($item['icon'] ?? null) ? $item['icon'] : null),
                    'title' => $this->string($item, 'title', 160, 'El título del paso'),
                    'text' => $this->string($item, 'text', 1000, 'El texto del paso'),
                    'media_id' => $this->mediaId($item, 'image', $media, $actor, $attached),
                    'alt' => $this->string($item, 'alt', 255, 'El texto alternativo'),
                ];
            } catch (BlockFieldException $exception) {
                throw new BlockFieldException("items.{$i}.{$exception->field}", $exception->getMessage());
            }
        }

        return [
            'title' => $this->string($data, 'title', 200, 'El título'),
            'numbered' => filter_var($data['numbered'] ?? true, FILTER_VALIDATE_BOOL),
            'items' => $clean,
        ];
    }

    private function highlightsData(array $data): array
    {
        $items = $data['items'] ?? [];

        if (! is_array($items) || count($items) > self::MAX_HIGHLIGHTS) {
            throw new BlockFieldException('items', 'El recuadro admite hasta '.self::MAX_HIGHLIGHTS.' elementos.');
        }

        $clean = [];
        foreach (array_values($items) as $i => $item) {
            $item = is_array($item) ? $item : [];

            try {
                $clean[] = [
                    'icon' => HealthEducationIcons::icon(is_string($item['icon'] ?? null) ? $item['icon'] : null),
                    'text' => $this->string($item, 'text', 200, 'El texto'),
                ];
            } catch (BlockFieldException $exception) {
                throw new BlockFieldException("items.{$i}.{$exception->field}", $exception->getMessage());
            }
        }

        return [
            'title' => $this->string($data, 'title', 200, 'El título'),
            'items' => $clean,
        ];
    }

    private function embedData(array $data): array
    {
        $url = $this->string($data, 'url', 2048, 'El enlace');
        $caption = $this->string($data, 'caption', 500, 'El pie');

        if ($url === '') {
            return ['url' => '', 'caption' => $caption, 'provider' => null];
        }

        $parsed = $this->embeds->parseMedia($url);

        if (! $parsed) {
            throw new BlockFieldException('url', 'Pega un enlace válido de YouTube o Spotify.');
        }

        return ['url' => $parsed['url'], 'caption' => $caption, 'provider' => $parsed['provider']];
    }

    private function socialData(array $data): array
    {
        $url = $this->string($data, 'url', 2048, 'El enlace');
        $caption = $this->string($data, 'caption', 500, 'El pie');

        if ($url === '') {
            return ['url' => '', 'caption' => $caption, 'provider' => null];
        }

        $parsed = $this->embeds->parseSocial($url);

        if (! $parsed) {
            throw new BlockFieldException('url', 'Pega el enlace de una publicación de Instagram, Facebook o TikTok.');
        }

        return ['url' => $parsed['url'], 'caption' => $caption, 'provider' => $parsed['provider']];
    }

    private function ctaData(array $data): array
    {
        $target = $data['target'] ?? null;
        $hasTarget = is_array($target) && filled($target['type'] ?? null);

        if ($hasTarget) {
            try {
                $target = $this->destinations->normalize($target);
            } catch (InvalidArgumentException $exception) {
                throw new BlockFieldException('target', $exception->getMessage());
            }
        }

        return [
            'label' => $this->string($data, 'label', 80, 'La etiqueta del botón'),
            'text' => $this->string($data, 'text', 300, 'El texto'),
            'target' => $hasTarget ? $target : null,
        ];
    }

    /**
     * @return array{0:string,1:string}|null
     */
    private function incompleteMessage(string $type, array $data): ?array
    {
        return match ($type) {
            'heading' => $data['text'] === '' ? ['text', 'Escribe el encabezado o elimina el bloque.'] : null,
            'image' => ! $data['media_id']
                ? ['media_id', 'Sube una imagen o elimina el bloque.']
                : ($data['alt'] === '' ? ['alt', 'Agrega el texto alternativo de la imagen.'] : null),
            'video', 'audio' => ! $data['media_id'] ? ['media_id', 'Sube el archivo o elimina el bloque.'] : null,
            'embed', 'social' => $data['url'] === '' ? ['url', 'Pega el enlace o elimina el bloque.'] : null,
            'steps' => $this->incompleteStep($data['items']),
            'cta' => $data['label'] === ''
                ? ['label', 'Escribe la etiqueta del botón.']
                : (! $data['target'] ? ['target', 'Selecciona el destino del llamado a la acción.'] : null),
            default => null,
        };
    }

    private function isEmpty(array $block): bool
    {
        $data = $block['data'];

        return match ($block['type']) {
            'paragraph' => $this->richText->plainText($data['text']) === '',
            'heading', 'quote' => trim($data['text']) === '',
            'list' => collect($data['items'])->filter(fn ($item) => $item !== '')->isEmpty(),
            'image', 'video', 'audio' => ! $data['media_id'],
            'embed', 'social' => $data['url'] === '',
            'cta' => ! $data['target'],
            'steps' => collect($data['items'])->every(fn ($item) => $item['title'] === '' && $item['text'] === ''),
            'highlights' => collect($data['items'])->every(fn ($item) => $item['text'] === ''),
            default => true,
        };
    }

    private function incompleteStep(array $items): ?array
    {
        foreach ($items as $i => $item) {
            if ($item['title'] === '') {
                return ["items.{$i}.title", 'Escribe el título del paso o elimínalo.'];
            }

            if ($item['media_id'] && $item['alt'] === '') {
                return ["items.{$i}.alt", 'Agrega el texto alternativo de la imagen del paso.'];
            }
        }

        return null;
    }

    private function string(array $data, string $key, int $max, string $label): string
    {
        $value = $data[$key] ?? '';

        if ($value !== null && ! is_string($value) && ! is_numeric($value)) {
            throw new BlockFieldException($key, "{$label} no es válido.");
        }

        $value = trim((string) $value);

        if (mb_strlen($value) > $max) {
            throw new BlockFieldException($key, "{$label} admite hasta {$max} caracteres.");
        }

        return $value;
    }
}
