<?php

namespace App\Services\Buchhaltung;

use RuntimeException;

/** A booking that would break the books; the message is shown to the user as is. */
class BuchungAbgelehnt extends RuntimeException {}
