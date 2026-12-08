<?php
// v3.14.0 (Paket C4a) — Stub für den Stream-Weg von WeatherService (Test ohne Netz, `php -S`): antwortet mit dem Status
// aus `?status=` und, wenn gesetzt, `Retry-After` aus `?retry_after=`. Bei 200 ein Tag in der Form von Open-Meteo.
declare(strict_types=1);

$status = (int)($_GET['status'] ?? 200);
http_response_code($status);
if (isset($_GET['retry_after'])) header('Retry-After: ' . $_GET['retry_after']);
header('Content-Type: application/json');
echo $status === 200
    ? json_encode(['daily' => ['time' => ['2025-01-01'], 'temperature_2m_mean' => [1.5], 'temperature_2m_min' => [-1.0],
                                'temperature_2m_max' => [4.0], 'shortwave_radiation_sum' => [3.6]]])
    : json_encode(['error' => true, 'reason' => 'Too many requests']);
