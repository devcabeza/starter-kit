<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Application\Billing\Actions\SyncEntitlementFromPolarAction;
use App\Application\Billing\DTOs\SyncPolarEntitlementDTO;
use App\Domain\Billing\Enums\EntitlementStatus;
use App\Ports\Out\Persistence\UserRepositoryInterface;
use Danestves\LaravelPolar\Events\WebhookHandled;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;

class PolarEventListener
{
    public function __construct(
        private readonly SyncEntitlementFromPolarAction $syncEntitlement,
        private readonly UserRepositoryInterface $users,
    ) {}

    /**
     * Handle received Polar webhooks.
     */
    public function handle(WebhookHandled $event): void
    {
        $type = (string) ($event->payload['type'] ?? 'unknown');

        Log::info("Polar webhook received: {$type}", [
            'type' => $type,
        ]);

        if (! in_array($type, [
            'order.created',
            'subscription.created',
            'subscription.updated',
            'subscription.active',
            'subscription.canceled',
            'subscription.revoked',
        ], true)) {
            return;
        }

        /** @var array<string, mixed> $data */
        $data = is_array($event->payload['data'] ?? null) ? $event->payload['data'] : [];
        $userId = $this->resolveUserId($data);

        if ($userId === null) {
            Log::warning("Polar webhook [{$type}] could not resolve user.");

            return;
        }

        $status = $this->resolveStatus($type, $data);
        $plan = $this->resolvePlan($data);
        $subscriptionId = isset($data['id']) && is_string($data['id']) ? $data['id'] : null;
        $expiresAt = $this->resolveExpiresAt($data);

        $this->syncEntitlement->execute(new SyncPolarEntitlementDTO(
            userId: $userId,
            plan: $plan,
            status: $status,
            polarSubscriptionId: $subscriptionId,
            expiresAt: $expiresAt,
        ));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveUserId(array $data): int|string|null
    {
        $customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        $externalId = $customer['external_id'] ?? $metadata['user_id'] ?? null;
        if (is_int($externalId) || (is_string($externalId) && $externalId !== '')) {
            $user = $this->users->findById($externalId);
            if ($user !== null) {
                return $user->id;
            }
        }

        $email = $customer['email'] ?? null;
        if (is_string($email) && $email !== '') {
            $user = $this->users->findByEmail($email);
            if ($user !== null) {
                return $user->id;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveStatus(string $type, array $data): EntitlementStatus
    {
        return match ($type) {
            'subscription.revoked' => EntitlementStatus::Revoked,
            'subscription.canceled' => EntitlementStatus::Canceled,
            'subscription.updated' => match ((string) ($data['status'] ?? 'active')) {
                'revoked' => EntitlementStatus::Revoked,
                'canceled' => EntitlementStatus::Canceled,
                default => EntitlementStatus::Active,
            },
            default => EntitlementStatus::Active,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePlan(array $data): string
    {
        $product = is_array($data['product'] ?? null) ? $data['product'] : [];
        if (isset($product['name']) && is_string($product['name']) && $product['name'] !== '') {
            return $product['name'];
        }

        if (isset($data['product_id']) && is_string($data['product_id']) && $data['product_id'] !== '') {
            return $data['product_id'];
        }

        return 'pro';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveExpiresAt(array $data): ?DateTimeImmutable
    {
        $raw = $data['current_period_end'] ?? $data['ends_at'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }
    }
}
