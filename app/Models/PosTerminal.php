<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosTerminal extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'warehouse_id',
        'is_active', 'printer_name', 'auto_print', 'collect_invoices',
    ];

    protected $casts = [
        'is_active' => 'boolean', 'auto_print' => 'boolean', 'collect_invoices' => 'boolean',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class);
    }
}
