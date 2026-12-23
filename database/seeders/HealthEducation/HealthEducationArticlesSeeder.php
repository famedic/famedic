<?php

namespace Database\Seeders\HealthEducation;

use App\Enums\BlogArticleStatus;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Services\Blog\BlogContentValidator;
use Illuminate\Database\Seeder;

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

            // Fecha reciente relativa al momento de ejecutar el seeder (siempre dentro de los últimos 35 días).
            $publishedAt = now(config('app.timezone'))->subDays((int) $definition['days_ago'])->setTime(9, 0);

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
                    'seo_title' => mb_substr($definition['seo_title'] ?? $definition['title'], 0, 70),
                    'seo_description' => mb_substr($definition['seo_description'] ?? $definition['excerpt'], 0, 170),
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

    private static function ol(array $items): array
    {
        return ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => $items]];
    }

    private static function quote(string $text, string $cite = ''): array
    {
        return ['type' => 'quote', 'data' => ['text' => $text, 'cite' => $cite]];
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
                'days_ago' => 14,
                'title' => 'La importancia de los chequeos médicos',
                'excerpt' => 'Muchas enfermedades avanzan sin síntomas. Conoce qué incluye un chequeo, cada cuánto hacerlo según tu edad y cómo prepararte para aprovechar tu consulta.',
                'cover' => 'chequeos-medicos',
                'cover_alt' => 'Médico conversando con una paciente durante un chequeo',
                'seo_title' => 'Chequeos médicos: qué incluyen y cada cuánto hacerlos',
                'seo_description' => 'Descubre por qué los chequeos médicos ayudan a detectar enfermedades a tiempo, qué estudios incluyen y con qué frecuencia hacerlos según tu edad.',
                'blocks' => [
                    self::p('Realizarse chequeos médicos de manera periódica es una de las mejores formas de cuidar tu salud. Muchas enfermedades, como la diabetes, la hipertensión o el colesterol alto, no presentan síntomas en sus primeras etapas, por lo que la **detección temprana** permite recibir tratamiento oportuno y prevenir complicaciones. Además, el chequeo es una oportunidad para conversar con tu médico sobre tus hábitos, resolver dudas y definir juntos un plan de cuidado para el siguiente año.'),
                    self::highlights('¿Por qué son importantes?', [
                        ['heart-pulse', 'Detectan enfermedades a tiempo.'],
                        ['shield-check', 'Previenen complicaciones futuras.'],
                        ['users', 'Te ayudan a mantener una mejor calidad de vida.'],
                    ]),
                    self::h('¿Con qué frecuencia debo hacerme un chequeo?'),
                    self::ul([
                        '**Adultos sanos:** al menos una vez al año.',
                        '**Personas con factores de riesgo:** según la recomendación de tu médico (antecedentes familiares, sobrepeso, tabaquismo o enfermedades previas).',
                        '**Mujeres:** incluir estudios ginecológicos y, a partir de cierta edad, mastografía.',
                        '**Hombres:** revisión de salud general y, en etapa adulta, evaluación de próstata.',
                        '**Niñas y niños:** controles pediátricos periódicos para vigilar crecimiento, desarrollo y vacunas.',
                    ]),
                    self::p('¿Qué incluye un chequeo básico? Un chequeo general suele incluir la toma de presión arterial, peso y talla, y estudios de laboratorio como **biometría hemática, química sanguínea, perfil de lípidos y examen general de orina**. Tu médico puede sumar otros estudios según tus antecedentes, como perfil tiroideo, hemoglobina glucosilada o estudios de imagen. Además del examen físico, la consulta es un buen momento para revisar tus hábitos, tus antecedentes familiares y cualquier síntoma que hayas notado desde tu última visita. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::steps('Estudios que suelen formar parte del chequeo', [
                        ['flask', 'Biometría hemática', 'Revisa glóbulos rojos, glóbulos blancos y plaquetas. Ayuda a detectar anemia, infecciones y otros trastornos de la sangre.'],
                        ['droplet', 'Química sanguínea', 'Mide, entre otros valores, la glucosa y el funcionamiento de los riñones. Suele requerir ayuno.'],
                        ['heart-pulse', 'Perfil de lípidos', 'Evalúa colesterol y triglicéridos, datos clave para conocer tu riesgo cardiovascular.'],
                        ['clipboard', 'Examen general de orina', 'Aporta información sobre riñones, vías urinarias y metabolismo.'],
                        ['stethoscope', 'Mediciones básicas en consulta', 'Presión arterial, peso, talla e índice de masa corporal ayudan a detectar cambios y a dar seguimiento año con año.'],
                    ]),
                    self::ol([
                        '**Cómo prepararte para tu chequeo — anota tus antecedentes:** enfermedades previas, cirugías, alergias y padecimientos en tu familia.',
                        '**Lleva la lista de medicamentos** y suplementos que tomas, con sus dosis.',
                        '**Pregunta si necesitas ayuno** para tus estudios de laboratorio.',
                        '**Prepara tus dudas** por escrito para no olvidarlas durante la consulta.',
                        '**Lleva resultados anteriores** si los tienes, para que tu médico compare cambios.',
                        '**Pregunta por tus siguientes pasos:** al terminar, pide que te expliquen qué significan los resultados y cuándo conviene volver.',
                    ]),
                    self::quote('Nota médica: los estudios de detección se eligen de forma individual. Tu médico es quien decide cuáles necesitas y con qué frecuencia, según tu edad, sexo y antecedentes.', 'Equipo médico Famedic'),
                    self::ul([
                        '**Preguntas frecuentes — ¿Si me siento bien, necesito un chequeo?** Sí. Precisamente porque muchas enfermedades no dan síntomas al inicio, el chequeo permite encontrar alteraciones antes de que causen molestias.',
                        '**¿Qué hago con mis resultados?** Compártelos con tu médico. Un valor fuera de rango no siempre significa enfermedad; se interpreta junto con tu historia clínica y otros estudios.',
                    ]),
                    self::cta('Agendar ahora', 'Agenda tu chequeo: consulta con un especialista y mantén el control de tu salud con la membresía médica de Famedic.'),
                ],
            ],
            [
                'slug' => '5-habitos-para-una-vida-mas-saludable',
                'topic' => 'bienestar',
                'days_ago' => 1,
                'title' => '5 hábitos para una vida más saludable',
                'excerpt' => 'Cinco hábitos sencillos (alimentación, movimiento, descanso, hidratación y bienestar emocional) con ideas prácticas para integrarlos a tu semana sin cambios radicales.',
                'cover' => 'habitos-saludables',
                'cover_alt' => 'Mujer respirando profundamente al aire libre',
                'seo_title' => '5 hábitos para una vida más saludable: guía práctica',
                'seo_description' => 'Alimentación, actividad física, sueño, hidratación y salud mental: cómo adoptar 5 hábitos saludables paso a paso y sostenerlos en el tiempo.',
                'blocks' => [
                    self::p('Llevar un estilo de vida saludable no tiene que ser complicado ni costoso. Adoptar hábitos sencillos y constantes puede **marcar una gran diferencia** en tu energía, tu estado de ánimo y en la prevención de enfermedades como la diabetes, la hipertensión o el sobrepeso. La clave no está en hacerlo perfecto desde el primer día, sino en avanzar poco a poco. Aquí te compartimos **5 hábitos clave** que puedes comenzar hoy, con ideas concretas para que se vuelvan parte de tu rutina.'),
                    self::highlights('Lo esencial en un vistazo', [
                        ['run', 'Al menos 30 minutos de actividad física al día.'],
                        ['bed', 'Entre 7 y 9 horas de sueño cada noche.'],
                        ['droplet', 'Agua simple como bebida principal.'],
                    ]),
                    self::steps('Los 5 hábitos, paso a paso', [
                        ['apple', 'Mantén una alimentación equilibrada', 'Llena la mitad de tu plato con frutas y verduras de temporada, agrega proteínas como pollo, huevo, pescado o frijoles y prefiere cereales integrales y tortilla de maíz. Reduce refrescos, frituras y alimentos ultraprocesados.', 'paso-alimentacion', 'Plato con ensalada saludable'],
                        ['run', 'Realiza actividad física', 'La recomendación general para adultos es acumular al menos 150 minutos de actividad moderada a la semana, unos 30 minutos casi todos los días. Caminar, subir escaleras, bailar o jugar con tus hijos también cuenta.', 'paso-actividad', 'Persona amarrándose los tenis para hacer ejercicio'],
                        ['bed', 'Duerme lo suficiente', 'Procura dormir entre 7 y 9 horas. Mantén horarios regulares, evita pantallas antes de dormir y deja la cafeína para la primera mitad del día. Un buen descanso mejora tu concentración y tus defensas.', 'paso-descanso', 'Mujer durmiendo tranquilamente'],
                        ['droplet', 'Mantente bien hidratado', 'Toma agua simple a lo largo del día y llévala contigo. Si haces ejercicio, hace calor o estás enfermo, tu cuerpo necesita más líquidos. Prefiere el agua sobre bebidas azucaradas.', 'paso-hidratacion', 'Vaso de agua'],
                        ['lotus', 'Cuida tu salud mental', 'Reserva tiempo para lo que disfrutas, convive con personas que te hacen bien y date pausas durante el día. Si el estrés, la tristeza o la ansiedad se vuelven constantes, pedir ayuda profesional es un acto de cuidado.', 'paso-salud-mental', 'Mujer escuchando música con audífonos'],
                    ]),
                    self::h('Cómo hacer que los cambios se mantengan'),
                    self::ul([
                        '**Empieza con un solo hábito** y súmale otro cuando el primero ya sea parte de tu rutina.',
                        '**Pon metas pequeñas y medibles**, como caminar 15 minutos después de comer o tomar un vaso de agua al despertar.',
                        '**Prepara tu entorno:** deja fruta a la mano, tenis junto a la puerta o una botella de agua en tu escritorio.',
                        '**Lleva un registro sencillo** en tu agenda o en el celular para ver tu avance semana a semana.',
                        '**Busca compañía:** hacer ejercicio o cocinar en familia hace más fácil mantener la constancia.',
                    ]),
                    self::quote('Un hábito pequeño que repites todos los días vale más que un cambio radical que abandonas en una semana.', 'Equipo médico Famedic'),
                    self::h('Preguntas frecuentes'),
                    self::ul([
                        '**¿Cuánto tiempo tarda en formarse un hábito?** No hay un número exacto: depende de la persona y del hábito. Lo importante es repetirlo con constancia y ajustar la meta si se vuelve difícil de cumplir.',
                        '**¿Puedo hacer ejercicio si paso mucho tiempo sentado?** Sí. Levántate y camina unos minutos cada hora, y suma caminatas cortas durante el día. Si tienes alguna condición de salud, consulta a tu médico antes de iniciar una rutina intensa.',
                        '**¿Con qué frecuencia debo revisar mi salud?** En general, se recomienda un chequeo al año para adultos sanos, o con la frecuencia que indique tu médico si tienes factores de riesgo.',
                    ]),
                    self::cta('Conoce la membresía', 'Salud integral todo el año: consulta con especialistas y da seguimiento a tus hábitos con la membresía médica de Famedic.'),
                ],
            ],
            [
                'slug' => 'como-reducir-el-estres-en-tu-dia-a-dia',
                'topic' => 'salud-mental',
                'days_ago' => 5,
                'title' => 'Cómo reducir el estrés en tu día a día',
                'excerpt' => 'Señales de que el estrés te está afectando, 5 estrategias prácticas para manejarlo y cuándo conviene buscar apoyo profesional.',
                'cover' => 'reducir-estres',
                'cover_alt' => 'Mujer relajada con los ojos cerrados en un parque',
                'seo_title' => 'Cómo reducir el estrés: 5 estrategias para tu día a día',
                'seo_description' => 'Aprende a reconocer las señales del estrés y aplica estrategias sencillas de respiración, actividad física, organización y descanso para recuperar el equilibrio.',
                'blocks' => [
                    self::p('El estrés es una respuesta natural del cuerpo ante las demandas diarias. En dosis moderadas puede ayudarte a concentrarte y resolver pendientes, pero cuando se mantiene por mucho tiempo puede afectar tu sueño, tu digestión, tu presión arterial y tu estado de ánimo. La buena noticia es que existen hábitos sencillos que te ayudan a manejarlo y recuperar el equilibrio. En este artículo te explicamos cómo reconocer sus señales y qué puedes hacer desde hoy. Identificar qué situaciones te generan más tensión, como la carga de trabajo, los problemas económicos o los conflictos personales, es el primer paso para elegir las estrategias que mejor funcionan para ti. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::h('Señales de que el estrés te está afectando'),
                    self::ul([
                        'Dificultad para dormir o despertar cansado.',
                        'Dolores de cabeza, tensión en cuello y hombros o molestias estomacales.',
                        'Irritabilidad, preocupación constante o dificultad para concentrarte.',
                        'Cambios en el apetito o ganas frecuentes de comer por ansiedad.',
                        'Sensación de estar siempre acelerado o sin energía.',
                    ]),
                    self::steps('5 estrategias efectivas para reducir el estrés', [
                        ['lotus', 'Practica la respiración consciente', 'Siéntate cómodo, inhala por la nariz contando hasta cuatro, sostén el aire un momento y exhala lentamente contando hasta seis. Repite durante tres a cinco minutos cuando notes tensión.', 'paso-respiracion', 'Mujer respirando profundamente'],
                        ['run', 'Mantente activo', 'La actividad física libera tensión y mejora tu estado de ánimo. Una caminata de 20 o 30 minutos, andar en bicicleta o estirarte en casa pueden hacer una diferencia notable.', 'paso-actividad', 'Persona preparándose para hacer ejercicio'],
                        ['calendar', 'Organiza tu tiempo', 'Anota tus pendientes, ordénalos por prioridad y divide las tareas grandes en pasos pequeños. Aprender a decir que no y delegar también evita la sobrecarga.', 'paso-organiza', 'Agenda abierta con una taza de café'],
                        ['bed', 'Cuida tu descanso', 'Dormir entre 7 y 9 horas te ayuda a recuperarte y te hace más resiliente. Evita revisar el celular en la cama y procura una rutina antes de dormir.', 'paso-descanso', 'Mujer descansando'],
                        ['users', 'Conéctate con lo que te hace bien', 'Dedica tiempo a leer, escuchar música, estar con tu familia o practicar un pasatiempo. Hablar de lo que sientes con alguien de confianza también aligera la carga.', 'paso-familia', 'Familia sonriendo en casa'],
                    ]),
                    self::h('Una pausa de 3 minutos para el trabajo'),
                    self::ol([
                        'Detente un momento y nota cómo está tu cuerpo: ¿tienes la mandíbula o los hombros tensos?',
                        'Respira lento y profundo tres veces, soltando el aire más despacio de lo que lo tomas.',
                        'Estira cuello y hombros, toma agua y regresa a tu actividad con más calma.',
                    ]),
                    self::quote('Nota médica: este artículo es informativo y no sustituye una valoración profesional. Si el estrés o la tristeza duran varias semanas, afectan tu vida diaria o tienes pensamientos de hacerte daño, busca apoyo de un profesional de salud mental o acude a urgencias.', 'Equipo médico Famedic'),
                    self::h('Preguntas frecuentes'),
                    self::ul([
                        '**¿Todo el estrés es malo?** No. Un nivel moderado de estrés puede motivarte. Se vuelve un problema cuando es intenso, dura mucho tiempo o interfiere con tu descanso, tu trabajo o tus relaciones.',
                        '**¿Cuándo debo buscar ayuda profesional?** Cuando las estrategias cotidianas no son suficientes, cuando sientes ansiedad o tristeza la mayor parte de los días, o cuando notas que el estrés afecta tu salud física.',
                    ]),
                    self::cta('Agenda una cita', 'Tu salud mental también importa: si el estrés es constante, consulta con un especialista a través de la membresía médica de Famedic.'),
                ],
            ],
            [
                'slug' => 'alimentacion-saludable-claves-para-tu-bienestar',
                'topic' => 'nutricion',
                'days_ago' => 9,
                'title' => 'Alimentación saludable: claves para tu bienestar',
                'excerpt' => 'Comer bien no significa hacer dietas estrictas: aprende a armar un plato equilibrado, leer etiquetas y planear tus comidas de la semana con alimentos de todos los días.',
                'cover' => 'alimentacion-saludable',
                'cover_alt' => 'Tazón de ensalada con aguacate, jitomate y quinoa',
                'seo_title' => 'Alimentación saludable: cómo armar un plato equilibrado',
                'seo_description' => 'Guía práctica de alimentación saludable: el plato equilibrado, cómo reducir azúcar, sal y ultraprocesados, y consejos para planear tus comidas de la semana.',
                'blocks' => [
                    self::p('Una alimentación saludable te da energía, fortalece tu sistema inmunológico y ayuda a prevenir enfermedades como la diabetes, la hipertensión y el sobrepeso. La clave está en el **equilibrio y la constancia**, no en prohibiciones ni en dietas de moda. Comer sano también puede ser rico, variado y con los alimentos que ya forman parte de la cocina mexicana, como frijoles, tortillas de maíz, nopales, calabacitas, jitomate, aguacate y frutas de temporada. No se trata de comer perfecto en cada comida, sino de que la mayor parte de lo que comes durante la semana sea nutritivo y te haga sentir bien. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::highlights('Beneficios de comer bien', [
                        ['heart-pulse', 'Cuida tu corazón y tu presión arterial.'],
                        ['sun', 'Te da energía durante todo el día.'],
                        ['shield-check', 'Fortalece tus defensas.'],
                    ]),
                    self::h('Arma un plato equilibrado'),
                    self::ul([
                        '**La mitad del plato:** verduras y frutas de distintos colores, de preferencia de temporada.',
                        '**Un cuarto:** proteínas como pollo, pescado, huevo o leguminosas (frijoles, lentejas, garbanzos).',
                        '**Un cuarto:** cereales integrales como arroz integral, avena o tortilla de maíz.',
                        '**Agua simple** como bebida principal.',
                    ]),
                    self::steps('Alimentos de todos los días que suman', [
                        ['apple', 'Leguminosas', 'Frijoles, lentejas y garbanzos aportan proteína, fibra y hierro, y son económicos. Combínalos con tortilla o arroz para obtener una proteína más completa, y prepáralos de preferencia sin exceso de grasa.'],
                        ['leaf', 'Frutas y verduras de temporada', 'Suelen ser más accesibles y frescas. Tenlas lavadas y listas para que sean tu primera opción de refrigerio.'],
                        ['sun', 'Grasas saludables', 'Aguacate, nueces y semillas en porciones moderadas ayudan a dar saciedad y sabor a tus platillos.'],
                        ['clipboard', 'Preparaciones sencillas', 'Prefiere cocinar al horno, a la plancha, al vapor o hervido, y modera los fritos y empanizados. Los caldos de verduras, los guisados con poco aceite y las salsas caseras son buenas opciones para el día a día.'],
                    ]),
                    self::ul([
                        '**Cambia el refresco por agua** simple o agua de fruta natural sin azúcar añadida.',
                        '**Revisa las etiquetas** y elige productos con menos azúcares añadidos, sodio y grasas saturadas.',
                        '**Sirve porciones moderadas** y come con calma, sin pantallas, para reconocer cuándo estás satisfecho.',
                        '**Planea tus comidas de la semana** y lleva refrigerios saludables al trabajo o a la escuela.',
                        '**Pequeños cambios que suman:** empieza por uno o dos y mantenlos varias semanas antes de agregar otros; así es más fácil que se vuelvan costumbre.',
                    ]),
                    self::quote('Nota de nutrición: si vives con diabetes, hipertensión, enfermedad renal, alergias alimentarias o estás embarazada, tu plan de alimentación debe adaptarse a tu caso. Consulta a un profesional de la salud antes de hacer cambios importantes.', 'Equipo médico Famedic'),
                    self::h('Preguntas frecuentes'),
                    self::ul([
                        '**¿Tengo que eliminar la tortilla o el pan?** No necesariamente. La tortilla de maíz y los cereales integrales pueden formar parte de una alimentación equilibrada en porciones adecuadas.',
                        '**¿Los jugos cuentan como fruta?** Es mejor comer la fruta entera, porque conserva su fibra y sacia más. Los jugos, incluso naturales, concentran azúcares y se toman con facilidad en grandes cantidades.',
                        '**¿Cómo sé si mis niveles de glucosa o colesterol están bien?** Con estudios de laboratorio como la química sanguínea y el perfil de lípidos, que tu médico interpreta junto con tu historial.',
                    ]),
                    self::cta('Ver estudios', 'Conoce tus niveles de glucosa y colesterol: agenda tus estudios de laboratorio con Famedic.', ['type' => 'path', 'path' => '/laboratory-brand-selection']),
                ],
            ],
            [
                'slug' => 'como-mantener-una-presion-arterial-saludable',
                'topic' => 'salud-general',
                'days_ago' => 20,
                'title' => 'Cómo mantener una presión arterial saludable',
                'excerpt' => 'La hipertensión suele no dar síntomas. Conoce los valores de referencia, cómo medir tu presión correctamente en casa y los hábitos que ayudan a mantenerla bajo control.',
                'cover' => 'presion-arterial',
                'cover_alt' => 'Médico tomando la presión arterial a un paciente',
                'seo_title' => 'Presión arterial saludable: valores, medición y hábitos',
                'seo_description' => 'Conoce los valores de referencia de la presión arterial, cómo medirla bien en casa y qué hábitos ayudan a prevenir y controlar la hipertensión.',
                'blocks' => [
                    self::p('La presión arterial alta, o **hipertensión**, es conocida como el “enemigo silencioso” porque muchas veces no presenta síntomas. Con el tiempo puede dañar el corazón, los riñones, el cerebro y los vasos sanguíneos, por eso es importante medirla con regularidad, incluso si te sientes bien. En México, la hipertensión es uno de los padecimientos crónicos más frecuentes en adultos, y muchas personas no saben que la tienen hasta que se la detectan en una revisión. Por eso, medirla de forma periódica y adoptar hábitos saludables son acciones sencillas que pueden prevenir complicaciones a largo plazo, como infartos, enfermedad renal o problemas de la vista. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::highlights('Valores de referencia', [
                        ['heart-pulse', 'Normal: menos de 120/80 mmHg.'],
                        ['clipboard', 'Elevada: 120–129 / menos de 80 mmHg.'],
                        ['stethoscope', 'Hipertensión: 130/80 mmHg o más.'],
                    ]),
                    self::ul([
                        '**Factores que pueden elevar la presión:**',
                        'Consumo elevado de sal y de alimentos ultraprocesados.',
                        'Sobrepeso, poca actividad física y estrés constante.',
                        'Tabaquismo y consumo excesivo de alcohol.',
                        'Antecedentes familiares de hipertensión y mayor edad.',
                        'Algunas enfermedades, como diabetes o problemas renales.',
                    ]),
                    self::steps('Hábitos que ayudan a controlarla', [
                        ['apple', 'Reduce la sal', 'Limita los alimentos procesados, embutidos, sopas instantáneas y botanas saladas, y evita agregar sal extra a tus comidas. Usa hierbas, ajo, limón o especias para dar sabor.'],
                        ['run', 'Muévete a diario', 'Camina, nada o anda en bicicleta al menos 150 minutos a la semana. Si llevas tiempo sin hacer ejercicio, empieza poco a poco.'],
                        ['leaf', 'Cuida tu alimentación y tu peso', 'Prioriza frutas, verduras, leguminosas y cereales integrales. Mantener un peso saludable ayuda a reducir la presión.'],
                        ['droplet', 'Modera el alcohol y evita el tabaco', 'Ambos elevan la presión arterial y aumentan el riesgo cardiovascular.'],
                        ['calendar', 'Mide tu presión con regularidad', 'Llévala en un registro y compártelo con tu médico en cada consulta. También puedes pedir que te la tomen en la farmacia o durante tus consultas de rutina.'],
                    ]),
                    self::h('Cómo medir tu presión en casa'),
                    self::ol([
                        'Evita cafeína, tabaco y ejercicio 30 minutos antes de la medición.',
                        'Descansa sentado 5 minutos, con la espalda apoyada y los pies en el piso.',
                        'Coloca el brazalete en el brazo descubierto, a la altura del corazón.',
                        'No hables durante la medición y toma dos lecturas con un minuto de diferencia.',
                        'Anota la fecha, la hora y los valores para mostrarlos a tu médico.',
                    ]),
                    self::quote('Nota médica: si ya tienes diagnóstico de hipertensión, no suspendas ni cambies tus medicamentos por tu cuenta. Si presentas dolor en el pecho, falta de aire, dolor de cabeza muy intenso, dificultad para hablar o debilidad en un lado del cuerpo, busca atención de urgencia.', 'Equipo médico Famedic'),
                    self::h('Preguntas frecuentes'),
                    self::ul([
                        '**¿La hipertensión se cura?** En la mayoría de los casos es una condición crónica que se controla con hábitos saludables y, cuando el médico lo indica, con medicamentos. El seguimiento constante es clave.',
                        '**¿Una sola medición alta significa que tengo hipertensión?** No necesariamente. La presión cambia a lo largo del día. El diagnóstico se basa en varias mediciones y en la valoración de tu médico.',
                    ]),
                    self::cta('Agendar ahora', 'Revisa tu presión arterial con un especialista y recibe un plan de cuidado con la membresía médica de Famedic.'),
                ],
            ],
            [
                'slug' => 'como-prepararte-para-tus-estudios-de-laboratorio',
                'topic' => 'estudios-y-laboratorio',
                'days_ago' => 27,
                'title' => 'Cómo prepararte para tus estudios de laboratorio',
                'excerpt' => 'Una buena preparación hace que tus resultados sean más confiables. Te explicamos el ayuno, qué evitar antes de la toma, cómo recolectar muestras de orina y qué hacer con tus resultados.',
                'cover' => 'estudios-laboratorio',
                'cover_alt' => 'Químico de laboratorio sosteniendo tubos de muestra',
                'seo_title' => 'Cómo prepararte para tus estudios de laboratorio',
                'seo_description' => 'Ayuno, medicamentos, ejercicio y recolección de muestras: guía clara para prepararte antes de tus estudios de laboratorio y obtener resultados confiables.',
                'blocks' => [
                    self::p('Los estudios de laboratorio ayudan a tu médico a conocer tu estado de salud, detectar enfermedades y dar seguimiento a tratamientos. Seguir las indicaciones de preparación evita resultados alterados y repeticiones innecesarias. Aunque cada prueba tiene sus propias indicaciones, hay recomendaciones generales que aplican a la mayoría de los estudios y que te ayudarán a llegar tranquilo a tu cita. Si te realizas estudios de seguimiento, procura hacerlos en condiciones similares a las anteriores, por ejemplo a la misma hora y con el mismo tiempo de ayuno, para que tu médico pueda comparar los resultados con mayor confianza. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::highlights('Antes de tu cita', [
                        ['clipboard', 'Revisa las indicaciones específicas de cada estudio.'],
                        ['droplet', 'Respeta el ayuno indicado (agua simple sí está permitida).'],
                        ['calendar', 'Acude temprano y con identificación.'],
                    ]),
                    self::p('**El ayuno: lo que sí y lo que no.** Algunos estudios, como la química sanguínea y el perfil de lípidos, requieren **ayuno de 8 a 12 horas**. Durante ese tiempo puedes tomar agua simple, pero evita café, té, jugos, refrescos y cualquier alimento. Si tienes dudas sobre cuántas horas ayunar, confírmalo con el laboratorio o con tu médico.'),
                    self::h('Recomendaciones generales'),
                    self::ul([
                        '**Ayuno de 8 a 12 horas** para química sanguínea y perfil de lípidos, salvo otra indicación.',
                        'Evita el ejercicio intenso y el alcohol 24 horas antes.',
                        'Procura dormir bien la noche anterior y acude sin prisa.',
                        'Informa al laboratorio si tomas algún medicamento.',
                        'Para el examen de orina, recolecta la **primera orina de la mañana** en un frasco estéril.',
                    ]),
                    self::steps('Preparación según el tipo de muestra', [
                        ['flask', 'Muestra de sangre', 'Usa ropa con mangas que puedas subir fácilmente. Después de la toma, presiona el sitio unos minutos y evita cargar cosas pesadas con ese brazo el resto del día.'],
                        ['droplet', 'Examen general de orina', 'Lávate las manos, recolecta la parte media del chorro en el frasco estéril y ciérralo bien. Entrégalo lo antes posible.'],
                        ['clipboard', 'Muestra de heces', 'Recolecta una pequeña cantidad con la cucharilla del recipiente, sin mezclarla con orina ni agua del sanitario, y sigue las indicaciones de conservación.'],
                        ['stethoscope', 'Estudios especiales', 'Algunas pruebas tienen indicaciones particulares de horario, dieta o suspensión temporal de medicamentos. Léelas con atención o pregunta antes de acudir.'],
                    ]),
                    self::ul([
                        '**El día de tu cita lleva:** tu orden médica o comprobante de compra.',
                        'Una identificación oficial.',
                        'La lista de medicamentos que tomas.',
                        'El frasco con la muestra, si tu estudio lo requiere.',
                        'Tus resultados anteriores, si el estudio es de seguimiento y el laboratorio o tu médico los solicitan.',
                    ]),
                    self::quote('Nota de laboratorio: no suspendas ningún medicamento por tu cuenta para hacerte un estudio. Si un fármaco puede interferir con los resultados, tu médico te indicará qué hacer.', 'Equipo médico Famedic'),
                    self::ul([
                        '**Preguntas frecuentes — ¿Puedo tomar agua durante el ayuno?** Sí, el agua simple está permitida y además facilita la toma de muestra. Evita cualquier otra bebida.',
                        '**¿Qué pasa si no cumplí el ayuno?** Avísalo al personal del laboratorio. En algunos casos será necesario reprogramar la toma para evitar resultados alterados.',
                        '**¿Quién debe interpretar mis resultados?** Tu médico. Al recibir tus resultados, compártelos con él: los interpretará junto con tu historial clínico y otros estudios.',
                    ]),
                    self::cta('Ver estudios', 'Agenda tus estudios de laboratorio con Famedic: elige tu laboratorio y consulta los paquetes disponibles.', ['type' => 'path', 'path' => '/laboratory-brand-selection']),
                ],
            ],
            [
                'slug' => 'cuidados-esenciales-para-la-salud-de-tus-hijos',
                'topic' => 'salud-infantil',
                'days_ago' => 35,
                'title' => 'Cuidados esenciales para la salud de tus hijos',
                'excerpt' => 'Vacunas, revisiones pediátricas, alimentación, sueño y señales de alerta: una guía práctica para cuidar la salud de niñas y niños en cada etapa.',
                'cover' => 'salud-infantil',
                'cover_alt' => 'Pediatra revisando a una niña junto a su mamá',
                'seo_title' => 'Salud infantil: cuidados esenciales para tus hijos',
                'seo_description' => 'Vacunas, consultas pediátricas, alimentación, sueño y señales de alerta: los cuidados esenciales para acompañar la salud y el desarrollo de tus hijos.',
                'blocks' => [
                    self::p('Los primeros años de vida son clave para el desarrollo físico, emocional y social. Las revisiones pediátricas periódicas permiten vigilar el crecimiento, resolver dudas de crianza y detectar a tiempo cualquier problema. Cada etapa trae necesidades distintas, pero hay cuidados básicos que acompañan a niñas y niños durante toda su infancia y que se pueden aplicar en casa todos los días. La participación de toda la familia, incluidos abuelos y cuidadores, hace más fácil mantener rutinas de alimentación, sueño e higiene que los niños disfruten y respeten. Si tienes dudas sobre tu caso particular, anótalas y coméntalas con un profesional de la salud, que podrá orientarte de acuerdo con tu edad, tus antecedentes y tus necesidades. Llevar un registro de tus hábitos y mediciones te ayudará a notar avances.'),
                    self::highlights('Pilares de la salud infantil', [
                        ['shield-check', 'Esquema de vacunación completo.'],
                        ['stethoscope', 'Consultas pediátricas regulares.'],
                        ['apple', 'Alimentación balanceada y juego activo.'],
                    ]),
                    self::p('**Vacunas y controles pediátricos.** Las vacunas protegen a tus hijos de enfermedades graves y también ayudan a proteger a su comunidad. La **Cartilla Nacional de Salud** registra las vacunas aplicadas y los controles de crecimiento y desarrollo. Llévala a cada consulta y pide al pediatra que revise si falta alguna dosis.'),
                    self::steps('Recomendaciones para cada día', [
                        ['apple', 'Ofrece alimentos variados', 'Incluye frutas, verduras y agua simple; limita los dulces, jugos y bebidas azucaradas. Comer en familia, sin pantallas, ayuda a crear una buena relación con la comida.'],
                        ['run', 'Fomenta el juego activo', 'Al menos una hora diaria de actividad física y menos tiempo frente a pantallas. Jugar al aire libre, andar en bicicleta o practicar un deporte cuentan.'],
                        ['bed', 'Respeta sus horas de sueño', 'Las niñas y niños en edad escolar necesitan entre 9 y 12 horas de sueño. Una rutina tranquila antes de dormir, con horarios regulares, facilita el descanso.'],
                        ['shield-check', 'Cuida su higiene', 'Enseña el lavado de manos antes de comer y después de ir al baño, y acompaña el cepillado de dientes al menos dos veces al día.'],
                        ['calendar', 'Lleva su cartilla al día', 'Revisa con el pediatra las vacunas y los controles de crecimiento.'],
                    ]),
                    self::h('Señales para consultar al pediatra'),
                    self::ul([
                        'Fiebre que no cede o que aparece en bebés menores de 3 meses.',
                        'Dificultad para respirar, labios morados o hundimiento de las costillas al respirar.',
                        'Decaimiento importante, somnolencia fuera de lo habitual o irritabilidad difícil de calmar.',
                        'Vómito o diarrea persistentes, o signos de deshidratación como boca seca y poca orina.',
                        'Cambios en su crecimiento o desarrollo que te preocupen.',
                        'Golpes fuertes en la cabeza, convulsiones o pérdida del conocimiento.',
                    ]),
                    self::quote('Nota pediátrica: no automediques a niñas y niños ni uses medicamentos de adultos. Las dosis dependen de la edad y el peso, así que consulta siempre a su pediatra.', 'Equipo médico Famedic'),
                    self::h('Preguntas frecuentes'),
                    self::ul([
                        '**¿Cada cuánto debe ir mi hijo al pediatra?** Depende de su edad. En el primer año las consultas suelen ser más frecuentes; después, el pediatra indicará la periodicidad de los controles.',
                        '**¿Qué hago si se atrasó una vacuna?** No es necesario reiniciar el esquema. Lleva la cartilla al pediatra o a tu centro de salud para poner al día las dosis pendientes.',
                        '**¿Cuánto tiempo de pantalla es recomendable?** Conviene limitarlo y priorizar el juego, la lectura y la convivencia. El pediatra puede orientarte según la edad de tu hijo.',
                    ]),
                    self::cta('Agendar consulta', 'Consulta con un especialista y lleva el control de la salud de tus hijos con la membresía médica de Famedic.'),
                ],
            ],
        ];
    }
}
