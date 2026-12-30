<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EfevooGatewayAuditLog extends Model
{
    public const STATUS_INITIATED = 'initiated';

    public const STATUS_SENT = 'sent';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_ERROR = 'error';

    public const STATUS_SKIPPED = 'skipped';

    public const OPERATION_3DS_INIT = '3ds_init';

    public const OPERATION_TOKENIZE = 'tokenize';

    public const OPERATION_TOKENIZE_REUSE = 'tokenize_reuse';

    public const OPERATION_CHARGE = 'charge';

    public const OPERATION_REFUND = 'refund';

    protected $fillable = [
        'correlation_id',
        'operation',
        'purpose',
        'status',
        'sent_to_processor',
        'is_mock',
        'amount_anomaly',
        'amount_cents',
        'expected_amount_cents',
        'customer_id',
        'user_id',
        'token_id',
        'payment_attempt_id',
        'card_last_four',
        'reference',
        'processor_transaction_id',
        'processor_code',
        'processor_message',
        'source_channel',
        'source_name',
        'app_env',
        'request_ip',
        'http_method',
        'http_path',
        'anomaly_flags',
        'context',
        'processor_response',
        'initiated_at',
        'sent_at',
        'completed_at',
    ];

    protected $casts = [
        'sent_to_processor' => 'boolean',
        'is_mock' => 'boolean',
        'amount_anomaly' => 'boolean',
        'anomaly_flags' => 'array',
        'context' => 'array',
        'processor_response' => 'array',
        'initiated_at' => 'datetime',
        'sent_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(EfevooToken::class, 'token_id');
    }
}
