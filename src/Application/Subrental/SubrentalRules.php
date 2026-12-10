<?php

declare(strict_types=1);

namespace App\Application\Subrental;

use App\Domain\Exception\NotFoundException;
use App\Domain\Subrental\Subrental;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalItem;
use App\Domain\Subrental\SubrentalRepositoryInterface;
use App\Domain\Subrental\SubrentalStatus;
use DateTimeImmutable;

/** Shared rules of the subrental handlers. */
final class SubrentalRules
{
    /** @param SubrentalItem[] $items */
    public static function itemsEditable(Subrental $subrental, array $items, SubrentalIssueRepositoryInterface $issues): bool
    {
        if ($subrental->status !== SubrentalStatus::Draft && $subrental->status !== SubrentalStatus::Ordered) {
            return false;
        }
        foreach ($items as $item) {
            if ($item->receivedQuantity > 0 || $item->returnedQuantity > 0) {
                return false;
            }
        }

        return $issues->findByItems(array_map(static fn (SubrentalItem $item) => $item->id, $items)) === [];
    }

    public static function require(SubrentalRepositoryInterface $subrentals, string $id): Subrental
    {
        $subrental = $subrentals->findById($id);
        if ($subrental === null) {
            throw new NotFoundException("Fremdanmietung \"{$id}\" wurde nicht gefunden.");
        }

        return $subrental;
    }

    /**
     * Moves the status forward after receiving/returning positions:
     * every article position received => "received"; every article position returned
     * to the supplier => "returned" (free text positions such as
     * consumables are not returned).
     */
    public static function advanceStatus(SubrentalRepositoryInterface $subrentals, Subrental $subrental, DateTimeImmutable $now): void
    {
        $items = $subrentals->findItemsBySubrental($subrental->id);
        if ($items === [] || !$subrental->status->awaitsReturn()) {
            return;
        }
        $articleItems = array_values(array_filter($items, static fn (SubrentalItem $item) => $item->isArticle()));
        $allReturned = $articleItems !== [] && array_reduce($articleItems, static fn (bool $carry, SubrentalItem $item) => $carry && $item->isFullyReturned(), true);
        // Free text positions (transport, consumables) are never received individually.
        $allReceived = $articleItems !== [] && array_reduce($articleItems, static fn (bool $carry, SubrentalItem $item) => $carry && $item->isFullyReceived(), true);

        if ($allReturned) {
            $subrental->status = SubrentalStatus::Returned;
            $subrental->returnedAt = $now;
        } elseif ($allReceived && $subrental->status === SubrentalStatus::Ordered) {
            $subrental->status = SubrentalStatus::Received;
        } else {
            return;
        }
        $subrental->updatedAt = $now;
        $subrentals->save($subrental);
    }
}
