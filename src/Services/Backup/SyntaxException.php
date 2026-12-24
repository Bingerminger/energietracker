<?php
declare(strict_types=1);

namespace Energietracker\Services\Backup;

/** v3.15.0 (Paket res) — die Sicherung ist kein gültiges JSON (kaputt oder abgeschnitten), dort, wo json_decode scheitern würde. */
final class SyntaxException extends \RuntimeException
{
}
