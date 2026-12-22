<?php

namespace App\Enums;

enum LaboratoryGdaFailureOperation: string
{
    case Checkout = 'checkout';
    case AdminRecover = 'admin_recover';
    case AdminRecoverOriginalPayment = 'admin_recover_original_payment';
    case AdminReplace = 'admin_replace';
    case AdminValidation = 'admin_validation';

    public function label(): string
    {
        return match ($this) {
            self::Checkout => 'Checkout',
            self::AdminRecover => 'Recuperación admin',
            self::AdminRecoverOriginalPayment => 'Recuperación con pago original',
            self::AdminReplace => 'Reemplazo admin',
            self::AdminValidation => 'Validación admin',
        };
    }
}
