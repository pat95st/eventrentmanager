<?php

declare(strict_types=1);

namespace App\Application\Audit\Command;

use App\Application\Command\CommandInterface;
use App\Domain\Audit\AuditFilter;

/** Export of the (filtered) audit log as ZIP with CSV and GDPdU index.xml (decision F11). */
final class ExportAuditLog implements CommandInterface
{
    public function __construct(public readonly AuditFilter $filter)
    {
    }
}
