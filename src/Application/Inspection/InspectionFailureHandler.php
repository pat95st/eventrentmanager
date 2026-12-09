<?php

declare(strict_types=1);

namespace App\Application\Inspection;

use App\Domain\Article\ArticleDisplayName;
use App\Domain\Article\ArticleRepositoryInterface;
use App\Domain\Inspection\Inspection;
use App\Domain\Inspection\InspectionProviderRepositoryInterface;
use App\Domain\Inspection\InspectionType;
use App\Domain\InventoryNumber\InventoryNumberRepositoryInterface;
use App\Domain\Manufacturer\ManufacturerRepositoryInterface;
use App\Domain\Rma\Rma;
use App\Domain\Rma\RmaKind;
use App\Domain\Rma\RmaRepositoryInterface;
use App\Shared\Uuid;
use DateTimeImmutable;

/**
 * Actions of a type after a failed inspection: create an RMA and notify.
 * The block of the unit needs no action, it follows from the status (see
 * InspectionGate).
 */
final class InspectionFailureHandler
{
    public function __construct(
        private readonly RmaRepositoryInterface $rmas,
        private readonly InventoryNumberRepositoryInterface $inventoryNumbers,
        private readonly ArticleRepositoryInterface $articles,
        private readonly ManufacturerRepositoryInterface $manufacturers,
        private readonly InspectionProviderRepositoryInterface $providers,
        private readonly ?InspectionNotifier $notifier = null,
        private readonly ?\App\Application\Federation\LocalInstanceInterface $instance = null,
    ) {
    }

    /** @return array{rmaId: ?string, notified: int} */
    public function handle(InspectionType $type, Inspection $inspection): array
    {
        $unit = $this->inventoryNumbers->findById($inspection->inventoryNumberId);
        $article = $unit !== null ? $this->articles->findById($unit->articleId) : null;
        $manufacturer = $article?->manufacturerId !== null ? $this->manufacturers->findById($article->manufacturerId) : null;
        $articleLabel = $article !== null ? ArticleDisplayName::of($article, $manufacturer) : '–';
        $number = $unit?->number ?? $inspection->inventoryNumberId;
        $violations = $inspection->violations();

        $rmaId = null;
        if ($type->onFailCreateRma) {
            $kind = $type->onFailRmaKind ?? RmaKind::Extern;
            $now = new DateTimeImmutable();
            $provider = $inspection->providerId !== null ? $this->providers->findById($inspection->providerId) : null;
            $rma = new Rma(
                id: Uuid::v4(),
                inventoryNumberId: $inspection->inventoryNumberId,
                kind: $kind,
                reason: sprintf('%s am %s nicht bestanden', $type->name, $inspection->inspectedAt->format('d.m.Y')),
                serviceProvider: $kind === RmaKind::Extern ? $provider?->name : null,
                rmaReference: null,
                sentAt: null,
                returnedAt: null,
                notes: implode("\n", array_filter([implode("\n", $violations), $inspection->notes], static fn ($v) => $v !== null && $v !== '')) ?: null,
                workedHours: null,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->rmas->save($rma);
            $rmaId = $rma->id;
        }

        $notified = 0;
        if ($type->onFailNotify && $this->notifier !== null) {
            $recipients = $this->notifier->failureRecipients($type);
            $subject = sprintf('%s nicht bestanden: %s', $type->name, $number);
            $lines = [
                sprintf('Die %s von %s (%s) am %s wurde nicht bestanden.', $type->name, $number, $articleLabel, $inspection->inspectedAt->format('d.m.Y')),
            ];
            if ($violations !== []) {
                $lines[] = '';
                $lines[] = 'Auffälligkeiten:';
                foreach ($violations as $violation) {
                    $lines[] = '- ' . $violation;
                }
            }
            if ($inspection->notes !== null) {
                $lines[] = '';
                $lines[] = 'Notizen: ' . $inspection->notes;
            }
            if ($type->onFailBlock) {
                $lines[] = '';
                $lines[] = 'Das Gerät ist für die Ausgabe gesperrt, bis eine bestandene Prüfung erfasst ist.';
            }
            if ($rmaId !== null) {
                $lines[] = 'Ein RMA-Vorgang wurde angelegt.';
            }
            $this->notifier->send($recipients, $type->notifyEmails, $subject, implode("\n", $lines), ($this->instance?->baseUrl() ?? '') . '/inventurnummern/' . $inspection->inventoryNumberId . '/pruefungen');
            $notified = count($recipients) + count($type->notifyEmails);
        }

        return ['rmaId' => $rmaId, 'notified' => $notified];
    }
}
