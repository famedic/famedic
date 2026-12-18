<?php

namespace App\Services\Blog;

use App\Services\OpenAi\OpenAiClient;
use App\Support\Blog\HealthEducationIcons;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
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

    public const FULL_ARTICLE_AUDIENCES = ['general', 'first_time', 'families', 'seniors', 'companies'];

    public const FULL_ARTICLE_TONES = ['warm_human', 'clinical_clear', 'practical_steps'];

    public const FULL_ARTICLE_LENGTHS = ['short', 'medium', 'deep'];

    public const ANTI_AI_RULES = [
        'no_cliches',
        'mexico_examples',
        'direct_empathy',
        'natural_rhythm',
        'subtle_cta',
    ];

    public const INCLUDE_BLOCKS = [
        'steps',
        'highlights',
        'quote',
        'faq',
        'cta',
        'seo',
    ];

    private const SYSTEM_PROMPT = <<<'PROMPT'
Eres asistente editorial de "Educación en Salud" de Famedic (México). Escribes en español de México, claro, responsable y revisable por el equipo editorial antes de publicar.

Reglas:
- No diagnostiques, no prometas curas ni resultados, no inventes cifras, estudios, credenciales, premios, instituciones ni experiencia.
- No des indicaciones de tratamiento personalizadas; sugiere acudir a profesionales de la salud cuando corresponda.
- No incluyas datos personales de pacientes, correos ni teléfonos.
- No uses HTML ni Markdown salvo que se pida explícitamente; entrega texto plano.
- Usa sólo la información proporcionada. Si falta información, redacta de forma general sin inventar.
PROMPT;

    private const FULL_ARTICLE_SYSTEM_PROMPT = <<<'PROMPT'
Eres editor sénior de salud y divulgación médica en México para "Educación en Salud" de Famedic. Tu trabajo es redactar borradores completos, útiles y genuinamente humanos que ahorren tiempo al equipo editorial y que cualquier lector en México sienta cercanos, claros y confiables.

