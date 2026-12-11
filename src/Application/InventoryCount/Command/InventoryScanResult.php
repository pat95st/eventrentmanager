<?php

declare(strict_types=1);

namespace App\Application\InventoryCount\Command;

/** Immediate feedback for one scan (shown on the phone). */
final class InventoryScanResult
{
    public function __construct(
        public readonly ?string $clientId,
        public readonly string $code,
        public readonly string $category, // InventoryCountItemCategory value
        public readonly ?string $inventoryNumberId,
        public readonly ?string $label,
        public readonly string $message,
        public readonly bool $duplicate,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'client_id' => $this->clientId,
            'code' => $this->code,
            'category' => $this->category,
            'inventory_number_id' => $this->inventoryNumberId,
            'label' => $this->label,
            'message' => $this->message,
            'duplicate' => $this->duplicate,
        ];
    }
}
