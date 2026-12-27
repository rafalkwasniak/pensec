<?php

namespace App\Models;

use App\Enums\NarrativeStatus;
use Illuminate\Database\Eloquent\Model;

/** The answer to one of the requests a repair guide is made of. */
class ReportNarrativePart extends Model
{
    protected $fillable = [
        'sequence',
        'numbers',
        'status',
        'content',
        'model',
        'input_tokens',
        'output_tokens',
    ];

    protected function casts(): array
    {
        return [
            'numbers' => 'array',
            'status' => NarrativeStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }
}
