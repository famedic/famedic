<?php

namespace App\Enums;

enum OriginalPaymentRecoveryStatus: string
{
    case Started = 'started';
    case Confirmed = 'confirmed';
    case FailedBeforeSend = 'failed_before_send';
    case UncertainAfterSend = 'uncertain_after_send';
    case PersistenceFailed = 'persistence_failed';
    case Blocked = 'blocked';
}
