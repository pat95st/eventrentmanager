<?php

declare(strict_types=1);

namespace App\Application\Audit\Command;

use App\Application\Audit\AuditChainVerifier;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditCheckResult;

final class VerifyAuditLogHandler implements CommandHandlerInterface
{
    public function __construct(private readonly AuditChainVerifier $verifier)
    {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof VerifyAuditLog);

        return $this->verifier->verify(AuditCheckResult::TRIGGER_MANUAL);
    }
}
