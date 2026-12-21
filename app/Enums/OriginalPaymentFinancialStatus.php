<?php

namespace App\Enums;

enum OriginalPaymentFinancialStatus: string
{
    case ConfirmedApplied = 'confirmed_applied';
    case RefundConfirmed = 'refund_confirmed';
    case RefundRejected = 'refund_rejected';
    case RefundPending = 'refund_pending';
    case RefundUncertain = 'refund_uncertain';
    case Unverified = 'unverified';

    public function label(): string
    {
        return match ($this) {
            self::ConfirmedApplied => 'Pago original confirmado y vigente',
            self::RefundConfirmed => 'Devolución confirmada',
            self::RefundRejected => 'Devolución rechazada',
            self::RefundPending => 'Devolución pendiente',
            self::RefundUncertain => 'Devolución incierta',
            self::Unverified => 'Pago no verificado',
        };
    }

    public function allowsOriginalPaymentRecovery(): bool
    {
        return $this === self::ConfirmedApplied;
    }
}
