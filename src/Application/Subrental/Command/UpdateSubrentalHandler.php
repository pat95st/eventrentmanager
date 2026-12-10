<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Subrental\SubrentalRules;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Changes header data of a subrental (until completed/cancelled). Positions
 * can only be replaced while nothing was received, returned or handed out
 * yet (see SubrentalRules::itemsEditable()).
 */
final class UpdateSubrentalHandler implements CommandHandlerInterface
{
    use ValidatesSubrentalInput;

    public function __construct(
        private readonly SubrentalRepositoryInterface $subrentals,
        private readonly SubrentalIssueRepositoryInterface $issues,
        private readonly SupplierRepositoryInterface $suppliers,
        private readonly RentalRepositoryInterface $rentals,
        private readonly ArticleRepositoryInterface $articles,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof UpdateSubrental);

        $subrental = $this->subrentals->findById($command->id);
        if ($subrental === null) {
            throw new NotFoundException("Fremdanmietung \"{$command->id}\" wurde nicht gefunden.");
        }
        if (!$subrental->isEditable()) {
            throw new ConflictException('Eine abgeschlossene oder stornierte Fremdanmietung kann nicht mehr bearbeitet werden.');
        }

        [$errors, $data] = $this->validateSubrentalInput($this->suppliers, $this->rentals, $this->articles, $command->input);
        $existingItems = $this->subrentals->findItemsBySubrental($subrental->id);
        $itemsEditable = SubrentalRules::itemsEditable($subrental, $existingItems, $this->issues);
        if ($data['items'] !== null && !$itemsEditable) {
            $errors['items'] = 'Die Positionen können nicht mehr geändert werden, da bereits Material erhalten, zurückgegeben oder ausgegeben wurde.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $subrental->supplierId = $data['supplierId'];
        $subrental->rentalId = $data['rentalId'];
        $subrental->rentFrom = $data['rentFrom'];
        $subrental->rentUntil = $data['rentUntil'];
        if ($subrental->returnDueAt != $data['returnDueAt']) {
            $subrental->dueReminderSentAt = null;
            $subrental->overdueReminderSentAt = null;
        }
        $subrental->returnDueAt = $data['returnDueAt'];
        $subrental->directBilling = $data['directBilling'];
        if ($subrental->directBilling) {
            // Invoiced to the organizer directly: no receipt / actual cost on our side.
            $subrental->receiptId = null;
            $subrental->actualCost = null;
        }
        $subrental->extraCosts = $data['extraCosts'];
        $subrental->extraCostsNote = $data['extraCostsNote'];
        $subrental->note = $data['note'];
        $subrental->updatedAt = new DateTimeImmutable();
        $this->subrentals->save($subrental);

        if ($data['items'] !== null) {
            $existingIds = array_map(static fn (SubrentalItem $item) => $item->id, $existingItems);
            $items = [];
            foreach ($data['items'] as $index => $row) {
                $id = $row['id'] !== null && in_array($row['id'], $existingIds, true) ? $row['id'] : Uuid::v4();
                $items[] = new SubrentalItem(
                    id: $id,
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
        }

        return null;
    }
}
