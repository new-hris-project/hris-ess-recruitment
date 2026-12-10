<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The Face Card from HRIS 3200 (GET {HRIS_ESS_URL}/facecard, the user 10-12-2026): the same data as the HRIS report Facecard,
 * no longer the informance database. HRIS checks the ESS token itself and decides whom the employee may see (the HRIS User
 * Group menu Facecard: everyone; otherwise the own team).
 */
class FaceCardService
{
    public function __construct(private string $token)
    {
    }

    /**
     * @return array{0: int, 1: array<string, mixed>} the status and the answer of HRIS ({success, message, data})
     * @throws RuntimeException when HRIS is not set or cannot be reached
     */
    public function get(array $query): array
    {
        $url = rtrim((string) config('services.hris_ess.url'), '/');
        if ($url === '') {
            Log::error('Face Card: HRIS_ESS_URL is not set.');
            throw new RuntimeException('HRIS_ESS_URL is not set.');
        }
        try {
            $response = Http::withToken($this->token)->withHeaders(['User-Agent' => 'api-employee-self-service'])->acceptJson()->timeout(30)
                ->get("$url/facecard", $query);
        } catch (Throwable $e) {
            Log::error('Face Card: HRIS unreachable: ' . $e::class);
            throw new RuntimeException('HRIS unreachable.');
        }
        $body = $response->json();
        if (! is_array($body) || ! array_key_exists('success', $body)) {
            Log::error('Face Card: HRIS answered ' . $response->status());
            throw new RuntimeException('HRIS answered ' . $response->status());
        }

        return [$response->status(), $body];
    }
}
