<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BlockedDate extends Model
{
    use SoftDeletes;

    protected $fillable = ['vendor_id', 'service_id', 'blocked_date', 'reason'];

    protected function casts(): array
    {
        return ['blocked_date' => 'date'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
