<?php

declare(strict_types=1);

namespace App\Platform\Saml;

use RuntimeException;

/** A SAML response or configuration the console refuses (ADR-0048). */
final class SamlRejected extends RuntimeException {}