Reglas editoriales estrictas:
- Español de México natural, cotidiano y respetuoso (ej. "estudios de laboratorio", "chequeo", "consulta médica", "ayuno"). Nunca uses español neutro artificial ni anglicismos innecesarios.
- Responsabilidad médica: no diagnostiques, no recetes ni prometas curas; invita a interpretar resultados y tomar decisiones con un médico. No inventes estadísticas, porcentajes, citas de estudios inexistentes ni precios no proporcionados.
- Estilo humano (anti-IA): PROHIBIDO usar muletillas típicas de IA como "En el mundo actual", "En la actualidad", "En conclusión", "En resumen", "Es importante destacar", "Cabe señalar", "Sin lugar a dudas", "Un pilar fundamental", "En definitiva", "Hoy en día", "A lo largo de este artículo", "Descubre todo lo que necesitas saber".
- Abre el artículo desde el primer párrafo con una escena o duda real que vive una persona en su día a día (nada de introducciones genéricas de enciclopedia).
- Alterna oraciones cortas y medianas para lograr un ritmo natural de lectura.
- Entrega bloques bien estructurados, listos para editarse de forma independiente. No uses HTML crudo. En bloques "paragraph" puedes usar negritas simples (**texto**) sólo para resaltar ideas clave.
PROMPT;

    public function __construct(
        private readonly OpenAiClient $client,
        private readonly BlogCtaDestinations $destinations,
    ) {}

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
     * Genera un borrador completo de artículo estructurado en bloques válidos
     * para el editor de Educación en Salud, opcionalmente vinculado a un
     * producto o servicio real de Famedic.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     title: string,
     *     excerpt: string,
     *     seo_title: string,
     *     seo_description: string,
     *     blocks: list<array{id: string, type: string, data: array<string, mixed>}>
     * }
     */
    public function fullArticle(array $input): array
    {
        $topic = $this->clean($input['topic'] ?? '', 220);
        $categoryName = $this->clean($input['category_name'] ?? '', 120);
        $audience = in_array($input['audience'] ?? '', self::FULL_ARTICLE_AUDIENCES, true) ? $input['audience'] : 'general';
        $tone = in_array($input['tone'] ?? '', self::FULL_ARTICLE_TONES, true) ? $input['tone'] : 'warm_human';
        $length = in_array($input['length'] ?? '', self::FULL_ARTICLE_LENGTHS, true) ? $input['length'] : 'medium';
        $editorNotes = $this->clean($input['editor_notes'] ?? '', 2000);

        $antiAiRules = array_values(array_intersect(
            self::ANTI_AI_RULES,
            is_array($input['anti_ai_rules'] ?? null) ? $input['anti_ai_rules'] : self::ANTI_AI_RULES
        ));
        $includeBlocks = array_values(array_intersect(
            self::INCLUDE_BLOCKS,
            is_array($input['include_blocks'] ?? null) ? $input['include_blocks'] : self::INCLUDE_BLOCKS
        ));

        $productContext = $this->resolveProductContext($input['product'] ?? null);

        $audienceLabel = match ($audience) {
            'first_time' => 'Personas que se realizan este estudio o consulta por primera vez (explica sin tecnicismos intimidantes y resuelve dudas básicas).',
            'families' => 'Familias y madres/padres que cuidan la salud de hijos o seres queridos.',
            'seniors' => 'Adultos mayores y sus cuidadores (lenguaje muy claro, pasos sencillos y foco en prevención práctica).',
            'companies' => 'Colaboradores y equipos de empresas preocupados por bienestar laboral y prevención.',
            default => 'Público general adulto en México que busca información clara y confiable.',
        };

        $toneLabel = match ($tone) {
            'clinical_clear' => 'Clínico claro: riguroso, ordenado y directo, traduciendo conceptos médicos a español sencillo sin perder precisión.',
            'practical_steps' => 'Práctico paso a paso: orientado a la acción cotidiana, checklists, preparación y decisiones claras.',
            default => 'Cercano y humano: empático, conversacional y respetuoso, como un médico de cabecera explicando con calma.',
        };

        $lengthGuide = match ($length) {
            'short' => 'Corto (aprox. 450–650 palabras, 6 a 9 bloques bien enfocados, lectura rápida de 2–3 min).',
            'deep' => 'Profundo (aprox. 1,100–1,500 palabras, 13 a 18 bloques completos, lectura de 5–7 min).',
            default => 'Medio (aprox. 750–1,000 palabras, 9 a 13 bloques equilibrados, lectura de 4–5 min).',
        };

        $rulesText = collect($antiAiRules)->map(fn (string $rule) => match ($rule) {
            'no_cliches' => '- Evita por completo clichés de IA ("En el mundo actual", "En conclusión", "Es importante destacar", "Cabe mencionar", "Sin lugar a dudas", "En resumen", "Un pilar fundamental").',
            'mexico_examples' => '- Usa ejemplos, hábitos y contexto cotidianos de México (horarios, comidas típicas, preparación antes de ir al laboratorio, citas médicas locales).',
            'direct_empathy' => '- Empieza conectando con la preocupación real del lector en el primer párrafo, sin rodeos ni frases de relleno.',
            'natural_rhythm' => '- Alterna frases cortas y medianas; evita listas mecánicas repetitivas o subtítulos genéricos tipo "Introducción" o "Conclusión".',
            'subtle_cta' => '- Integra la mención a Famedic de forma natural y útil para el lector, nunca como anuncio invasivo ni con promesas exageradas.',
            default => '',
        })->filter()->implode("\n");

        $blocksGuide = [];
        $blocksGuide[] = '- Usa encabezados ("heading" nivel 2 y 3), párrafos ("paragraph") y listas ("list") para desarrollar el tema con claridad.';
        if (in_array('steps', $includeBlocks, true)) {
            $blocksGuide[] = '- Incluye un bloque tipo "steps" con 3 a 5 pasos prácticos (cada paso en step_items con title, text e icon válido).';
        }
        if (in_array('highlights', $includeBlocks, true)) {
            $blocksGuide[] = '- Incluye un bloque tipo "highlights" con exactamente 3 puntos clave breves y memorables (en highlight_items, cada uno <= 180 caracteres, con icon válido).';
        }
        if (in_array('quote', $includeBlocks, true)) {
            $blocksGuide[] = '- Incluye un bloque tipo "quote" con una idea editorial o consejo médico general breve (en cite coloca algo honesto como "Equipo médico editorial de Famedic" o déjalo vacío; no inventes citas de terceros).';
        }
        if (in_array('faq', $includeBlocks, true)) {
            $blocksGuide[] = '- Incluye una sección de Preguntas frecuentes usando un heading H2 ("Preguntas frecuentes") seguido de 3 preguntas en heading H3 y sus respuestas directas en bloques paragraph.';
        }
        if (in_array('cta', $includeBlocks, true)) {
            if ($productContext['target']) {
                $blocksGuide[] = '- Cierra con un bloque tipo "cta" conectado al servicio/producto de Famedic indicado abajo: escribe "text" con el formato "Título breve: descripción útil de 1 línea" (máximo 260 caracteres) y "label" con el texto del botón (máximo 50 caracteres).';
            } else {
                $blocksGuide[] = '- Cierra con un bloque tipo "cta" útil y sutil invitando a conocer los servicios de prevención y atención médica en Famedic ("text" en formato "Título breve: descripción útil", "label" corto para el botón).';
            }
        }
        $blocksGuideText = implode("\n", $blocksGuide);

        $productSection = $productContext['label'] !== ''
            ? "Producto / servicio de Famedic a integrar de forma natural:\n- Nombre: {$productContext['label']}"
                .($productContext['meta'] !== '' ? "\n- Detalle: {$productContext['meta']}" : '')
                .($productContext['href'] !== '' ? "\n- Ruta interna: {$productContext['href']}" : '')
                ."\nMenciónalo donde aporte valor real al lector (por ejemplo al explicar cómo dar el siguiente paso o agendar/consultar) y conéctalo con el bloque CTA final."
            : 'No se seleccionó un producto específico de Famedic; mantén el enfoque 100% educativo y, si se pidió CTA, dirige de forma general a orientación o prevención en Famedic.';

        $seoInstruction = in_array('seo', $includeBlocks, true)
            ? 'Genera también "seo_title" (máximo 60 caracteres, claro y atractivo para Google) y "seo_description" (máximo 155 caracteres).'
            : 'Deja "seo_title" y "seo_description" como cadenas vacías.';

        $validIcons = implode(', ', array_keys(HealthEducationIcons::ICONS));

        $user = <<<PROMPT
Tema o título guía: {$topic}
Categoría del blog: {$categoryName}
Público objetivo: {$audienceLabel}
Tono editorial: {$toneLabel}
Extensión deseada: {$lengthGuide}

Reglas de estilo humano:
{$rulesText}

Estructura de bloques solicitada:
{$blocksGuideText}

{$productSection}

Notas o enfoque propio del editor:
{$editorNotes}

{$seoInstruction}

Instrucciones de formato JSON para cada bloque en "blocks":
- Tipos permitidos en "type": heading, paragraph, list, quote, steps, highlights, cta.
- Para cada bloque llena SOLO los campos que corresponden a su tipo y deja los demás en "" (o [] para arreglos, y 2 para level):
  * heading: level (2 o 3) y text (encabezado sin numeración artificial).
  * paragraph: text (1 párrafo bien redactado; puede incluir **negritas** puntuales).
  * list: style ("unordered" u "ordered") y list_items (lista de elementos claros).
  * quote: text (cita o consejo destacado) y cite (fuente breve u "").
  * steps: title (título de la sección) y step_items (objetos con title, text e icon).
  * highlights: title (título breve) y highlight_items (3 objetos con text <= 180 caracteres e icon).
  * cta: text ("Título breve: invitación clara de 1 frase") y label (texto del botón, ej. "Ver estudio en Famedic").
- Iconos válidos para step_items y highlight_items: {$validIcons}.
- "title": título editorial atractivo y humano (máximo 120 caracteres).
- "excerpt": resumen natural de 1–2 frases para tarjetas y portada (máximo 280 caracteres).
PROMPT;

        $text = ['type' => 'string'];
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'title' => $text,
                'excerpt' => $text,
                'seo_title' => $text,
                'seo_description' => $text,
                'blocks' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'type' => [
                                'type' => 'string',
                                'enum' => ['heading', 'paragraph', 'list', 'quote', 'steps', 'highlights', 'cta'],
                            ],
                            'level' => ['type' => 'integer'],
                            'title' => $text,
                            'text' => $text,
                            'cite' => $text,
                            'style' => $text,
                            'label' => $text,
                            'list_items' => ['type' => 'array', 'items' => $text],
                            'step_items' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'properties' => [
                                        'title' => $text,
                                        'text' => $text,
                                        'icon' => $text,
                                    ],
                                    'required' => ['title', 'text', 'icon'],
                                ],
                            ],
                            'highlight_items' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'additionalProperties' => false,
                                    'properties' => [
                                        'text' => $text,
                                        'icon' => $text,
                                    ],
                                    'required' => ['text', 'icon'],
                                ],
                            ],
                        ],
                        'required' => [
                            'type',
                            'level',
                            'title',
                            'text',
                            'cite',
                            'style',
                            'label',
                            'list_items',
                            'step_items',
                            'highlight_items',
                        ],
                    ],
                ],
            ],
            'required' => ['title', 'excerpt', 'seo_title', 'seo_description', 'blocks'],
        ];

        $result = $this->call(
            schemaName: 'blog_full_article',
            user: $user,
            schema: $schema,
            logContext: [
                'task' => 'full_article',
                'audience' => $audience,
                'tone' => $tone,
                'length' => $length,
                'has_product' => $productContext['target'] !== null,
            ],
            systemPrompt: self::FULL_ARTICLE_SYSTEM_PROMPT,
            temperature: 0.7,
            timeoutSeconds: min(90, max(30, (int) config('services.openai.timeout', 90))),
        );

        $wantSeo = in_array('seo', $includeBlocks, true);
        $wantCta = in_array('cta', $includeBlocks, true);
        $blocks = $this->normalizeGeneratedBlocks(
            rawBlocks: is_array($result['blocks'] ?? null) ? $result['blocks'] : [],
            ctaTarget: $productContext['target'],
            productLabel: $productContext['label'],
            wantCta: $wantCta,
        );

        return [
            'title' => Str::limit($this->clean($result['title'] ?? '', 240) ?: $topic, 180, ''),
            'excerpt' => Str::limit($this->clean($result['excerpt'] ?? '', 600), 300, ''),
            'seo_title' => $wantSeo ? Str::limit($this->clean($result['seo_title'] ?? '', 200), 70, '') : '',
            'seo_description' => $wantSeo ? Str::limit($this->clean($result['seo_description'] ?? '', 400), 170, '') : '',
            'blocks' => $blocks,
        ];
    }

    /**
     * @param  mixed  $product
     * @return array{target: array<string, mixed>|null, label: string, meta: string, href: string}
     */
    private function resolveProductContext(mixed $product): array
    {
        if (! is_array($product)) {
            return ['target' => null, 'label' => '', 'meta' => '', 'href' => ''];
        }

        $candidateTarget = null;
        if (is_array($product['target'] ?? null)) {
            $candidateTarget = $product['target'];
        } elseif (is_string($product['kind'] ?? null) && $product['kind'] !== '') {
            $kind = $product['kind'];
            $candidateTarget = match ($kind) {
                'laboratory_test' => ['type' => 'laboratory_test', 'id' => $product['id'] ?? $product['value'] ?? null],
                'laboratory_category' => [
                    'type' => 'laboratory_category',
                    'brand' => $product['brand'] ?? null,
                    'category_id' => $product['category_id'] ?? $product['value'] ?? null,
                ],
                'laboratory_brand' => ['type' => 'laboratory_brand', 'brand' => $product['brand'] ?? $product['value'] ?? null],
                'membership' => ['type' => 'membership'],
                'landing' => ['type' => 'landing', 'link_id' => $product['link_id'] ?? $product['id'] ?? $product['value'] ?? null],
                'path' => ['type' => 'path', 'path' => $product['path'] ?? $product['url'] ?? $product['value'] ?? null],
                default => null,
            };
        }

        $normalizedTarget = null;
        $resolved = null;
        if (is_array($candidateTarget)) {
            try {
                $normalizedTarget = $this->destinations->normalize($candidateTarget);
                $resolved = $this->destinations->resolve($normalizedTarget);
            } catch (InvalidArgumentException) {
                $normalizedTarget = null;
                $resolved = null;
            }
        }

        return [
            'target' => $normalizedTarget,
            'label' => $this->clean($product['label'] ?? ($resolved['description'] ?? ''), 200),
            'meta' => $this->clean($product['meta'] ?? ($resolved['type_label'] ?? ''), 200),
            'href' => $this->clean($resolved['href'] ?? ($product['href'] ?? ($product['url'] ?? '')), 255),
        ];
    }

    /**
     * Convierte los bloques devueltos por OpenAI al formato exacto que exige
     * BlogContentValidator y BlockEditor.
     *
     * @param  array<int, mixed>  $rawBlocks
     * @param  array<string, mixed>|null  $ctaTarget
     * @return list<array{id: string, type: string, data: array<string, mixed>}>
     */
    private function normalizeGeneratedBlocks(array $rawBlocks, ?array $ctaTarget, string $productLabel, bool $wantCta): array
    {
        $blocks = [];
        $hasCta = false;
        $effectiveCtaTarget = $ctaTarget ?? ($wantCta ? ['type' => 'membership'] : null);

        foreach ($rawBlocks as $raw) {
            if (! is_array($raw) || count($blocks) >= 40) {
                continue;
            }

            $type = is_string($raw['type'] ?? null) ? $raw['type'] : '';

            if ($type === 'heading') {
                $text = $this->clean($raw['text'] ?? '', 200);
                if ($text === '') {
                    continue;
                }
                $level = (int) ($raw['level'] ?? 2);
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'heading',
                    'data' => [
                        'text' => $text,
                        'level' => in_array($level, [2, 3, 4], true) ? $level : 2,
                    ],
                ];

                continue;
            }

            if ($type === 'paragraph') {
                $text = Str::limit(trim(strip_tags((string) ($raw['text'] ?? ''))), 20000, '');
                if ($text === '') {
                    continue;
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'paragraph',
                    'data' => ['text' => $text],
                ];

                continue;
            }

            if ($type === 'list') {
                $items = collect(is_array($raw['list_items'] ?? null) ? $raw['list_items'] : [])
                    ->map(fn ($item) => $this->clean($item, 1000))
                    ->filter()
                    ->take(20)
                    ->values()
                    ->all();
                if ($items === []) {
                    continue;
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'list',
                    'data' => [
                        'style' => ($raw['style'] ?? 'unordered') === 'ordered' ? 'ordered' : 'unordered',
                        'items' => $items,
                    ],
                ];

                continue;
            }

            if ($type === 'quote') {
                $text = $this->clean($raw['text'] ?? '', 2000);
                if ($text === '') {
                    continue;
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'quote',
                    'data' => [
                        'text' => $text,
                        'cite' => $this->clean($raw['cite'] ?? '', 200),
                    ],
                ];

                continue;
            }

            if ($type === 'steps') {
                $items = collect(is_array($raw['step_items'] ?? null) ? $raw['step_items'] : [])
                    ->filter(fn ($item) => is_array($item))
                    ->map(fn (array $item) => [
                        'icon' => HealthEducationIcons::icon(is_string($item['icon'] ?? null) ? $item['icon'] : null),
                        'title' => $this->clean($item['title'] ?? '', 160),
                        'text' => $this->clean($item['text'] ?? '', 1000),
                        'media_id' => null,
                        'alt' => '',
                    ])
                    ->filter(fn (array $item) => $item['title'] !== '')
                    ->take(BlogContentValidator::MAX_STEPS)
                    ->values()
                    ->all();
                if ($items === []) {
                    continue;
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'steps',
                    'data' => [
                        'title' => $this->clean($raw['title'] ?? '', 200),
                        'numbered' => true,
                        'items' => $items,
                    ],
                ];

                continue;
            }

            if ($type === 'highlights') {
                $items = collect(is_array($raw['highlight_items'] ?? null) ? $raw['highlight_items'] : [])
                    ->filter(fn ($item) => is_array($item))
                    ->map(fn (array $item) => [
                        'icon' => HealthEducationIcons::icon(is_string($item['icon'] ?? null) ? $item['icon'] : null),
                        'text' => $this->clean($item['text'] ?? '', 200),
                    ])
                    ->filter(fn (array $item) => $item['text'] !== '')
                    ->take(BlogContentValidator::MAX_HIGHLIGHTS)
                    ->values()
                    ->all();
                if ($items === []) {
                    continue;
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'highlights',
                    'data' => [
                        'title' => $this->clean($raw['title'] ?? '', 200),
                        'items' => $items,
                    ],
                ];

                continue;
            }

            if ($type === 'cta' && $wantCta && $effectiveCtaTarget !== null && ! $hasCta) {
                $label = $this->clean($raw['label'] ?? '', 80) ?: ($productLabel !== '' ? 'Ver en Famedic' : 'Conocer Famedic');
                $text = $this->clean($raw['text'] ?? '', 300);
                if ($text === '' && $productLabel !== '') {
                    $text = $productLabel.': consulta disponibilidad, requisitos y agenda en línea desde Famedic.';
                }
                $blocks[] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'cta',
                    'data' => [
                        'label' => $label,
                        'text' => Str::limit($text, 300, ''),
                        'target' => $effectiveCtaTarget,
                    ],
                ];
                $hasCta = true;
            }
        }

        if ($wantCta && $effectiveCtaTarget !== null && ! $hasCta) {
            $fallbackText = $productLabel !== ''
                ? Str::limit($productLabel.': revisa requisitos y disponibilidad en Famedic.', 300, '')
                : 'Cuida tu salud con prevención: consulta estudios de laboratorio y atención médica en Famedic.';
            $blocks[] = [
                'id' => (string) Str::uuid(),
                'type' => 'cta',
                'data' => [
                    'label' => $productLabel !== '' ? 'Ver en Famedic' : 'Conocer servicios',
                    'text' => $fallbackText,
                    'target' => $effectiveCtaTarget,
                ],
            ];
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $logContext
     * @return array<string, mixed>
     */
    private function call(
        string $schemaName,
        string $user,
        array $schema,
        array $logContext,
        ?string $systemPrompt = null,
        float $temperature = 0.5,
        ?int $timeoutSeconds = null,
    ): array {
        if (! $this->isAvailable()) {
            throw new BlogAiException('La IA no está configurada: falta OPENAI_API_KEY en el servidor.', 503);
        }

        try {
            return $this->client->chatCompletion(
                messages: [
                    ['role' => 'system', 'content' => $systemPrompt ?? self::SYSTEM_PROMPT],
                    ['role' => 'user', 'content' => $user],
                ],
                model: config('services.openai.model'),
                jsonSchema: $schema,
                schemaName: $schemaName,
                temperature: $temperature,
                timeoutSeconds: $timeoutSeconds ?? min(60, max(10, (int) config('services.openai.timeout', 60))),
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
