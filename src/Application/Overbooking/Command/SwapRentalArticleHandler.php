<?php

declare(strict_types=1);

namespace App\Application\Overbooking\Command;

use App\Application\Command\CommandHandlerInterface;
use App\Application\Command\CommandInterface;
use App\Application\Overbooking\ArticleAlternatives;
use App\Application\Rental\RentalBundlePlanner;
use App\Domain\Article\ArticleBundleComponentRepositoryInterface;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\Rental\RentalBundle;
use App\Domain\Rental\RentalBundleRepositoryInterface;
use App\Domain\Rental\RentalIssuedItemRepositoryInterface;
use App\Domain\Rental\RentalItem;
use App\Domain\Rental\RentalItemRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Rental\RentalSetBookingRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Moves planned pieces of an article to an alternative. At most the pieces
 * that are not issued yet can be moved. Pieces that are not part of a
 * booked bundle or set are moved first; if more are needed, the allocations
 * of booked bundles (those offering the alternative first) and then of sets
 * are moved along, so that bundles and sets keep matching the positions.
 * Tours are excluded because their extra quantities per stop are kept in
 * sync separately.
 *
 * Returns the number of pieces moved.
 */
final class SwapRentalArticleHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly RentalRepositoryInterface $rentals,
        private readonly RentalItemRepositoryInterface $items,
        private readonly RentalIssuedItemRepositoryInterface $issuedItems,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ArticleAlternatives $alternatives,
        private readonly RentalBundleRepositoryInterface $rentalBundles,
        private readonly RentalBundlePlanner $bundlePlanner,
        private readonly ArticleBundleComponentRepositoryInterface $bundleComponents,
        private readonly ?RentalSetBookingRepositoryInterface $setBookings = null,
    ) {
    }

    public function handle(CommandInterface $command): mixed
    {
        assert($command instanceof SwapRentalArticle);

        $rental = $this->rentals->findById($command->rentalId) ?? throw new NotFoundException('Die Veranstaltung wurde nicht gefunden.');
        if ($rental->isTour) {
            throw new ValidationException(['quantity' => 'Bei Touren lässt sich Material hier nicht umbuchen. Bitte die Positionen auf der Tour selbst anpassen.']);
        }
        if (!$this->alternatives->isAlternative($command->articleId, $command->alternativeId)) {
            throw new ValidationException(['alternativeId' => 'Der gewählte Artikel ist keine hinterlegte Alternative.']);
        }
        $alternative = $this->articles->findById($command->alternativeId);
        if ($alternative === null || $alternative->isBundle) {
            throw new ValidationException(['alternativeId' => 'Der gewählte Alternativartikel wurde nicht gefunden.']);
        }
        $item = $this->items->findByRentalAndArticle($rental->id, $command->articleId);
        if ($item === null) {
            throw new ValidationException(['articleId' => 'Der Artikel ist in dieser Veranstaltung nicht eingeplant.']);
        }

        $quantity = filter_var(trim($command->quantity), FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1) {
            throw new ValidationException(['quantity' => 'Bitte eine Menge von mindestens 1 angeben.']);
        }
        $issued = $this->issuedItems->countByRentalAndArticle($rental->id, $command->articleId);
        $movable = max(0, $item->quantity - $issued);
        if ($quantity > $movable) {
            throw new ValidationException(['quantity' => $movable === 0
                ? 'Alle eingeplanten Exemplare sind bereits ausgegeben und können nicht mehr umgebucht werden.'
                : "Es lassen sich höchstens {$movable} Exemplare umbuchen (bereits ausgegeben: {$issued})."]);
        }

        $requiredByBundles = $this->bundlePlanner->requiredQuantity($rental->id, $command->articleId);
        $standalone = max(0, $item->quantity - $requiredByBundles);
        $remaining = max(0, $quantity - $standalone);
        if ($remaining > 0) {
            $remaining = $this->moveBundleAllocations($rental->id, $command->articleId, $command->alternativeId, $remaining);
        }
        if ($remaining > 0) {
            $this->moveSetAllocations($rental->id, $command->articleId, $command->alternativeId, $remaining);
        }

        $now = new DateTimeImmutable();
        $item->quantity -= $quantity;
        $item->updatedAt = $now;
        if ($item->quantity <= 0 && $item->tourExtraQuantity === 0) {
            $this->items->delete($item->id);
        } else {
            $this->items->save($item);
        }

        $target = $this->items->findByRentalAndArticle($rental->id, $command->alternativeId);
        if ($target !== null) {
            $target->quantity += $quantity;
            $target->updatedAt = $now;
        } else {
            $target = new RentalItem(
                id: Uuid::v4(),
                rentalId: $rental->id,
                articleId: $command->alternativeId,
                quantity: $quantity,
                accessoryChecked: false,
                createdAt: $now,
                updatedAt: $now,
            );
        }
        $this->items->save($target);

        return $quantity;
    }

    /** @return int pieces still to move */
    private function moveBundleAllocations(string $rentalId, string $from, string $to, int $remaining): int
    {
        $bundles = $this->rentalBundles->findByRental($rentalId);
        // Bundles whose component offers the alternative first.
        usort($bundles, fn (RentalBundle $a, RentalBundle $b) => $this->offersAlternative($b, $from, $to) <=> $this->offersAlternative($a, $from, $to));
        foreach ($bundles as $rentalBundle) {
            if ($remaining <= 0) {
                break;
            }
            $allocations = $this->bundlePlanner->allocationsOf($rentalBundle);
            $moved = min($allocations[$from] ?? 0, $remaining);
            if ($moved <= 0) {
                continue;
            }
            $rentalBundle->allocations = self::move($allocations, $from, $to, $moved);
            $rentalBundle->updatedAt = new DateTimeImmutable();
            $this->rentalBundles->save($rentalBundle);
            $remaining -= $moved;
        }

        return $remaining;
    }

    private function moveSetAllocations(string $rentalId, string $from, string $to, int $remaining): void
    {
        foreach ($this->setBookings?->findByRental($rentalId) ?? [] as $booking) {
            if ($remaining <= 0) {
                return;
            }
            $moved = min($booking->allocations[$from] ?? 0, $remaining);
            if ($moved <= 0) {
                continue;
            }
            $booking->allocations = self::move($booking->allocations, $from, $to, $moved);
            $this->setBookings->save($booking);
            $remaining -= $moved;
        }
    }

    private function offersAlternative(RentalBundle $rentalBundle, string $from, string $to): int
    {
        foreach ($this->bundleComponents->findByBundle($rentalBundle->bundleArticleId) as $component) {
            if ($component->componentArticleId === $from && in_array($to, $component->alternativeArticleIds, true)) {
                return 1;
            }
        }

        return 0;
    }

    /**
     * @param array<string, int> $allocations
     * @return array<string, int>
     */
    private static function move(array $allocations, string $from, string $to, int $quantity): array
    {
        $allocations[$from] = ($allocations[$from] ?? 0) - $quantity;
        if ($allocations[$from] <= 0) {
            unset($allocations[$from]);
        }
        $allocations[$to] = ($allocations[$to] ?? 0) + $quantity;

        return $allocations;
    }
}
