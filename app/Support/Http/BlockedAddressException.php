<?php

namespace App\Support\Http;

use RuntimeException;

/** Das Ziel eines Abrufs liegt nicht im öffentlichen Internet (oder ist nicht auflösbar). */
class BlockedAddressException extends RuntimeException {}
