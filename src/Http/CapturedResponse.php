<?php
declare(strict_types=1);

namespace Energietracker\Http;

/**
 * v3.15.0 (B-64) — eine aufgefangene Antwort (Response::capture): Status und Körper, wie Response::json() bzw.
 * Response::error() sie gesendet hätten. Nur für Anfragen im selben Prozess (Sammelanfrage der Startseite).
 */
final class CapturedResponse extends \RuntimeException
{
    /** @param array<string,mixed> $body */
    public function __construct(public readonly int $status, public readonly array $body)
    {
        parent::__construct('captured response ' . $status);
    }
}
