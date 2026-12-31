<?php

namespace App\Services;

use App\Models\HomePageArticle;
use App\Models\HomePagePackage;
use App\Models\HomePageReview;
use App\Models\HomePageSection;
use App\Models\HomePageSlide;
use App\Models\HomePageStudy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class HomePageContentService
{
    public static function defaultSections(): array
    {
        return [
            'header' => [
                'title' => 'Encabezado y Navegación',
                'content' => [
                    'brand_name' => 'Famedic',
                    'logo_image' => '/images/home-redesign/logo-famedic.svg',
                    'logo_url' => '/',
                    'login_label' => 'Inicia Sesión',
                    'login_url' => '/login',
                    'account_label' => 'Mi Cuenta',
                    'account_url' => '/home',
                    'nav_links' => [
                        ['label' => 'Laboratorios', 'url' => '/laboratory-brand-selection'],
                        ['label' => 'Orientación Médica', 'url' => '/medical-attention'],
                        ['label' => 'Farmacia', 'url' => '/online-pharmacy'],
                        ['label' => 'Comunidad', 'url' => '/comunidad'],
                        ['label' => 'Educación en Salud', 'url' => '/educacion-en-salud'],
                        ['label' => 'FAQ', 'url' => '#faq'],
                    ],
                ],
            ],
            'promo_search' => [
                'title' => 'Barra Promocional y Buscador',
                'content' => [
                    'promo_left' => 'HASTA 60% MENOS EN ESTUDIOS CLÍNICOS',
                    'promo_right' => 'REGÍSTRATE SIN COSTO',
                    'promo_right_url' => '/register',
                    'promo_left_url' => '',
                    'heading' => 'Descuentos reales en tus estudios de laboratorio.',
                    'heading_highlight' => 'Descuentos reales',
                    'search_placeholder' => 'Encuentra tu estudio…',
                    'search_button' => 'Buscar',
                    'search_action_url' => '',
                    'categories' => [
                        ['label' => 'Check ups', 'url' => '/laboratory-brand-selection?search=check+up', 'sort_order' => 1, 'is_active' => true, 'is_default' => true],
                        ['label' => 'De sangre', 'url' => '/laboratory-brand-selection?search=sangre', 'sort_order' => 2, 'is_active' => true, 'is_default' => false],
                        ['label' => 'De orina', 'url' => '/laboratory-brand-selection?search=orina', 'sort_order' => 3, 'is_active' => true, 'is_default' => false],
                        ['label' => 'Copro', 'url' => '/laboratory-brand-selection?search=copro', 'sort_order' => 4, 'is_active' => true, 'is_default' => false],
                        ['label' => 'Rayos X', 'url' => '/laboratory-brand-selection?search=rayos+x', 'sort_order' => 5, 'is_active' => true, 'is_default' => false],
                        ['label' => 'Resonancias', 'url' => '/laboratory-brand-selection?search=resonancia', 'sort_order' => 6, 'is_active' => true, 'is_default' => false],
                    ],
                ],
            ],
            'most_searched_header' => [
                'title' => 'Sección Los Más Buscados',
                'content' => [
                    'heading' => 'Los más buscados',
                    'view_all_label' => 'Ver todos',
                    'view_all_url' => '/laboratory-brand-selection',
                    'catalog_cta_label' => 'Ver catálogo de estudios →',
                    'catalog_cta_url' => '/laboratory-brand-selection',
                ],
            ],
            'coverage' => [
                'title' => 'Cobertura de Laboratorios',
                'content' => [
                    'badge' => 'Cobertura de Laboratorios',
                    'stat_number' => '+250',
                    'stat_label' => 'sucursales',
                    'heading' => "Presencia en
ciudades clave
de México",
                    'all_tab_label' => 'Todas',
                    'allied_labs_label' => 'Laboratorios aliados:',
                    'cities' => [
                        [
                            'id' => 'chihuahua',
                            'name' => 'Chihuahua',
                            'labs' => ['LIACSA'],
                            'branches_count' => '[XX]',
                            'state_key' => 'chihuahua',
                            'marker_x' => 37.63,
                            'marker_y' => 22.57,
                            'card_x' => 41,
                            'card_y' => 3,
                            'zoom_scale' => 1.69773,
                            'zoom_tx' => -186.958,
                            'zoom_ty' => 48.0636,
                            'is_active' => true,
                            'sort_order' => 0,
                            'url' => '/laboratory-stores',
                        ],
                        [
                            'id' => 'monterrey',
                            'name' => 'Monterrey',
                            'labs' => ['Swiss Lab'],
                            'branches_count' => '[XX]',
                            'state_key' => 'nuevo_leon',
                            'marker_x' => 58.02,
                            'marker_y' => 40.88,
                            'card_x' => 65,
                            'card_y' => 30,
                            'zoom_scale' => 2.35276,
                            'zoom_tx' => -762.855,
                            'zoom_ty' => -240.844,
                            'is_active' => true,
                            'sort_order' => 1,
                            'url' => '/laboratory-stores',
                        ],
                        [
                            'id' => 'queretaro',
                            'name' => 'Querétaro',
                            'labs' => ['Olab'],
                            'branches_count' => '[XX]',
                            'state_key' => 'queretaro',
                            'marker_x' => 58.40,
                            'marker_y' => 66.75,
                            'card_x' => 30,
                            'card_y' => 58,
                            'zoom_scale' => 3,
                            'zoom_tx' => -1063.5,
                            'zoom_ty' => -755.5,
                            'is_active' => true,
                            'sort_order' => 2,
                            'url' => '/laboratory-stores',
                        ],
                        [
                            'id' => 'cdmx',
                            'name' => 'CDMX',
                            'labs' => ['Olab', 'Azteca', 'Jenner'],
                            'branches_count' => '[XX]',
                            'state_key' => 'cdmx',
                            'marker_x' => 60.88,
                            'marker_y' => 75.28,
                            'card_x' => 65,
                            'card_y' => 72,
                            'zoom_scale' => 4,
                            'zoom_tx' => -1602,
                            'zoom_ty' => -1249,
                            'is_active' => true,
                            'sort_order' => 3,
                            'url' => '/laboratory-stores',
                        ],
                    ],
                ],
            ],
            'packages_header' => [
                'title' => 'Sección Paquetes',
                'content' => [
                    'heading' => 'Conoce nuestros paquetes',
                    'view_all_label' => 'Ver todos',
                    'view_all_url' => '/laboratory-brand-selection',
                ],
            ],
            'health_reach' => [
                'title' => 'Salud a tu Alcance',
                'content' => [
                    'heading' => "Salud a tu\nAlcance.",
                    'subtitle' => 'Todo lo que necesitas, en un solo lugar.',
                    'image_path' => '/images/home-redesign/celular-famedic.webp',
                    'features' => [
                        'Descuentos en estudios médicos',
                        'Consulta sin salir de casa',
                        'Seguro y confiable',
                        'Tu historial médico desde tu cuenta',
                        'Notificaciones y resultados',
                        'Salud accesible para toda tu familia',
                    ],
                ],
            ],
            'orienta' => [
                'title' => 'Famedic Orienta',
                'content' => [
                    'eyebrow' => 'AÑADE MÁS A TU SALUD',
                    'heading' => "Famedic\nOrienta",
                    'description' => 'Habla con un profesional desde donde estés y recibe orientación en línea.',
                    'cta_label' => 'Activa tu Membresía',
                    'cta_url' => '/medical-attention',
                    'price' => '$300MXN',
                    'price_period' => '/al año',
                    'price_note' => 'para ti y tu familia.',
                    'main_image_path' => '/images/home-redesign/stack-2.webp',
                    'services' => [
                        ['label' => 'PSICOLOGÍA', 'image_path' => '/images/home-redesign/stack-3.jpg'],
                        ['label' => 'NUTRICIÓN', 'image_path' => '/images/home-redesign/stack-6.webp'],
                        ['label' => 'CONSULTAS', 'image_path' => '/images/home-redesign/stack-4.webp'],
                    ],
                ],
            ],
            'family' => [
                'title' => 'Toda tu Familia',
                'content' => [
                    'heading' => 'Toda tu familia, desde una sola cuenta.',
                    'benefits' => [
                        'Compra estudios y medicamentos para ellos',
                        'Guarda el historial médico en una sola cuenta',
                        'Agrega a tu familia como paciente desde tu cuenta',
                    ],
                    'cards' => [
                        ['label' => 'Para mi pareja', 'image_path' => '/images/home-redesign/stack-5.jpg'],
                        ['label' => 'Para mis papás', 'image_path' => '/images/home-redesign/stack.png'],
                        ['label' => 'Para mi', 'image_path' => '/images/home-redesign/stack-4.jpg'],
                        ['label' => 'Para mis hijos', 'image_path' => '/images/home-redesign/stack-8.jpg'],
                    ],
                ],
            ],
            'community' => [
                'title' => 'Únete a la Comunidad',
                'content' => [
                    'heading' => 'Únete a la Comunidad',
                    'description' => 'Forma parte de nuestros eventos exclusivos, pláticas y más sobre salud y bienestar.',
                    'cta_label' => 'Unirme Ahora',
                    'cta_url' => '/comunidad',
                    'events_badge' => 'Próximos eventos',
                    'events_url' => '/comunidad/eventos',
                    'events_source' => 'auto',
                    'primary_image_path' => '/images/home-redesign/stack-5.webp',
                    'secondary_image_path' => '/images/home-redesign/stack-7.webp',
                ],
            ],
            'reviews_header' => [
                'title' => 'Sección Reseñas',
                'content' => [
                    'heading' => 'Lo que dice nuestra comunidad',
                    'rating_badge' => '5.0 en Google',
                    'view_reviews_label' => 'Ver reseñas →',
                    'view_reviews_url' => 'https://www.google.com/search?q=Famedic+rese%C3%B1as',
                ],
            ],
            'articles_header' => [
                'title' => 'Sección Artículos Recientes',
                'content' => [
                    'heading' => 'Artículos recientes',
                    'view_more_label' => 'Ver más',
                    'view_more_url' => '/educacion-en-salud/articulos',
                    // Origen de los articulos: auto = ultimos publicados de Educacion en Salud, manual = lista del editor.
                    'source' => 'auto',
                    'limit' => 2,
                    'category_id' => null,
                    'pinned_ids' => [],
                ],
            ],
            'cta_banner' => [
                'title' => 'Banner Registro CTA',
                'content' => [
                    'heading' => 'Accede hoy a descuentos en salud',
                    'email_placeholder' => 'tucorreo@gmail.com',
                    'button_label' => 'Regístrate',
                    'register_url' => '/register',
                    'login_prompt' => '¿Ya tienes una cuenta?',
                    'login_label' => 'Inicia Sesión.',
                    'login_url' => '/login',
                ],
            ],
            'footer' => [
                'title' => 'Pie de Página (Footer)',
                'content' => [
                    'logo_path' => '/images/home-redesign/icons/logo-footer.svg',
                    'newsletter_heading' => 'Únete a Famedic',
                    'newsletter_description' => 'Forma parte de nuestra comunidad y descubre más descuentos y eventos para ti.',
                    'newsletter_placeholder' => 'tucorreo@gmail.com',
                    'newsletter_button' => 'Suscribirme',
                    'menu_heading' => 'Menú',
                    'menu_links' => [
                        ['label' => 'Laboratorios', 'url' => '/laboratory-brand-selection'],
                        ['label' => 'Orientación Médica', 'url' => '/medical-attention'],
                        ['label' => 'Farmacia', 'url' => '/online-pharmacy'],
                        ['label' => 'Comunidad', 'url' => '/comunidad'],
                        ['label' => 'Educación en Salud', 'url' => '/educacion-en-salud'],
                        ['label' => 'FAQ', 'url' => '#faq'],
                    ],
                    'social_heading' => 'Redes Sociales',
                    'social_links' => [
                        ['label' => 'Instagram', 'url' => 'https://www.instagram.com/famedicmx/'],
                        ['label' => 'Facebook', 'url' => 'https://www.facebook.com/famedicmx/'],
                        ['label' => 'LinkedIn', 'url' => 'https://www.linkedin.com/company/famedic/'],
                    ],
                    'contact_label' => 'Contáctanos',
                    'contact_url' => 'mailto:contacto@famedic.com.mx',
                    'copyright' => '© ' . date('Y') . ' Famedic. Todos los derechos reservados.',
                ],
            ],
        ];
    }

    public static function defaultSlides(): array
    {
        return [
            [
                'title' => "La salud de tu familia,\nen un solo lugar.",
                'subtitle' => 'Compra estudios con descuento, consulta resultados y gestiona la salud de tu familia desde una sola cuenta.',
                'cta_label' => 'Comienza Ahora',
                'cta_url' => '/register',
                'image_path' => '/images/home-redesign/sombra.jpg',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'title' => "Una nueva forma de\ncuidar tu salud.",
                'subtitle' => 'Te conectamos con laboratorios, profesionales y servicios de salud a precios más accesibles, desde una plataforma digital.',
                'cta_label' => 'Comienza Ahora',
                'cta_url' => '/register',
                'image_path' => '/images/home-redesign/hero-slide-2.webp',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'title' => "Más bienestar y más\nmomentos por vivir.",
                'subtitle' => 'Cuida de ti y de quienes más quieres, con servicios de salud a tu alcance en cada etapa de la vida.',
                'cta_label' => 'Comienza Ahora',
                'cta_url' => '/register',
                'image_path' => '/images/home-redesign/hero-slide-3.webp',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];
    }

    public static function defaultStudies(): array
    {
        $base = 'https://famedic.com.mx/laboratory/swisslab/laboratory-tests?query=';

        return [
            [
                'badge' => 'Ahorra 56%',
                'title' => 'Paquete Perfil Diabético',
                'description' => 'Biometría, HbA1c, orina, glucosa, colesterol y triglicéridos',
                'original_price' => '$1,554 MXN',
                'price' => '$679 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PAQUETE%20PERFIL%20DIABETICO',
                'cart_url' => $base . 'PAQUETE%20PERFIL%20DIABETICO',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 55%',
                'title' => 'Paquete Perfil Tiroideo',
                'description' => 'Biometría, perfil tiroideo, orina y Papanicolaou',
                'original_price' => '$1,772 MXN',
                'price' => '$789 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PAQUETE%20PERFIL%20TIROIDEO',
                'cart_url' => $base . 'PAQUETE%20PERFIL%20TIROIDEO',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 56%',
                'title' => 'Perfil Hombre',
                'description' => 'Biometría, antígeno prostático, orina, glucosa y lípidos',
                'original_price' => '$1,684 MXN',
                'price' => '$739 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20HOMBRE',
                'cart_url' => $base . 'PERFIL%20HOMBRE',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 53%',
                'title' => 'Perfil Mujer menor de 40',
                'description' => 'Biometría, eco de mama, orina, glucosa, lípidos y Papanicolaou',
                'original_price' => '$2,229 MXN',
                'price' => '$1,039 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20MUJER%20MENOR%2040',
                'cart_url' => $base . 'PERFIL%20MUJER%20MENOR%2040',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 40%',
                'title' => 'Perfil Mujer mayor de 40',
                'description' => 'Biometría, mamografía, orina, glucosa, lípidos y Papanicolaou',
                'original_price' => '$1,584 MXN',
                'price' => '$949 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20MUJER%20MAYOR%2040',
                'cart_url' => $base . 'PERFIL%20MUJER%20MAYOR%2040',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'badge' => 'Precio Famedic',
                'title' => 'Chequeo General Plus',
                'description' => 'Biometría, química sanguínea de 6 elementos y orina',
                'original_price' => null,
                'price' => '$339 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'CHEQUEO%20GENERAL%20PLUS',
                'cart_url' => $base . 'CHEQUEO%20GENERAL%20PLUS',
                'category' => 'Check ups',
                'image_path' => null,
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 46%',
                'title' => 'Perfil Tiroideo',
                'description' => 'T3, T4, FT4, TSH y más',
                'original_price' => '$789 MXN',
                'price' => '$425 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20TIROIDEO',
                'cart_url' => $base . 'PERFIL%20TIROIDEO',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 48%',
                'title' => 'Perfil de Lípidos',
                'description' => 'CT, HDL, LDL, VLDL, TG, no-HDL',
                'original_price' => '$479 MXN',
                'price' => '$251 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20DE%20LIPIDOS',
                'cart_url' => $base . 'PERFIL%20DE%20LIPIDOS',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 8,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 46%',
                'title' => 'Química Sanguínea',
                'description' => '28 elementos',
                'original_price' => '$819 MXN',
                'price' => '$443 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'QUIMICA%20SANGUINEA%2028',
                'cart_url' => $base . 'QUIMICA%20SANGUINEA%2028',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 9,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 46%',
                'title' => 'Biometría Hemática Completa',
                'description' => 'Glóbulos rojos, blancos, hemoglobina y plaquetas',
                'original_price' => '$219 MXN',
                'price' => '$119 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'BIOMETRIA%20HEMATICA%20COMPLETA',
                'cart_url' => $base . 'BIOMETRIA%20HEMATICA%20COMPLETA',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 10,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 43%',
                'title' => 'Hemoglobina Glicosilada',
                'description' => 'HbA1c',
                'original_price' => '$469 MXN',
                'price' => '$269 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'HEMOGLOBINA%20GLICOSILADA',
                'cart_url' => $base . 'HEMOGLOBINA%20GLICOSILADA',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 11,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'Perfil Hepático 1',
                'description' => 'TGO, TGP, bilirrubinas, FA',
                'original_price' => '$569 MXN',
                'price' => '$398.30 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'PERFIL%20HEPATICO%201',
                'cart_url' => $base . 'PERFIL%20HEPATICO%201',
                'category' => 'De sangre',
                'image_path' => null,
                'sort_order' => 12,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 46%',
                'title' => 'Examen General de Orina',
                'description' => 'Color, pH, proteínas, glucosa, sedimento y nitritos',
                'original_price' => '$149 MXN',
                'price' => '$81 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'EXAMEN%20GENERAL%20DE%20ORINA',
                'cart_url' => $base . 'EXAMEN%20GENERAL%20DE%20ORINA',
                'category' => 'De orina',
                'image_path' => null,
                'sort_order' => 13,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 43%',
                'title' => 'Urocultivo',
                'description' => 'Crecimiento bacteriano en orina',
                'original_price' => '$469 MXN',
                'price' => '$269 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'UROCULTIVO',
                'cart_url' => $base . 'UROCULTIVO',
                'category' => 'De orina',
                'image_path' => null,
                'sort_order' => 14,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 58%',
                'title' => 'Coproparasitoscópico',
                'description' => 'Única muestra',
                'original_price' => '$169 MXN',
                'price' => '$71 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'COPROPARASITOSCOPICO',
                'cart_url' => $base . 'COPROPARASITOSCOPICO',
                'category' => 'Copro',
                'image_path' => null,
                'sort_order' => 15,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'Coproparasitoscópico',
                'description' => 'Tres muestras',
                'original_price' => '$259 MXN',
                'price' => '$181.30 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'COPROPARASITOSCOPICO',
                'cart_url' => $base . 'COPROPARASITOSCOPICO',
                'category' => 'Copro',
                'image_path' => null,
                'sort_order' => 16,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 40%',
                'title' => 'Coprológico',
                'description' => 'Análisis de materia fecal',
                'original_price' => '$249 MXN',
                'price' => '$149 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'COPROLOGICO',
                'cart_url' => $base . 'COPROLOGICO',
                'category' => 'Copro',
                'image_path' => null,
                'sort_order' => 17,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 72%',
                'title' => 'Sangre Oculta en Heces (FIT)',
                'description' => 'Hemoglobina humana en heces',
                'original_price' => '$487 MXN',
                'price' => '$137 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'SANGRE%20OCULTA%20EN%20HECES',
                'cart_url' => $base . 'SANGRE%20OCULTA%20EN%20HECES',
                'category' => 'Copro',
                'image_path' => null,
                'sort_order' => 18,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 48%',
                'title' => 'Coprocultivo',
                'description' => 'Bacterias, virus o parásitos en heces',
                'original_price' => '$429 MXN',
                'price' => '$221 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'COPROCULTIVO',
                'cart_url' => $base . 'COPROCULTIVO',
                'category' => 'Copro',
                'image_path' => null,
                'sort_order' => 19,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 39%',
                'title' => 'RX Tórax 1 proyección',
                'description' => 'Tele de tórax o PA',
                'original_price' => '$539 MXN',
                'price' => '$329 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RX%20TORAX%201%20PROYECCION',
                'cart_url' => $base . 'RX%20TORAX%201%20PROYECCION',
                'category' => 'Rayos X',
                'image_path' => null,
                'sort_order' => 20,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 45%',
                'title' => 'RX Tórax 2 proyecciones',
                'description' => 'PA y lateral',
                'original_price' => '$799 MXN',
                'price' => '$437 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RX%20TORAX%202%20PROYECCIONES',
                'cart_url' => $base . 'RX%20TORAX%202%20PROYECCIONES',
                'category' => 'Rayos X',
                'image_path' => null,
                'sort_order' => 21,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'RX Senos Paranasales',
                'description' => 'Waters, 1 proyección',
                'original_price' => '$539 MXN',
                'price' => '$377.30 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RX%20WATERS',
                'cart_url' => $base . 'RX%20WATERS',
                'category' => 'Rayos X',
                'image_path' => null,
                'sort_order' => 22,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'Resonancia de Cerebro',
                'description' => 'Simple',
                'original_price' => '$2,949 MXN',
                'price' => '$2,064.29 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RMN%20DE%20CEREBRO%20SIMPLE',
                'cart_url' => $base . 'RMN%20DE%20CEREBRO%20SIMPLE',
                'category' => 'Resonancias',
                'image_path' => null,
                'sort_order' => 23,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'Resonancia de Columna Lumbar',
                'description' => 'Simple',
                'original_price' => '$2,949 MXN',
                'price' => '$2,064.29 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RMN%20DE%20COLUMNA%20LUMBAR%20SIMPLE',
                'cart_url' => $base . 'RMN%20DE%20COLUMNA%20LUMBAR%20SIMPLE',
                'category' => 'Resonancias',
                'image_path' => null,
                'sort_order' => 24,
                'is_active' => true,
            ],
            [
                'badge' => 'Ahorra 30%',
                'title' => 'Resonancia de Rodilla',
                'description' => 'Simple',
                'original_price' => '$2,949 MXN',
                'price' => '$2,064.29 MXN',
                'cta_label' => 'Comprar ahora',
                'cta_url' => $base . 'RMN%20RODILLA%20SIMPLE',
                'cart_url' => $base . 'RMN%20RODILLA%20SIMPLE',
                'category' => 'Resonancias',
                'image_path' => null,
                'sort_order' => 25,
                'is_active' => true,
            ],
        ];
    }

    public static function defaultPackages(): array
    {
        return [
            [
                'title' => "Pa’ que te\ncheques",
                'subtitle' => 'Revisa tu azúcar y colesterol',
                'image_path' => '/images/home-redesign/stack-7.jpg',
                'secondary_image_path' => '/images/home-redesign/stack-2.png',
                'items' => [
                    ['name' => 'Perfil Lípidos', 'price' => '$251 MXN'],
                    ['name' => 'Biometría Hemática', 'price' => '$119 MXN'],
                    ['name' => 'Hemoglobina Glicosilada', 'price' => '$269 MXN'],
                ],
                'original_price' => '$639 MXN',
                'price' => '$549 MXN',
                'discount_percent' => '14%',
                'discount_label' => 'DESCUENTO ADICIONAL',
                'cta_label' => 'Agregar Paquete',
                'cta_url' => '/laboratory-brand-selection',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'title' => "Pa’ que te\nrecargues",
                'subtitle' => 'Revisa cómo está tu energía',
                'image_path' => '/images/home-redesign/stack-2.jpg',
                'secondary_image_path' => '/images/home-redesign/stack.webp',
                'items' => [
                    ['name' => 'Perfil Tiroideo', 'price' => '$425 MXN'],
                    ['name' => 'Biometría Hemática', 'price' => '$119 MXN'],
                    ['name' => 'Vitamina D', 'price' => '$701 MXN'],
                ],
                'original_price' => '$1,245 MXN',
                'price' => '$999 MXN',
                'discount_percent' => '20%',
                'discount_label' => 'DESCUENTO ADICIONAL',
                'cta_label' => 'Agregar Paquete',
                'cta_url' => '/laboratory-brand-selection',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'title' => "Pa’ que te\nequilibres",
                'subtitle' => 'Revisa cómo están tus hormonas',
                'image_path' => '/images/home-redesign/stack.jpg',
                'secondary_image_path' => '/images/home-redesign/stack-3.png',
                'items' => [
                    ['name' => 'Perfil Tiroideo', 'price' => '$425 MXN'],
                    ['name' => 'Índice HOMA', 'price' => '$239 MXN'],
                    ['name' => 'Perfil Hormonal 6', 'price' => '$659 MXN'],
                ],
                'original_price' => '$1,323 MXN',
                'price' => '$1,099 MXN',
                'discount_percent' => '17%',
                'discount_label' => 'DESCUENTO ADICIONAL',
                'cta_label' => 'Agregar Paquete',
                'cta_url' => '/laboratory-brand-selection',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];
    }

    public static function defaultReviews(): array
    {
        return [
            [
                'author_name' => 'Elsa K.',
                'author_initial' => 'E',
                'rating' => 5,
                'quote' => 'Súper buena experiencia! Me ahorré más del 60% en los exámenes médicos y cero complicaciones. Entré a Famedic, seleccioné el examen que quería, lo pagué con mi tarjeta y fui a la sucursal que quise. Llegando ahí solamente con mi nombre me pasaron. Excelente servicio.',
                'source_label' => 'Reseña de Google',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'author_name' => 'Psic. E.',
                'author_initial' => 'P',
                'rating' => 5,
                'quote' => 'Excelente servicio, todo muy rápido y sencillo',
                'source_label' => 'Reseña de Google',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'author_name' => 'Leobardo L.',
                'author_initial' => 'L',
                'rating' => 5,
                'quote' => 'Grandes ahorros en estudios de laboratorios para mi y mi familia, pero además muy fácil. Super recomendable!',
                'source_label' => 'Reseña de Google',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];
    }

    public static function defaultArticles(): array
    {
        return [
            [
                'badge' => 'ARTÍCULO DE SALUD',
                'title' => '¿Qué estudios necesito?',
                'excerpt' => 'Guía práctica para elegir los análisis preventivos ideales según tu edad y estilo de vida.',
                'image_path' => '/images/home-redesign/stack-3.webp',
                'url' => '/educacion-en-salud/articulos',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'badge' => 'ARTÍCULO DE SALUD',
                'title' => 'Trabaja en tu longevidad',
                'excerpt' => 'Hábitos, chequeos regulares y prevención inteligente para vivir más y mejor.',
                'image_path' => '/images/home-redesign/stack-6.jpg',
                'url' => '/educacion-en-salud/articulos',
                'sort_order' => 2,
                'is_active' => true,
            ],
        ];
    }

    public function getPublicPayload(): array
    {
        $defaults = self::defaultSections();
        $dbSections = HomePageSection::query()->get()->keyBy('key');

        $sections = [];
        foreach ($defaults as $key => $def) {
            $row = $dbSections->get($key);
            $sections[$key] = [
                'is_active' => $row ? (bool) $row->is_active : true,
                'content' => $this->mergeSectionContent($key, $def['content'], is_array($row?->content) ? $row->content : []),
            ];
        }

        $slides = HomePageSlide::active()->get();
        $studies = HomePageStudy::active()->get();
        $packages = HomePagePackage::active()->get();
        $reviews = HomePageReview::active()->get();
        $articles = HomePageArticle::active()->get();
        $manualArticles = $articles->isNotEmpty() ? $articles->toArray() : self::defaultArticles();

        return [
            'sections' => $sections,
            'slides' => $slides->isNotEmpty() ? $slides->toArray() : self::defaultSlides(),
            'studies' => $studies->isNotEmpty() ? $studies->toArray() : self::defaultStudies(),
            'packages' => $packages->isNotEmpty() ? $packages->toArray() : self::defaultPackages(),
            'reviews' => $reviews->isNotEmpty() ? $reviews->toArray() : self::defaultReviews(),
            'articles' => app(HomeRecentArticlesService::class)->resolve(
                $sections['articles_header']['content'] ?? [],
                $manualArticles
            ),
            'nextCommunityEvent' => app(\App\Services\Community\HomeCommunitySectionService::class)->resolve(
                $sections['community']['content'] ?? []
            ),
        ];
    }

    public function getAdminPayload(): array
    {
        $defaults = self::defaultSections();
        $dbSections = HomePageSection::query()->get()->keyBy('key');

        $sections = [];
        foreach ($defaults as $key => $def) {
            $row = $dbSections->get($key);
            $sections[$key] = [
                'key' => $key,
                'title' => $row?->title ?? $def['title'],
                'is_active' => $row ? (bool) $row->is_active : true,
                'content' => $this->mergeSectionContent($key, $def['content'], is_array($row?->content) ? $row->content : []),
            ];
        }

        return [
            'sections' => $sections,
            'slides' => HomePageSlide::query()->orderBy('sort_order')->orderBy('id')->get()->toArray(),
            'studies' => HomePageStudy::query()->orderBy('sort_order')->orderBy('id')->get()->toArray(),
            'packages' => HomePagePackage::query()->orderBy('sort_order')->orderBy('id')->get()->toArray(),
            'reviews' => HomePageReview::query()->orderBy('sort_order')->orderBy('id')->get()->toArray(),
            'articles' => HomePageArticle::query()->orderBy('sort_order')->orderBy('id')->get()->toArray(),
            'communityPreview' => app(\App\Services\Community\HomeCommunitySectionService::class)->adminPreview(),
        ];
    }

    public function seedDefaults(bool $overwrite = false): void
    {
        $order = 1;
        foreach (self::defaultSections() as $key => $def) {
            if ($overwrite) {
                HomePageSection::updateOrCreate(
                    ['key' => $key],
                    [
                        'title' => $def['title'],
                        'content' => $def['content'],
                        'is_active' => true,
                        'sort_order' => $order++,
                    ]
                );
            } else {
                HomePageSection::firstOrCreate(
                    ['key' => $key],
                    [
                        'title' => $def['title'],
                        'content' => $def['content'],
                        'is_active' => true,
                        'sort_order' => $order++,
                    ]
                );
            }
        }

        if ($overwrite || HomePageSlide::count() === 0) {
            if ($overwrite) {
                HomePageSlide::truncate();
            }
            foreach (self::defaultSlides() as $slide) {
                HomePageSlide::create($slide);
            }
        }

        if ($overwrite || HomePageStudy::count() === 0) {
            if ($overwrite) {
                HomePageStudy::truncate();
            }
            foreach (self::defaultStudies() as $study) {
                HomePageStudy::create($study);
            }
        }

        if ($overwrite || HomePagePackage::count() === 0) {
            if ($overwrite) {
                HomePagePackage::truncate();
            }
            foreach (self::defaultPackages() as $package) {
                HomePagePackage::create($package);
            }
        }

        if ($overwrite || HomePageReview::count() === 0) {
            if ($overwrite) {
                HomePageReview::truncate();
            }
            foreach (self::defaultReviews() as $review) {
                HomePageReview::create($review);
            }
        }

        if ($overwrite || HomePageArticle::count() === 0) {
            if ($overwrite) {
                HomePageArticle::truncate();
            }
            foreach (self::defaultArticles() as $article) {
                HomePageArticle::create($article);
            }
        }
    }

    public function storeUploadedImage(UploadedFile $file, string $folder = 'home-redesign'): string
    {
        $path = Storage::disk('public')->putFile($folder, $file);
        return '/storage/' . ltrim($path, '/');
    }

    private function mergeSectionContent(string $key, array $default, array $saved): array
    {
        $merged = array_merge($default, $saved);

        if ($key === 'coverage' && isset($merged['cities']) && is_array($merged['cities'])) {
            $defaultCities = $default['cities'] ?? [];
            $bySlug = [];
            $byState = [];
            foreach ($defaultCities as $dc) {
                $slug = $this->normalizeCityKey($dc['id'] ?? $dc['name'] ?? '');
                if ($slug !== '') {
                    $bySlug[$slug] = $dc;
                }
                if (!empty($dc['state_key'])) {
                    $byState[$dc['state_key']] = $dc;
                }
            }

            $normalized = [];
            foreach (array_values($merged['cities']) as $idx => $city) {
                if (!is_array($city)) {
                    continue;
                }
                $slug = $this->normalizeCityKey($city['id'] ?? $city['name'] ?? '');
                $preset = $bySlug[$slug] ?? ($byState[$city['state_key'] ?? ''] ?? null);

                $base = $preset ?? [
                    'id' => $slug !== '' ? $slug : 'city_' . $idx,
                    'name' => $city['name'] ?? 'Ciudad',
                    'labs' => [],
                    'branches_count' => '[XX]',
                    'state_key' => '',
                    'marker_x' => 50,
                    'marker_y' => 55,
                    'card_x' => 55,
                    'card_y' => 45,
                    'zoom_scale' => 2.2,
                    'zoom_tx' => null,
                    'zoom_ty' => null,
                    'is_active' => true,
                    'sort_order' => $idx,
                    'url' => '/laboratory-stores',
                ];

                $item = array_merge($base, $city);
                if (empty($item['id'])) {
                    $item['id'] = $slug !== '' ? $slug : 'city_' . $idx;
                }
                if (!array_key_exists('is_active', $city)) {
                    $item['is_active'] = true;
                }
                if (!array_key_exists('sort_order', $city)) {
                    $item['sort_order'] = $idx;
                }
                $normalized[] = $item;
            }

            usort($normalized, static fn ($a, $b) => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));
            $merged['cities'] = array_values($normalized);
        }


        if ($key === 'articles_header') {
            $merged['source'] = ($merged['source'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
            $merged['limit'] = max(1, min(6, (int) ($merged['limit'] ?? 2)));
            $merged['category_id'] = ! empty($merged['category_id']) ? (int) $merged['category_id'] : null;
            $merged['pinned_ids'] = array_values(array_unique(array_filter(array_map('intval', (array) ($merged['pinned_ids'] ?? [])))));
        }

        if ($key === 'promo_search' && isset($merged['categories']) && is_array($merged['categories'])) {
            $normalized = [];
            foreach (array_values($merged['categories']) as $idx => $cat) {
                if (!is_array($cat)) {
                    continue;
                }
                if (!array_key_exists('is_active', $cat)) {
                    $cat['is_active'] = true;
                }
                if (!array_key_exists('sort_order', $cat) || $cat['sort_order'] === '' || $cat['sort_order'] === null) {
                    $cat['sort_order'] = $idx + 1;
                }
                if (!array_key_exists('is_default', $cat)) {
                    $cat['is_default'] = false;
                }
                $cat['_idx'] = $idx;
                $normalized[] = $cat;
            }
            usort($normalized, static function ($a, $b) {
                return ((int) $a['sort_order'] <=> (int) $b['sort_order']) ?: ($a['_idx'] <=> $b['_idx']);
            });
            foreach ($normalized as &$cat) {
                unset($cat['_idx']);
            }
            unset($cat);
            $merged['categories'] = array_values($normalized);
        }

        return $merged;
    }

    private function normalizeCityKey(string $value): string
    {
        $map = [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
            'ñ' => 'n', 'Ñ' => 'n',
        ];
        $ascii = strtr(mb_strtolower(trim($value)), $map);
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $ascii), '_');
    }
}
