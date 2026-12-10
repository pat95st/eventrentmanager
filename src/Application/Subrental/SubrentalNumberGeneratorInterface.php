<?php

declare(strict_types=1);

namespace App\Application\Subrental;

/** Allocates the next subrental number (numbering "subrental", e.g. FA-2026-0001). */
interface SubrentalNumberGeneratorInterface
{
    public function next(): string;
}
