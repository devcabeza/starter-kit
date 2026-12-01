<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Application\Auth\DTOs\RemoteAuthResultDTO;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;
use App\Ports\Out\Auth\RemoteAuthClientInterface;
use DateTimeImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

final class HttpRemoteAuthClient implements RemoteAuthClientInterface
{
    public function __construct(
        private readonly string $baseUrl,
    ) {}

    public function requestMagicLink(string $email): void
    {
        Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->acceptJson()
            ->post('/api/v1/auth/magic-link', [
                'email' => $email,
            ])
            ->throw();
    }

    public function verifyMagicLink(string $email, string $token, string $deviceName = 'nativephp-mobile'): RemoteAuthResultDTO
    {
        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->acceptJson()
                ->post('/api/v1/auth/verify', [
                    'email' => $email,
                    'token' => $token,
                    'device_name' => $deviceName,
                ])
                ->throw();
        } catch (RequestException $e) {
            if ($e->response->status() === 422) {
                $message = $e->response->json('message');
                throw new InvalidMagicLinkTokenException(
                    is_string($message) && $message !== '' ? $message : 'El código de verificación no es válido.',
                );
            }

            throw $e;
        }

        /** @var array{data: array{token: string, expires_at: string, user: array{id: int|string, name: string, email: string}}} $json */
        $json = $response->json();

        return new RemoteAuthResultDTO(
            remoteUserId: $json['data']['user']['id'],
            name: $json['data']['user']['name'],
            email: $json['data']['user']['email'],
            bearerToken: $json['data']['token'],
            expiresAt: new DateTimeImmutable($json['data']['expires_at']),
        );
    }
}
