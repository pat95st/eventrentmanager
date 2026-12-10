<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Subrental\Query\SubrentalReadModel;
use App\Application\Subrental\SubrentalIssueService;
use App\Application\Subrental\SubrentalRentalNotes;
use App\Domain\Rental\Rental;
use App\Domain\Subrental\SubrentalIssueRepositoryInterface;
use App\Domain\Subrental\SubrentalRepositoryInterface;

/**
 * Access of existing views and PDF generators (event page, issue/return
 * checklists, packing list, offer/order confirmation) to subrentals
 * (migration 199), like DepositLookup; set in bootstrap.php. Without it
 * everything is empty.
 */
final class SubrentalLookup
{
    private static ?SubrentalRepositoryInterface $subrentals = null;
    private static ?SubrentalIssueRepositoryInterface $issues = null;
    private static ?SubrentalReadModel $readModel = null;
    private static ?SubrentalRentalNotes $notes = null;
    private static ?SubrentalIssueService $issueService = null;

    public static function set(
        SubrentalRepositoryInterface $subrentals,
        SubrentalIssueRepositoryInterface $issues,
        SubrentalReadModel $readModel,
        SubrentalRentalNotes $notes,
        SubrentalIssueService $issueService,
    ): void {
        self::$subrentals = $subrentals;
        self::$issues = $issues;
        self::$readModel = $readModel;
        self::$notes = $notes;
        self::$issueService = $issueService;
    }

    public static function reset(): void
    {
        self::$subrentals = self::$issues = self::$readModel = self::$notes = self::$issueService = null;
    }

    public static function isAvailable(): bool
    {
        return self::$subrentals !== null;
    }

    /** Whether the article was ever subrented (inventory numbers are optional then). */
    public static function isSubrentedArticle(string $articleId): bool
    {
        return self::$subrentals?->isArticleUsed($articleId) ?? false;
    }

    /**
     * Foreign material of an event per article: pieces of the subrentals
     * linked to the event and pieces handed out (from any subrental).
     *
     * @return array<string, array{label: string, suppliers: list<string>, planned: int, issued: int, outstanding: int}> article id => data
     */
    public static function foreignByArticle(Rental $rental): array
    {
        if (self::$subrentals === null || self::$issues === null || self::$readModel === null) {
            return [];
        }
        $result = [];
        $linked = array_values(array_filter(self::$subrentals->findByRental($rental->id), static fn ($s) => $s->status->isActive()));
        foreach (self::$readModel->entries($linked) as $entry) {
            foreach ($entry->items as $view) {
                $articleId = $view->item->articleId;
                if ($articleId === null) {
                    continue;
                }
                $result[$articleId] ??= ['label' => $view->label, 'suppliers' => [], 'planned' => 0, 'issued' => 0, 'outstanding' => 0];
                $result[$articleId]['planned'] += $view->item->quantity;
                if (!in_array($entry->supplierName(), $result[$articleId]['suppliers'], true)) {
                    $result[$articleId]['suppliers'][] = $entry->supplierName();
                }
            }
        }
        foreach (self::$issues->findByRental($rental->id) as $issue) {
            if (!isset($result[$issue->articleId])) {
                $item = self::$subrentals->findItemById($issue->subrentalItemId);
                $subrental = $item !== null ? self::$subrentals->findById($item->subrentalId) : null;
                $supplierEntry = $subrental !== null ? self::$readModel->entry($subrental) : null;
                $result[$issue->articleId] = [
                    'label' => $item !== null ? self::$readModel->label($item) : '',
                    'suppliers' => $supplierEntry !== null ? [$supplierEntry->supplierName()] : [],
                    'planned' => 0,
                    'issued' => 0,
                    'outstanding' => 0,
                ];
            }
            $result[$issue->articleId]['issued'] += $issue->quantityIssued;
            $result[$issue->articleId]['outstanding'] += $issue->outstanding();
        }

        return $result;
    }

    /** @return list<string> */
    public static function deadlineWarnings(Rental $rental): array
    {
        return self::$notes?->deadlineWarnings($rental) ?? [];
    }

    /** @return list<array{supplier: string, lines: list<string>}> */
    public static function directBilledMaterial(?string $rentalId): array
    {
        return $rentalId !== null && $rentalId !== '' ? (self::$notes?->directBilledMaterial($rentalId) ?? []) : [];
    }

    public static function directBillingDocumentNote(?string $rentalId): ?string
    {
        return $rentalId !== null && $rentalId !== '' ? self::$notes?->directBillingDocumentNote($rentalId) : null;
    }

    /** @return list<array{subrental: \App\Domain\Subrental\Subrental, item: \App\Domain\Subrental\SubrentalItem, free: int}> */
    public static function issueCandidates(Rental $rental, string $articleId): array
    {
        return self::$issueService?->candidates($rental, $articleId) ?? [];
    }

    public static function remainingToIssue(Rental $rental, string $articleId): int
    {
        return self::$issueService?->remainingToIssue($rental, $articleId) ?? 0;
    }

    /** @return \App\Domain\Subrental\SubrentalIssue[] */
    public static function issuesFor(string $rentalId, string $articleId): array
    {
        return self::$issueService?->issuesFor($rentalId, $articleId) ?? [];
    }

    public static function foreignIssued(string $rentalId, string $articleId): int
    {
        return self::$issueService?->foreignIssued($rentalId, $articleId) ?? 0;
    }

    public static function foreignOutstanding(string $rentalId, string $articleId): int
    {
        return self::$issueService?->foreignOutstanding($rentalId, $articleId) ?? 0;
    }
}
