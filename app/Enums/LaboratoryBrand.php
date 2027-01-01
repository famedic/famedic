<?php

namespace App\Enums;

use App\Contracts\LabelledEnum;

enum LaboratoryBrand: string implements LabelledEnum
{
    case OLAB = 'olab';
    case SWISSLAB = 'swisslab';
    case JENNER = 'jenner';
    case LIACSA = 'liacsa';
    case AZTECA = 'azteca';

    public function label(): string
    {
        return match ($this) {
            self::SWISSLAB => 'Swisslab',
            self::LIACSA => 'Liacsa',
            self::AZTECA => 'Azteca',
            self::JENNER => 'Jenner',
            self::OLAB => 'Olab',
        };
    }

    public function states(): array
    {
        return match ($this) {
            self::SWISSLAB => ['Nuevo León'],
            self::LIACSA => ['Chihuahua'],
            self::AZTECA => ['Ciudad de México', 'Estado de México'],
            self::JENNER => ['Ciudad de México', 'Estado de México'],
            self::OLAB => ['Ciudad de México', 'Estado de México'],
        };
    }

    public function imageSrc(): string
    {
        return match ($this) {
            self::SWISSLAB => 'GDA-SWISSLAB.png',
            self::LIACSA => 'GDA-LIACSA.png',
            self::AZTECA => 'GDA-AZTECA.png',
            self::JENNER => 'GDA-JENNER.png',
            self::OLAB => 'GDA-OLAB.png',
        };
    }

    public function logoUrl(): string
    {
        return '/images/gda/trimmed/' . $this->imageSrc();
    }
    public function logoMeta(): array
    {
        return match ($this) {
            self::SWISSLAB => ['aspectRatio' => 1.43, 'heightScale' => 1.22, 'widthScale' => 1.18, 'orientation' => 'stacked'],
            self::JENNER => ['aspectRatio' => 1.40, 'heightScale' => 1.16, 'widthScale' => 1.12, 'orientation' => 'stacked'],
            self::AZTECA => ['aspectRatio' => 1.74, 'heightScale' => 1.04, 'widthScale' => 1.08, 'orientation' => 'balanced'],
            self::OLAB => ['aspectRatio' => 2.01, 'heightScale' => 1.00, 'widthScale' => 1.05, 'orientation' => 'balanced'],
            self::LIACSA => ['aspectRatio' => 3.14, 'heightScale' => 0.92, 'widthScale' => 1.38, 'orientation' => 'wide'],
        };
    }

    public static function brandData(LaboratoryBrand $brand): array
    {
        return [
            'value' => $brand->value,
            'name' => $brand->label(),
            'states' => $brand->states(),
            'imageSrc' => $brand->imageSrc(),
            'logoUrl' => $brand->logoUrl(),
            'logoMeta' => $brand->logoMeta(),
        ];
    }

    public static function brandsData(): array
    {
        return array_combine(
            array_map(fn($brand) => $brand->value, self::cases()),
            array_map(fn($brand) => [
                'name' => $brand->label(),
                'states' => $brand->states(),
                'imageSrc' => $brand->imageSrc(),
            'logoUrl' => $brand->logoUrl(),
            'logoMeta' => $brand->logoMeta(),
            ], LaboratoryBrand::cases())
        );
    }
}
