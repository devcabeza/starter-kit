<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Application\Auth\Actions\SendMagicLinkAction;
use App\Application\Auth\Actions\VerifyMagicLinkTokenAction;
use App\Application\Auth\DTOs\SendMagicLinkDTO;
use App\Application\Auth\DTOs\VerifyMagicLinkDTO;
use App\Domain\Auth\Exceptions\InvalidMagicLinkTokenException;
use App\Domain\Auth\Exceptions\MagicLinkTokenAlreadyUsedException;
use App\Domain\Auth\Exceptions\MagicLinkTokenExpiredException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\User as EloquentUser;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController extends Controller
{
    public function requestMagicLink(Request $request, SendMagicLinkAction $action): JsonResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $action->execute(new SendMagicLinkDTO(
            email: $validated['email'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        ));

        return ApiResponse::success(
            message: 'Código de verificación enviado.',
        );
    }

    public function verifyMagicLink(Request $request, VerifyMagicLinkTokenAction $action): JsonResponse
    {
        /** @var array{email: string, token: string, device_name?: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'size:6'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ]);

        try {
            $domainUser = $action->execute(new VerifyMagicLinkDTO(
                email: $validated['email'],
                token: $validated['token'],
            ));
        } catch (InvalidMagicLinkTokenException|MagicLinkTokenExpiredException|MagicLinkTokenAlreadyUsedException $e) {
            return ApiResponse::error($e->getMessage(), statusCode: 422);
        }

        $eloquentUser = EloquentUser::query()->findOrFail($domainUser->id);
        $expiresAt = new DateTimeImmutable('+30 days');
        $token = $eloquentUser->createToken(
            name: $validated['device_name'] ?? 'nativephp-mobile',
            abilities: ['*'],
            expiresAt: $expiresAt,
        );

        return ApiResponse::success([
            'token' => $token->plainTextToken,
            'expires_at' => $expiresAt->format(DATE_ATOM),
            'user' => [
                'id' => $domainUser->id,
                'name' => $domainUser->name,
                'email' => $domainUser->email,
            ],
        ], 'Autenticación completada con éxito.');
    }
}
