<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGateway extends Model
{
    public const EFEVOOPAY = 'efevoopay';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function updatedByAdministrator(): BelongsTo
    {
        return $this->belongsTo(Administrator::class, 'updated_by_administrator_id');
    }
}
