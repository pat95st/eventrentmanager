<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalNumberGeneratorInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/** Creates a subrental as draft (does not count towards availability yet). */
final class CreateSubrentalHandler implements CommandHandlerInterface
{
    use ValidatesSubrentalInput;

    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly RentalRepositoryInterface $rentals,
        private readonly ArticleRepositoryInterface $articles,
        private readonly SubrentalNumberGeneratorInterface $numbers,
    ) {
    }

    public function handle(CommandInterface $command): string
    {
        assert($command instanceof CreateSubrental);

        [$errors, $data] = $this->validateSubrentalInput($this->suppliers, $this->rentals, $this->articles, $command->input);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $now = new DateTimeImmutable();
        $subrental = new Subrental(
            id: Uuid::v4(),
            subrentalNumber: $this->numbers->next(),
            supplierId: $data['supplierId'],
            rentalId: $data['rentalId'],
            status: SubrentalStatus::Draft,
            rentFrom: $data['rentFrom'],
            rentUntil: $data['rentUntil'],
            returnDueAt: $data['returnDueAt'],
            directBilling: $data['directBilling'],
            extraCosts: $data['extraCosts'],
            extraCostsNote: $data['extraCostsNote'],
            receiptId: null,
            actualCost: null,
            note: $data['note'],
            orderedAt: null,
            returnedAt: null,
            createdAt: $now,
            updatedAt: $now,
        );
        $this->subrentals->save($subrental);

        $items = [];
        foreach ($data['items'] ?? [] as $index => $row) {
            $items[] = new SubrentalItem(
                id: Uuid::v4(),
                subrentalId: $subrental->id,
                sortOrder: $index,
                articleId: $row['articleId'],
                description: $row['description'],
                quantity: $row['quantity'],
                pricingMode: $row['pricingMode'],
                unitPrice: $row['unitPrice'],
                supplierSerials: $row['supplierSerials'],
            );
        }
        $this->subrentals->replaceItems($subrental->id, $items);

        return $subrental->id;
    }
}
