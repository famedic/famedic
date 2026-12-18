<?php

namespace App\Services\Blog;

use App\Services\OpenAi\OpenAiClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Asistente de redacción con OpenAI para Educación en Salud (blog).
 *
 * Reutiliza App\Services\OpenAi\OpenAiClient (misma llave y modelo que el
 * resto del proyecto). Las respuestas usan Structured Outputs y se limpian
 * (sin HTML) antes de llegar al editor; nada se guarda automáticamente.
 */
class BlogAiAssistant
{
    public const BIO_MODES = ['generate', 'improve'];

    public const ARTICLE_TASKS = ['excerpt', 'seo', 'polish', 'outline'];

    public const TONES = ['profesional', 'cercano'];

    public const LENGTHS = ['breve', 'media'];

    private const SYSTEM_PROMPT = <<<'PROMPT'
Eres asistente editorial de "Educación en Salud" de Famedic (México). Escribes en español de México, claro, responsable y revisable por el equipo editorial antes de publicar.

Reglas:
- No diagnostiques, no prometas curas ni resultados, no inventes cifras, estudios, credenciales, premios, instituciones ni experiencia.
- No des indicaciones de tratamiento personalizadas; sugiere acudir a profesionales de la salud cuando corresponda.
- No incluyas datos personales de pacientes, correos ni teléfonos.
- No uses HTML ni Markdown salvo que se pida explícitamente; entrega texto plano.
- Usa sólo la información proporcionada. Si falta información, redacta de forma general sin inventar.
PROMPT;

    public function __construct(private readonly OpenAiClient $client) {}

