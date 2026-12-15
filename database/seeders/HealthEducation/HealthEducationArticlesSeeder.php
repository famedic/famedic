<?php

namespace Database\Seeders\HealthEducation;

use App\Enums\BlogArticleStatus;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Services\Blog\BlogContentValidator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Artículos iniciales de Educación en Salud (idempotente por slug).
 */
class HealthEducationArticlesSeeder extends Seeder
{
    use SeedsHealthEducationMedia;

    public function run(): void
    {
        $this->call(HealthEducationTopicsSeeder::class);

        $author = BlogAuthorProfile::query()->updateOrCreate(
            ['slug' => 'equipo-medico-famedic'],
            [
                'display_name' => 'Equipo médico Famedic',
                'headline' => 'Contenido revisado por especialistas',
                'bio' => 'Médicos y especialistas de Famedic que comparten información confiable para cuidar tu salud y la de tu familia.',
                'is_active' => true,
            ],
        );

        foreach ($this->articles() as $definition) {
            $category = BlogCategory::query()->where('slug', $definition['topic'])->firstOrFail();
            $cover = $this->seedImage($definition['cover']);

            $blocks = $this->withIds($definition['slug'], array_map(
                fn (array $block) => $this->resolveImages($block),
                $definition['blocks'],
            ));

            $publishedAt = Carbon::parse($definition['date'].' 09:00:00', config('app.timezone'));

            $article = BlogArticle::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'title' => $definition['title'],
                    'excerpt' => $definition['excerpt'],
                    'cover_media_id' => $cover->id,
                    'cover_alt' => $definition['cover_alt'],
                    'blog_author_profile_id' => $author->id,
                    'blog_category_id' => $category->id,
                    'content' => ['version' => 1, 'blocks' => $blocks],
                    'seo_title' => mb_substr($definition['title'], 0, 70),
                    'seo_description' => mb_substr($definition['excerpt'], 0, 170),
                    'status' => BlogArticleStatus::Published,
                    'published_at' => $publishedAt,
                    'first_published_at' => $publishedAt,
                ],
            );

