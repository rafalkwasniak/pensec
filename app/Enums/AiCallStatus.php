<?php

namespace App\Enums;

enum AiCallStatus: string
{
    /** Counted against the budget; the request is on its way, or its worker died. */
    case Reserved = 'reserved';
    case Ok = 'ok';
    case Failed = 'failed';
}
