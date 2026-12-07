<?php

namespace App\Enums;

use App\Contracts\LabelledEnum;

enum BlogArticleStatus: string implements LabelledEnum
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Published => 'Publicado',
        };
    }
}