            $article->media()->sync(array_values(array_unique(array_filter([
                $cover->id,
                ...app(BlogContentValidator::class)->mediaIds($blocks),
            ]))));
        }
    }

    /** Sustituye "image" => nombre por media_id real en los pasos. */
    private function resolveImages(array $block): array
    {
        if ($block['type'] === 'steps') {
            $block['data']['items'] = array_map(function (array $item) {
                $image = $item['image'] ?? null;
                unset($item['image']);

                return [
                    'icon' => $item['icon'],
                    'title' => $item['title'],
                    'text' => $item['text'],
                    'media_id' => $image ? $this->seedImage($image)->id : null,
                    'alt' => $item['alt'] ?? '',
                ];
            }, $block['data']['items']);
            $block['data']['numbered'] ??= true;
            $block['data']['title'] ??= '';
        }

        return $block;
    }

    private function withIds(string $slug, array $blocks): array
    {
        return array_values(array_map(
            fn (array $block, int $i) => ['id' => substr(md5($slug), 0, 8).'-'.$i, ...$block],
            $blocks,
            array_keys($blocks),
        ));
    }

    private static function p(string $text): array
    {
        return ['type' => 'paragraph', 'data' => ['text' => $text]];
    }

    private static function h(string $text, int $level = 2): array
    {
        return ['type' => 'heading', 'data' => ['text' => $text, 'level' => $level]];
    }

    private static function ul(array $items): array
    {
        return ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => $items]];
    }

    private static function highlights(string $title, array $items): array
    {
        return ['type' => 'highlights', 'data' => ['title' => $title, 'items' => array_map(fn ($i) => ['icon' => $i[0], 'text' => $i[1]], $items)]];
    }

    private static function steps(string $title, array $items): array
    {
        return ['type' => 'steps', 'data' => ['title' => $title, 'numbered' => true, 'items' => array_map(fn ($i) => [
            'icon' => $i[0], 'title' => $i[1], 'text' => $i[2], 'image' => $i[3] ?? null, 'alt' => $i[4] ?? '',
        ], $items)]];
    }

    private static function cta(string $label, string $text, ?array $target = null): array
    {
        return ['type' => 'cta', 'data' => ['label' => $label, 'text' => $text, 'target' => $target ?? ['type' => 'membership']]];
    }

    public function articles(): array
    {
        return [
            [
                'slug' => 'la-importancia-de-los-chequeos-medicos',
                'topic' => 'prevencion',
                'date' => '2025-04-03',
                'title' => 'La importancia de los chequeos médicos',
                'excerpt' => 'Detectar a tiempo posibles problemas de salud puede marcar una gran diferencia en tu calidad de vida.',
                'cover' => 'chequeos-medicos',
                'cover_alt' => 'Médico conversando con una paciente durante un chequeo',
                'blocks' => [
                    self::p('Realizarse chequeos médicos de manera periódica es una de las mejores formas de cuidar tu salud. Muchas enfermedades no presentan síntomas en sus primeras etapas, por lo que la **detección temprana** permite recibir tratamiento oportuno y prevenir complicaciones.'),
                    self::highlights('¿Por qué son importantes?', [
                        ['heart-pulse', 'Detectan enfermedades a tiempo.'],
                        ['shield-check', 'Previenen complicaciones futuras.'],
                        ['users', 'Te ayudan a mantener una mejor calidad de vida.'],
                    ]),
                    self::h('¿Con qué frecuencia debo hacerme un chequeo?'),
                    self::p('La frecuencia depende de tu edad, tu historial médico y factores de riesgo. En general, se recomienda:'),
                    self::ul([
                        '**Adultos sanos:** al menos una vez al año.',
                        '**Personas con factores de riesgo:** según la recomendación de tu médico.',
                        '**Mujeres:** incluir estudios ginecológicos y, a partir de cierta edad, mastografía.',
                        '**Hombres:** revisión de salud general y, en etapa adulta, evaluación de próstata.',
                    ]),
                    self::h('¿Qué incluye un chequeo básico?'),
                    self::p('Un chequeo general suele incluir la toma de presión arterial, peso y talla, y estudios de laboratorio como **biometría hemática, química sanguínea, perfil de lípidos y examen general de orina**. Tu médico puede sumar otros estudios según tus antecedentes.'),
                    self::cta('Agendar ahora', 'Agenda tu chequeo: consulta con un especialista y mantén el control de tu salud.'),
                ],
            ],
            [
                'slug' => '5-habitos-para-una-vida-mas-saludable',
                'topic' => 'bienestar',
                'date' => '2025-04-12',
                'title' => '5 hábitos para una vida más saludable',
                'excerpt' => 'Pequeños cambios en tu rutina diaria pueden mejorar tu energía, prevenir enfermedades y aumentar tu bienestar general.',
                'cover' => 'habitos-saludables',
                'cover_alt' => 'Mujer respirando profundamente al aire libre',
                'blocks' => [
                    self::p('Llevar un estilo de vida saludable no tiene que ser complicado. Adoptar hábitos sencillos y constantes puede **marcar una gran diferencia** en tu salud física y mental. Aquí te compartimos **5 hábitos clave** que puedes comenzar hoy.'),
                    self::steps('', [
                        ['apple', 'Mantén una alimentación equilibrada', 'Incluye frutas, verduras, proteínas y granos integrales. Una dieta variada te brinda la energía y los nutrientes que tu cuerpo necesita.', 'paso-alimentacion', 'Plato con ensalada saludable'],
                        ['run', 'Realiza actividad física', 'Muévete al menos 30 minutos al día. Puedes caminar, andar en bicicleta, entrenar en casa o practicar tu deporte favorito.', 'paso-actividad', 'Persona amarrándose los tenis para hacer ejercicio'],
                        ['bed', 'Duerme lo suficiente', 'Procura dormir entre 7 y 9 horas por noche. Un buen descanso mejora tu estado de ánimo, concentración y sistema inmunológico.', 'paso-descanso', 'Mujer durmiendo tranquilamente'],
                        ['droplet', 'Mantente bien hidratado', 'Bebe suficiente agua durante el día. La hidratación ayuda al buen funcionamiento de tus órganos, mejora tu energía y cuida tu piel.', 'paso-hidratacion', 'Vaso de agua'],
                        ['lotus', 'Cuida tu salud mental', 'Dedica tiempo a actividades que disfrutes, maneja el estrés y mantén relaciones positivas. Tu bienestar emocional también es parte de una vida saludable.', 'paso-salud-mental', 'Mujer escuchando música con audífonos'],
                    ]),
                    self::cta('Agenda una cita', 'Cuida tu salud de forma integral: realiza chequeos médicos periódicos y consulta con un especialista.'),
                ],
            ],
            [
                'slug' => 'como-reducir-el-estres-en-tu-dia-a-dia',
                'topic' => 'salud-mental',
                'date' => '2025-04-08',
                'title' => 'Cómo reducir el estrés en tu día a día',
                'excerpt' => 'Estrategias simples y efectivas que puedes aplicar para mantener la calma, mejorar tu bienestar y sentirte con más energía.',
                'cover' => 'reducir-estres',
                'cover_alt' => 'Mujer relajada con los ojos cerrados en un parque',
                'blocks' => [
                    self::p('El estrés es una respuesta natural del cuerpo ante las demandas diarias, pero cuando se mantiene por mucho tiempo puede afectar tu salud física y emocional. La buena noticia es que existen hábitos sencillos que te ayudan a manejarlo y recuperar el equilibrio.'),
                    self::h('5 estrategias efectivas para reducir el estrés'),
                    self::steps('', [
                        ['lotus', 'Practica la respiración consciente', 'Dedica unos minutos a respirar profundo y de forma lenta. Ayuda a relajar tu cuerpo y a calmar tu mente.', 'paso-respiracion', 'Mujer respirando profundamente'],
                        ['run', 'Mantente activo', 'La actividad física libera tensión, mejora tu estado de ánimo y te da más energía. Puede ser caminar, andar en bicicleta o tu ejercicio favorito.', 'paso-actividad', 'Persona preparándose para hacer ejercicio'],
                        ['calendar', 'Organiza tu tiempo', 'Prioriza tus actividades, establece metas realistas y evita la sobrecarga. Una buena planificación te da control y tranquilidad.', 'paso-organiza', 'Agenda abierta con una taza de café'],
                        ['bed', 'Cuida tu descanso', 'Dormir entre 7 y 9 horas te ayuda a recuperarte, mejora tu concentración y te hace más resiliente ante el estrés.', 'paso-descanso', 'Mujer descansando'],
                        ['users', 'Conéctate con lo que te hace bien', 'Dedica tiempo a actividades que disfrutes, como leer, escuchar música, estar con tu familia o practicar un pasatiempo. También es importante pedir apoyo cuando lo necesites.', 'paso-familia', 'Familia sonriendo en casa'],
                    ]),
                    self::cta('Agenda una cita', 'Tu salud mental también importa: si el estrés es constante o afecta tu bienestar, consulta con un especialista.'),
                ],
            ],
            [
                'slug' => 'alimentacion-saludable-claves-para-tu-bienestar',
                'topic' => 'nutricion',
                'date' => '2025-04-04',
                'title' => 'Alimentación saludable: claves para tu bienestar',
                'excerpt' => 'Comer bien no significa hacer dietas estrictas: descubre cómo armar un plato equilibrado y sostenible.',
                'cover' => 'alimentacion-saludable',
                'cover_alt' => 'Tazón de ensalada con aguacate, jitomate y quinoa',
                'blocks' => [
                    self::p('Una alimentación saludable te da energía, fortalece tu sistema inmunológico y ayuda a prevenir enfermedades como la diabetes, la hipertensión y el sobrepeso. La clave está en el **equilibrio y la constancia**, no en prohibiciones.'),
                    self::highlights('Beneficios de comer bien', [
                        ['heart-pulse', 'Cuida tu corazón y tu presión arterial.'],
                        ['sun', 'Te da energía durante todo el día.'],
                        ['shield-check', 'Fortalece tus defensas.'],
                    ]),
                    self::h('Arma un plato equilibrado'),
                    self::ul([
                        '**La mitad del plato:** verduras y frutas de distintos colores.',
                        '**Un cuarto:** proteínas como pollo, pescado, huevo o leguminosas.',
                        '**Un cuarto:** cereales integrales como arroz integral, avena o tortilla de maíz.',
                        '**Agua simple** como bebida principal.',
                    ]),
                    self::h('Pequeños cambios que suman'),
                    self::p('Reduce el consumo de azúcares, refrescos y alimentos ultraprocesados, prefiere preparaciones al horno o a la plancha y planea tus comidas de la semana. Si tienes alguna condición de salud, consulta a un especialista en nutrición.'),
                    self::cta('Agendar consulta', 'Recibe orientación personalizada sobre tu alimentación con un especialista.'),
                ],
            ],
            [
                'slug' => 'como-mantener-una-presion-arterial-saludable',
                'topic' => 'salud-general',
                'date' => '2025-03-28',
                'title' => 'Cómo mantener una presión arterial saludable',
                'excerpt' => 'La hipertensión suele no dar síntomas. Conoce los valores normales y los hábitos que te ayudan a controlarla.',
                'cover' => 'presion-arterial',
                'cover_alt' => 'Médico tomando la presión arterial a un paciente',
                'blocks' => [
                    self::p('La presión arterial alta, o **hipertensión**, es conocida como el “enemigo silencioso” porque muchas veces no presenta síntomas. Con el tiempo puede dañar el corazón, los riñones y los vasos sanguíneos, por eso es importante medirla con regularidad.'),
                    self::highlights('Valores de referencia', [
                        ['heart-pulse', 'Normal: menos de 120/80 mmHg.'],
                        ['clipboard', 'Elevada: 120–129 / menos de 80 mmHg.'],
                        ['stethoscope', 'Hipertensión: 130/80 mmHg o más.'],
                    ]),
                    self::h('Hábitos que ayudan a controlarla'),
                    self::steps('', [
                        ['apple', 'Reduce la sal', 'Limita los alimentos procesados y embutidos, y evita agregar sal extra a tus comidas.', null],
                        ['run', 'Muévete a diario', 'Camina, nada o anda en bicicleta al menos 150 minutos a la semana.', null],
                        ['droplet', 'Modera el alcohol y evita el tabaco', 'Ambos elevan la presión arterial y aumentan el riesgo cardiovascular.', null],
                        ['calendar', 'Mide tu presión con regularidad', 'Llévala en un registro y compártelo con tu médico en cada consulta.', null],
                    ]),
                    self::cta('Agendar ahora', 'Revisa tu presión arterial con un especialista y recibe un plan de cuidado.'),
                ],
            ],
            [
                'slug' => 'como-prepararte-para-tus-estudios-de-laboratorio',
                'topic' => 'estudios-y-laboratorio',
                'date' => '2025-03-20',
                'title' => 'Cómo prepararte para tus estudios de laboratorio',
                'excerpt' => 'Una buena preparación hace que tus resultados sean más confiables. Te explicamos lo esencial antes de tu toma de muestra.',
                'cover' => 'estudios-laboratorio',
                'cover_alt' => 'Químico de laboratorio sosteniendo tubos de muestra',
                'blocks' => [
                    self::p('Los estudios de laboratorio ayudan a tu médico a conocer tu estado de salud, detectar enfermedades y dar seguimiento a tratamientos. Seguir las indicaciones de preparación evita resultados alterados y repeticiones innecesarias.'),
                    self::highlights('Antes de tu cita', [
                        ['clipboard', 'Revisa las indicaciones específicas de cada estudio.'],
                        ['droplet', 'Respeta el ayuno indicado (agua simple sí está permitida).'],
                        ['calendar', 'Acude temprano y con identificación.'],
                    ]),
                    self::h('Recomendaciones generales'),
                    self::ul([
                        '**Ayuno de 8 a 12 horas** para química sanguínea y perfil de lípidos.',
                        'Evita el ejercicio intenso y el alcohol 24 horas antes.',
                        'Informa al laboratorio si tomas algún medicamento.',
                        'Para el examen de orina, recolecta la **primera orina de la mañana** en un frasco estéril.',
                    ]),
                    self::p('Al recibir tus resultados, compártelos con tu médico: él los interpretará junto con tu historial clínico.'),
                    self::cta('Ver estudios', 'Agenda tus estudios de laboratorio con Famedic.', ['type' => 'path', 'path' => '/laboratory-brand-selection']),
                ],
            ],
            [
                'slug' => 'cuidados-esenciales-para-la-salud-de-tus-hijos',
                'topic' => 'salud-infantil',
                'date' => '2025-03-14',
                'title' => 'Cuidados esenciales para la salud de tus hijos',
                'excerpt' => 'Vacunas, revisiones pediátricas y hábitos saludables: lo que toda familia debe tener presente.',
                'cover' => 'salud-infantil',
                'cover_alt' => 'Pediatra revisando a una niña junto a su mamá',
                'blocks' => [
                    self::p('Los primeros años de vida son clave para el desarrollo físico, emocional y social. Las revisiones pediátricas periódicas permiten vigilar el crecimiento y detectar a tiempo cualquier problema.'),
                    self::highlights('Pilares de la salud infantil', [
                        ['shield-check', 'Esquema de vacunación completo.'],
                        ['stethoscope', 'Consultas pediátricas regulares.'],
                        ['apple', 'Alimentación balanceada y juego activo.'],
                    ]),
                    self::h('Recomendaciones para cada día'),
                    self::steps('', [
                        ['apple', 'Ofrece alimentos variados', 'Incluye frutas, verduras y agua simple; limita los dulces y bebidas azucaradas.', null],
                        ['run', 'Fomenta el juego activo', 'Al menos una hora diaria de actividad física y menos tiempo frente a pantallas.', null],
                        ['bed', 'Respeta sus horas de sueño', 'Las niñas y niños en edad escolar necesitan entre 9 y 12 horas de sueño.', null],
                        ['calendar', 'Lleva su cartilla al día', 'Revisa con el pediatra las vacunas y los controles de crecimiento.', null],
                    ]),
                    self::cta('Agendar consulta', 'Consulta con un especialista y lleva el control de la salud de tus hijos.'),
                ],
            ],
        ];
    }
}
