<?php

namespace App\Support\Blog;

/**
 * Iconos disponibles para temas y bloques de Educación en Salud. Las claves
 * deben existir en resources/js/Components/HealthEducation/HealthIcon.jsx.
 */
final class HealthEducationIcons
{
    public const ICONS = [
        'heart-pulse' => 'Corazón / pulso',
        'flask' => 'Matraz (laboratorio)',
        'apple' => 'Manzana (nutrición)',
        'dumbbell' => 'Pesa (bienestar)',
        'person' => 'Persona (salud general)',
        'baby' => 'Bebé (salud infantil)',
        'brain' => 'Cerebro (salud mental)',
        'shield-check' => 'Escudo (protección)',
        'users' => 'Personas',
        'lotus' => 'Flor de loto (calma)',
        'run' => 'Persona corriendo',
        'bed' => 'Cama (descanso)',
        'droplet' => 'Gota (hidratación)',
        'calendar' => 'Calendario',
        'stethoscope' => 'Estetoscopio',
        'clipboard' => 'Portapapeles',
        'sun' => 'Sol',
        'leaf' => 'Hoja',
    ];

    public const COLORS = [
        'blue' => 'Azul',
        'green' => 'Verde',
        'purple' => 'Morado',
        'sky' => 'Celeste',
        'amber' => 'Ámbar',
        'rose' => 'Rosa',
        'teal' => 'Turquesa',
        'indigo' => 'Índigo',
    ];

    public static function options(array $map): array
    {
        return collect($map)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
    }

    public static function icon(?string $icon, string $fallback = 'heart-pulse'): string
    {
        return $icon && array_key_exists($icon, self::ICONS) ? $icon : $fallback;
    }

    public static function color(?string $color, string $fallback = 'blue'): string
    {
        return $color && array_key_exists($color, self::COLORS) ? $color : $fallback;
    }
}
