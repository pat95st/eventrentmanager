<?php

declare(strict_types=1);

namespace App\Application\Cable\Command;

use App\Application\Command\CommandInterface;

/** Leitungstyp anlegen (id null) oder ändern. */
final class SaveCableType implements CommandInterface
{
    /** @param string[] $connectorIds */
    public function __construct(
        public readonly ?string $id,
        public readonly string $name,
        public readonly ?string $description,
        /** @var string[] inspection type ids (migration 190) */
        public readonly array $inspectionTypeIds,
        public readonly ?string $protectionClass,
        public readonly array $connectorIds,
        public readonly ?string $sortOrder = null,
        // Migration 157: cables of this type are analog multicores (never require an electrical inspection).
        public readonly bool $isAnalogMulticore = false,
    ) {
    }
}
