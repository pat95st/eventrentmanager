<?php

declare(strict_types=1);

namespace App\Application\Subrental\Command;

use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Rental\RentalRepositoryInterface;
use App\Domain\Subrental\SubrentalPricingMode;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Shared\Money;
use DateTimeImmutable;

/** Validation shared by Create-/UpdateSubrentalHandler. */
trait ValidatesSubrentalInput
{
    /**
     * @return array{0: array<string, string>, 1: array{
     *     supplierId: string, rentalId: ?string, rentFrom: DateTimeImmutable, rentUntil: DateTimeImmutable,
     *     returnDueAt: DateTimeImmutable, directBilling: bool, extraCosts: string, extraCostsNote: ?string, note: ?string,
     *     items: ?list<array{id: ?string, articleId: ?string, description: ?string, quantity: int, pricingMode: SubrentalPricingMode, unitPrice: string, supplierSerials: ?string}>
     * }}
     */
    private function validateSubrentalInput(
        SupplierRepositoryInterface $suppliers,
        RentalRepositoryInterface $rentals,
        ArticleRepositoryInterface $articles,
        SubrentalInput $input,
    ): array {
        $errors = [];

        $supplierId = trim($input->supplierId);
        if ($supplierId === '') {
            $errors['supplierId'] = 'Bitte einen Lieferanten auswählen.';
        } elseif ($suppliers->findById($supplierId) === null) {
            $errors['supplierId'] = 'Der gewählte Lieferant wurde nicht gefunden.';
        }

        $rentalId = trim($input->rentalId) !== '' ? trim($input->rentalId) : null;
        if ($rentalId !== null && $rentals->findById($rentalId) === null) {
            $errors['rentalId'] = 'Die gewählte Veranstaltung wurde nicht gefunden.';
        }
        if ($input->directBilling && $rentalId === null) {
            $errors['directBilling'] = 'Eine Direktabrechnung an den Veranstalter ist nur mit verknüpfter Veranstaltung möglich.';
        }

        $rentFrom = self::parseDate($input->rentFrom);
        $rentUntil = self::parseDate($input->rentUntil);
        if ($rentFrom === null) {
            $errors['rentFrom'] = 'Bitte einen gültigen Mietbeginn angeben.';
        }
        if ($rentUntil === null) {
            $errors['rentUntil'] = 'Bitte ein gültiges Mietende angeben.';
        }
        if ($rentFrom !== null && $rentUntil !== null && $rentUntil < $rentFrom) {
            $errors['rentUntil'] = 'Das Mietende darf nicht vor dem Mietbeginn liegen.';
        }

        $returnDueDate = trim($input->returnDueDate) !== '' ? self::parseDate($input->returnDueDate) : $rentUntil;
        $time = trim($input->returnDueTime) !== '' ? trim($input->returnDueTime) : '18:00';
        $returnDueAt = null;
        if ($returnDueDate === null || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            $errors['returnDueAt'] = 'Bitte eine gültige Rückgabefrist (Datum und Uhrzeit) angeben.';
        } else {
            $returnDueAt = new DateTimeImmutable($returnDueDate->format('Y-m-d') . ' ' . $time . ':00');
            if ($rentFrom !== null && $returnDueAt < $rentFrom) {
                $errors['returnDueAt'] = 'Die Rückgabefrist darf nicht vor dem Mietbeginn liegen.';
            }
        }

        $extraCosts = Money::normalize($input->extraCosts);
        if ($extraCosts === false) {
            $errors['extraCosts'] = 'Bitte gültige Nebenkosten angeben (z. B. 49,90).';
            $extraCosts = '0.00';
        }

        $items = null;
        if ($input->items !== null) {
            $items = [];
            foreach ($input->items as $raw) {
                $articleId = trim((string) ($raw['article_id'] ?? ''));
                $description = trim((string) ($raw['description'] ?? ''));
                if ($articleId === '' && $description === '') {
                    continue; // empty row
                }
                if ($articleId !== '' && $articles->findById($articleId) === null) {
                    $errors['items'] = 'Mindestens eine Position enthält einen unbekannten Artikel.';
                    continue;
                }
                $quantity = filter_var(trim((string) ($raw['quantity'] ?? '')), FILTER_VALIDATE_INT);
                if ($quantity === false || $quantity < 1 || $quantity > 99999) {
                    $errors['items'] = 'Bitte für jede Position eine Menge von mindestens 1 angeben.';
                    continue;
                }
                $pricingMode = SubrentalPricingMode::tryFrom((string) ($raw['pricing_mode'] ?? 'flat')) ?? SubrentalPricingMode::Flat;
                $unitPrice = Money::normalize((string) ($raw['unit_price'] ?? ''));
                if ($unitPrice === false) {
                    $errors['items'] = 'Bitte für jede Position einen gültigen Preis angeben (z. B. 12,50).';
                    continue;
                }
                if (mb_strlen($description) > 255) {
                    $errors['items'] = 'Eine Bezeichnung darf höchstens 255 Zeichen lang sein.';
                    continue;
                }
                $serials = trim((string) ($raw['supplier_serials'] ?? ''));
                $items[] = [
                    'id' => trim((string) ($raw['id'] ?? '')) !== '' ? trim((string) $raw['id']) : null,
                    'articleId' => $articleId !== '' ? $articleId : null,
                    'description' => $articleId === '' ? $description : ($description !== '' ? $description : null),
                    'quantity' => $quantity,
                    'pricingMode' => $pricingMode,
                    'unitPrice' => $unitPrice ?? '0.00',
                    'supplierSerials' => $serials !== '' ? $serials : null,
                ];
            }
        }

        $extraCostsNote = trim($input->extraCostsNote);
        if (mb_strlen($extraCostsNote) > 255) {
            $errors['extraCosts'] = 'Die Beschreibung der Nebenkosten darf höchstens 255 Zeichen lang sein.';
        }

        return [$errors, [
            'supplierId' => $supplierId,
            'rentalId' => $rentalId,
            'rentFrom' => $rentFrom ?? new DateTimeImmutable('today'),
            'rentUntil' => $rentUntil ?? new DateTimeImmutable('today'),
            'returnDueAt' => $returnDueAt ?? new DateTimeImmutable('today'),
            'directBilling' => $input->directBilling && $rentalId !== null,
            'extraCosts' => $extraCosts ?? '0.00',
            'extraCostsNote' => $extraCostsNote !== '' ? $extraCostsNote : null,
            'note' => trim($input->note) !== '' ? trim($input->note) : null,
            'items' => $items,
        ]];
    }

    private static function parseDate(string $raw): ?DateTimeImmutable
    {
        $raw = trim($raw);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);

        return $date !== false && $date->format('Y-m-d') === $raw ? $date : null;
    }
}
