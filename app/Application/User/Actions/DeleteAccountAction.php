<?php

declare(strict_types=1);

namespace App\Application\User\Actions;

use App\Application\User\DTOs\DeleteAccountDTO;
use App\Domain\Sync\Exceptions\NetworkRequiredException;
use App\Ports\Out\Persistence\UserRepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;

final class DeleteAccountAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly ?ConnectivityCheckerInterface $connectivity = null,
    ) {}

    public function execute(DeleteAccountDTO $dto): void
    {
        if ($this->connectivity !== null && ! $this->connectivity->isOnline()) {
            throw NetworkRequiredException::forOperation('account deletion');
        }

        $this->userRepository->delete($dto->userId);
    }
}