    public function isAvailable(): bool
    {
        $key = config('services.openai.key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{bio: string}
     */
    public function authorBio(array $input): array
    {
        $mode = in_array($input['mode'] ?? '', self::BIO_MODES, true) ? $input['mode'] : 'generate';
        $tone = in_array($input['tone'] ?? '', self::TONES, true) ? $input['tone'] : 'profesional';
        $length = in_array($input['length'] ?? '', self::LENGTHS, true) ? $input['length'] : 'breve';
        $limit = $length === 'media' ? 600 : 280;

        $name = $this->clean($input['display_name'] ?? '', 120);
        $headline = $this->clean($input['headline'] ?? '', 160);
        $bio = $this->clean($input['bio'] ?? '', 1000);
        $instructions = $this->clean($input['instructions'] ?? '', 600);

        $task = $mode === 'improve'
            ? 'Mejora la biografía actual: corrige redacción, claridad y fluidez, conservando los datos que contiene.'
            : 'Redacta una biografía breve para el perfil público del autor.';

        $user = <<<PROMPT
Tarea: {$task}
Nombre público: {$name}
Cargo o especialidad: {$headline}
Biografía actual: {$bio}
Tono: {$tone}
Extensión: {$length} (máximo aproximado {$limit} caracteres)
Indicaciones del editor: {$instructions}

Escribe la biografía en tercera persona. No inventes títulos, cédulas, instituciones ni años de experiencia que no aparezcan arriba.
PROMPT;

        $result = $this->call('blog_author_bio', $user, [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => ['bio' => ['type' => 'string']],
            'required' => ['bio'],
        ], ['task' => 'author_bio', 'mode' => $mode]);

        return ['bio' => Str::limit($this->clean($result['bio'] ?? '', 5000), 1000, '')];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{excerpt: string, seo_title: string, seo_description: string, text: string, outline: list<string>}
     */
    public function article(array $input): array
    {
        $task = in_array($input['task'] ?? '', self::ARTICLE_TASKS, true) ? $input['task'] : 'excerpt';
        $tone = in_array($input['tone'] ?? '', self::TONES, true) ? $input['tone'] : 'cercano';

        $title = $this->clean($input['title'] ?? '', 180);
        $category = $this->clean($input['category'] ?? '', 120);
        $excerpt = $this->clean($input['excerpt'] ?? '', 300);
        $content = $this->clean($input['content'] ?? '', 8000);
        $selection = $this->clean($input['text'] ?? '', 4000);
        $instructions = $this->clean($input['instructions'] ?? '', 600);

        $taskText = match ($task) {
            'excerpt' => 'Genera o mejora el resumen del artículo (máximo 300 caracteres), atractivo y fiel al contenido. Devuélvelo en "excerpt".',
            'seo' => 'Genera el título SEO (máximo 60 caracteres) y la meta descripción (máximo 155 caracteres) del artículo. Devuélvelos en "seo_title" y "seo_description".',
            'polish' => 'Pule el texto proporcionado: claridad, ortografía y tono, sin cambiar su sentido ni agregar datos. Conserva el formato Markdown básico si existe. Devuélvelo en "text". Si no hay texto que pulir, redacta un párrafo introductorio breve para el artículo.',
            'outline' => 'Propón un esquema de 4 a 8 secciones para el artículo, como lista de títulos breves en "outline".',
        };

        $user = <<<PROMPT
Tarea: {$taskText}
Tono: {$tone}
Título: {$title}
Tema / categoría: {$category}
Resumen actual: {$excerpt}
Contenido actual:
{$content}

Texto a pulir:
{$selection}

Indicaciones del editor: {$instructions}

Deja como cadena vacía o lista vacía los campos que no correspondan a la tarea.
PROMPT;

        $text = ['type' => 'string'];
        $result = $this->call('blog_article_assistant', $user, [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'excerpt' => $text,
                'seo_title' => $text,
                'seo_description' => $text,
                'text' => $text,
                'outline' => ['type' => 'array', 'items' => $text],
            ],
            'required' => ['excerpt', 'seo_title', 'seo_description', 'text', 'outline'],
        ], ['task' => 'article_'.$task]);

        return [
            'excerpt' => Str::limit($this->clean($result['excerpt'] ?? '', 1000), 300, ''),
            'seo_title' => Str::limit($this->clean($result['seo_title'] ?? '', 300), 70, ''),
            'seo_description' => Str::limit($this->clean($result['seo_description'] ?? '', 500), 170, ''),
            'text' => Str::limit(trim(strip_tags((string) ($result['text'] ?? ''))), 6000, ''),
            'outline' => collect(is_array($result['outline'] ?? null) ? $result['outline'] : [])
                ->map(fn ($item) => $this->clean($item, 200))
                ->filter()
                ->take(10)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $logContext
     * @return array<string, mixed>
     */
    private function call(string $schemaName, string $user, array $schema, array $logContext): array
    {
        if (! $this->isAvailable()) {
            throw new BlogAiException('La IA no está configurada: falta OPENAI_API_KEY en el servidor.', 503);
        }

        try {
            return $this->client->chatCompletion(
                messages: [
                    ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                    ['role' => 'user', 'content' => $user],
                ],
                model: config('services.openai.model'),
                jsonSchema: $schema,
                schemaName: $schemaName,
                temperature: 0.5,
                timeoutSeconds: min(60, max(10, (int) config('services.openai.timeout', 60))),
            );
        } catch (Throwable $exception) {
            Log::warning('blog.ai.failed', [...$logContext, 'error' => Str::limit($exception->getMessage(), 200)]);

            $message = $exception->getMessage();
            if (str_contains($message, 'status 429')) {
                throw new BlogAiException('OpenAI está saturado o se alcanzó el límite de uso. Intenta de nuevo en unos minutos.', 503);
            }
            if (str_contains($message, 'status 401') || str_contains($message, 'status 403')) {
                throw new BlogAiException('OpenAI rechazó la llave configurada. Revisa OPENAI_API_KEY.', 503);
            }

            throw new BlogAiException('No se pudo generar la sugerencia con IA. Intenta de nuevo.', 502);
        }
    }

    private function clean(mixed $value, int $limit): string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return '';
        }

        return Str::limit(trim(strip_tags((string) $value)), $limit, '');
    }
}
