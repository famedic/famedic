<?php

namespace App\Services\Blog;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Convierte los bloques guardados en bloques de presentación con datos ya
 * seguros (HTML sanitizado, URLs de embeds normalizadas, CTA resueltos con
 * rutas reales). Lo usan por igual la página pública, la vista previa y el
 * HTML inicial sin JavaScript, por lo que todos muestran el mismo contenido.
 */
class BlogContentRenderer
{
    public function __construct(
        private readonly BlogRichText $richText,
        private readonly BlogEmbedParser $embeds,
        private readonly BlogCtaDestinations $destinations,
        private readonly BlogMediaService $media,
    ) {}

    /**
     * @param  list<array>  $blocks
     */
    public function render(array $blocks, bool $allowPrivateMedia): array
    {
        $mediaById = $this->media->loadMany(collect($blocks)->flatMap(fn ($block) => BlogContentValidator::blockMediaIds($block)));
        $rendered = [];
        $headingSlugs = [];

        foreach ($blocks as $block) {
            $item = $this->renderBlock($block, $mediaById, $allowPrivateMedia, $headingSlugs);

            if ($item !== null) {
                $rendered[] = $item;
            }
        }

        return $rendered;
    }

    public function plainText(array $blocks): string
    {
        return trim(collect($blocks)->map(function ($block) {
            $data = $block['data'] ?? [];

            return match ($block['type'] ?? null) {
                'paragraph' => $this->richText->plainText($data['text'] ?? ''),
                'heading', 'quote' => trim((string) ($data['text'] ?? '')),
                'list' => collect($data['items'] ?? [])->map(fn ($item) => $this->richText->plainText($item))->implode(' '),
                'steps' => trim(($data['title'] ?? '').' '.collect($data['items'] ?? [])->map(fn ($item) => trim(($item['title'] ?? '').' '.($item['text'] ?? '')))->implode(' ')),
                'highlights' => trim(($data['title'] ?? '').' '.collect($data['items'] ?? [])->pluck('text')->implode(' ')),
                default => '',
            };
        })->filter()->implode(' '));
    }

    public function readingMinutes(array $blocks): int
    {
        $words = str_word_count(Str::ascii($this->plainText($blocks)));

        return max(1, (int) ceil($words / 200));
    }

    private function renderBlock(array $block, Collection $mediaById, bool $allowPrivate, array &$headingSlugs): ?array
    {
        $type = $block['type'] ?? null;
        $data = $block['data'] ?? [];
        $base = ['id' => (string) ($block['id'] ?? Str::uuid()), 'type' => $type];

        switch ($type) {
            case 'paragraph':
                $html = $this->richText->toHtml($data['text'] ?? '');

                return $html === '' ? null : [...$base, 'html' => $html];

            case 'heading':
                $text = trim((string) ($data['text'] ?? ''));
                if ($text === '') {
                    return null;
                }
                $slug = Str::slug($text) ?: 'seccion';
                $anchor = $slug;
                $i = 2;
                while (isset($headingSlugs[$anchor])) {
                    $anchor = $slug.'-'.$i++;
                }
                $headingSlugs[$anchor] = true;

                return [...$base, 'level' => in_array((int) ($data['level'] ?? 2), [2, 3, 4], true) ? (int) $data['level'] : 2, 'text' => $text, 'anchor' => $anchor];

            case 'list':
                $items = collect($data['items'] ?? [])
                    ->map(fn ($item) => $this->richText->inlineToHtml($item))
                    ->filter(fn ($html) => $html !== '')
                    ->values()
                    ->all();

                return $items === [] ? null : [...$base, 'style' => ($data['style'] ?? '') === 'ordered' ? 'ordered' : 'unordered', 'items' => $items];

            case 'quote':
                $html = $this->richText->inlineToHtml($data['text'] ?? '');

                return $html === '' ? null : [...$base, 'html' => $html, 'cite' => trim((string) ($data['cite'] ?? '')) ?: null];

            case 'image':
            case 'video':
            case 'audio':
                $media = $mediaById->get((int) ($data['media_id'] ?? 0));
                if (! $media || $media->kind !== $type) {
                    return null;
                }
                $presented = $this->media->present($media, 'content', $allowPrivate);
                if (! $presented) {
                    return null;
                }

                return [
                    ...$base,
                    'media' => $presented,
                    'alt' => (string) ($data['alt'] ?? ''),
                    'title' => trim((string) ($data['title'] ?? '')) ?: null,
                    'caption' => trim((string) ($data['caption'] ?? '')) ?: null,
                ];

            case 'embed':
                $parsed = $this->embeds->parseMedia($data['url'] ?? null);

                return $parsed ? [...$base, ...$parsed, 'caption' => trim((string) ($data['caption'] ?? '')) ?: null] : null;

            case 'social':
                $parsed = $this->embeds->parseSocial($data['url'] ?? null);

                return $parsed ? [...$base, ...$parsed, 'caption' => trim((string) ($data['caption'] ?? '')) ?: null] : null;

            case 'steps':
                $items = collect($data['items'] ?? [])->map(function ($item) use ($mediaById, $allowPrivate) {
                    $media = $mediaById->get((int) ($item['media_id'] ?? 0));
                    $presented = $media && $media->kind === 'image' ? $this->media->present($media, 'card', $allowPrivate) : null;

                    return [
                        'icon' => (string) ($item['icon'] ?? 'heart-pulse'),
                        'title' => trim((string) ($item['title'] ?? '')),
                        'text' => trim((string) ($item['text'] ?? '')),
                        'image' => $presented ? ['url' => $presented['url'], 'alt' => (string) ($item['alt'] ?? '')] : null,
                    ];
                })->filter(fn ($item) => $item['title'] !== '' || $item['text'] !== '')->values()->all();

                return $items === [] ? null : [
                    ...$base,
                    'title' => trim((string) ($data['title'] ?? '')) ?: null,
                    'numbered' => (bool) ($data['numbered'] ?? true),
                    'items' => $items,
                ];

            case 'highlights':
                $items = collect($data['items'] ?? [])
                    ->map(fn ($item) => ['icon' => (string) ($item['icon'] ?? 'heart-pulse'), 'text' => trim((string) ($item['text'] ?? ''))])
                    ->filter(fn ($item) => $item['text'] !== '')->values()->all();

                return $items === [] ? null : [
                    ...$base,
                    'title' => trim((string) ($data['title'] ?? '')) ?: null,
                    'items' => $items,
                ];

            case 'cta':
                $label = trim((string) ($data['label'] ?? ''));
                $resolved = $label !== '' ? $this->destinations->resolve($data['target'] ?? null) : null;

                return $resolved ? [
                    ...$base,
                    'label' => $label,
                    'text' => trim((string) ($data['text'] ?? '')) ?: null,
                    'href' => $resolved['href'],
                    'target_type' => $resolved['type'],
                ] : null;
        }

        return null;
    }
}
