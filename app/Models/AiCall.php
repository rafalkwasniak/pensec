<?php

namespace App\Models;

use App\Enums\AiCallStatus;
use Illuminate\Database\Eloquent\Model;

/** One line of the AI usage ledger. Written only by App\Services\AiBudget. */
class AiCall extends Model
{
    protected $fillable = [
        'report_id',
        'purpose',
        'model',
        'status',
        'reserved_micro',
        'cost_micro',
        'input_tokens',
        'output_tokens',
        'reasoning_tokens',
        'attempts',
        'duration_ms',
        'error_code',
    ];

    protected function casts(): array
    {
        return [
            'status' => AiCallStatus::class,
            'reserved_micro' => 'integer',
            'cost_micro' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'attempts' => 'integer',
            'duration_ms' => 'integer',
        ];
    }
}
