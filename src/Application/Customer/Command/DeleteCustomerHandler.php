<?php

declare(strict_types=1);

namespace App\Application\Customer\Command;

use App\Application\Audit\AuditRedactor;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Domain\Customer\CustomerContactRepositoryInterface;
use App\Domain\Customer\CustomerDocumentCheckInterface;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Exception\NotFoundException;

final class DeleteCustomerHandler implements CommandHandlerInterface
{
    /**
     * Without documents to retain, the audit log entries of the customer are
     * blacked out after the deletion (GDPR); with documents they are kept for
     * the retention period like the documents themselves.
     */
    public function __construct(
        private readonly CustomerRepositoryInterface $customers,
        private readonly ?CustomerDocumentCheckInterface $documents = null,
        private readonly ?AuditRedactor $auditRedactor = null,
        private readonly ?CustomerContactRepositoryInterface $contacts = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof DeleteCustomer);

        $customer = $this->customers->findById($command->id);
        if ($customer === null) {
            throw new NotFoundException("Kunde \"{$command->id}\" wurde nicht gefunden.");
        }

        $redact = $this->auditRedactor !== null && $this->documents !== null && !$this->documents->hasDocuments($customer->id);
        $contactIds = $redact && $this->contacts !== null
            ? array_map(static fn ($contact) => $contact->id, $this->contacts->findByCustomerId($customer->id))
            : [];

        $this->customers->delete($command->id);

        if ($redact) {
            $this->auditRedactor->redactCustomer($customer->id, $customer->customerNumber, $contactIds);
        }

        return null;
    }
}
