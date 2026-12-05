<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    public const SEGMENTS = ['fabricante', 'distribuidor', 'taller'];

    protected $fillable = [
        'client',
        'name',
        'company',
        'segment',
        'email',
        'phone',
        'message',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'landing_page',
        'page_uri',
        'page_name',
        'items',
        'consent_id',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
        ];
    }

    public function consent(): BelongsTo
    {
        return $this->belongsTo(Consent::class);
    }
}
