<?php

namespace App\Services;

use RuntimeException;

/** The budget said no. Nothing was sent; the message is written for the panel. */
class AiRefused extends RuntimeException {}
