<?php

namespace App\Exceptions;

use RuntimeException;

/** The report id is already taken by a report of a different device. */
class ReportBelongsToAnotherDevice extends RuntimeException {}
