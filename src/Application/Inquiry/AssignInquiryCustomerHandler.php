<?php

declare(strict_types=1);

namespace App\Application\Inquiry;

use App\Application\Command\CommandBus;
use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Customer\Command\CreateCustomer;
use App\Domain\Customer\CustomerRepositoryInterface;
use App\Domain\Customer\CustomerType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Inquiry\InquiryRepositoryInterface;

/**
 * Links an inquiry with a customer (Migration 206). Without a customer id a
 * new customer is created from the contact data of the inquiry; missing
 * address data surface as validation errors of the customer.
 */
final class AssignInquiryCustomerHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InquiryRepositoryInterface $inquiries,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CommandBus $commands,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof AssignInquiryCustomer);

        $inquiry = $this->inquiries->findById($command->inquiryId);
        if ($inquiry === null) {
            throw new NotFoundException('Die Anfrage wurde nicht gefunden.');
        }

        if ($command->customerId !== null) {
            if ($this->customers->findById($command->customerId) === null) {
                throw new ValidationException(['customer_id' => 'Der gewählte Kunde wurde nicht gefunden.']);
            }
            $customerId = $command->customerId;
        } else {
            $company = trim((string) $inquiry->companyName);
            $customerId = (string) $this->commands->dispatch(new CreateCustomer(
                type: $company !== '' ? CustomerType::Geschaeftlich->value : CustomerType::Privat->value,
                companyName: $company !== '' ? $company : null,
                firstName: $inquiry->firstName,
                lastName: $inquiry->lastName,
                street: (string) $inquiry->street,
                addressLine2: null,
                postalCode: (string) $inquiry->postalCode,
                city: (string) $inquiry->city,
                phone: $inquiry->phone,
                email: $inquiry->email,
            ));
        }

        $inquiry->customerId = $customerId;
        $this->inquiries->save($inquiry);

        return $customerId;
    }
}
