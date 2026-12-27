<?php

namespace App\Exceptions;

use RuntimeException;

/** The same device already stored a different document under this report id. */
class ReportContentDiffers extends RuntimeException {}
