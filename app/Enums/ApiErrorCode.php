<?php

namespace App\Enums;

/**
 * Machine-readable failure identifiers. Clients branch on these, never on the
 * message, so a value must not change meaning once published in the contract.
 */
enum ApiErrorCode: string
{
    case ValidationFailed = 'validation_failed';
    case DeviceTokenMissing = 'device_token_missing';
    case DeviceTokenInvalid = 'device_token_invalid';
    case DeviceDisabled = 'device_disabled';
    case ReportNotFound = 'report_not_found';
    case ReportIdConflict = 'report_id_conflict';
    case ReportContentConflict = 'report_content_conflict';
    case PayloadTooLarge = 'payload_too_large';
    case UnsupportedEncoding = 'unsupported_encoding';
    case RateLimitExceeded = 'rate_limit_exceeded';
    case ServerError = 'server_error';
}
