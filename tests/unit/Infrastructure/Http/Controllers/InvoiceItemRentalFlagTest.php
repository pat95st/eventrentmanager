<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Http\Controllers;

use App\Infrastructure\Http\Controllers\InvoiceController;
use App\Infrastructure\Http\Request;
use Codeception\Test\Unit;

/**
 * Regression: the per-row "rental item" checkbox used to be named
 * is_rental_item[]. Browsers submit only checked checkboxes, so the array was
 * shorter than article_id[] and the flags were assigned to the wrong rows
 * (row A unchecked, row B checked -> A became the rental item). The form now
 * submits one hidden is_rental_item[] value per row; these tests pin both the
 * form markup and the controller's positional mapping.
 */
final class InvoiceItemRentalFlagTest extends Unit
{
    private const VIEW = __DIR__ . '/../../../../../resources/views/invoices/form.php';

    public function testMixedRowsKeepTheirRentalFlags(): void
    {
        $items = $this->itemsFromPost([
            'article_id' => ['art-a', 'art-b', 'art-c'],
            'quantity' => ['1', '2', '3'],
            'unit_price' => ['10.00', '20.00', '30.00'],
            'line_note' => ['', '', ''],
            'sort_order' => ['0', '1', '2'],
            // What the fixed form submits: one value per row, unchecked = "0".
            'is_rental_item' => ['0', '1', '0'],
        ]);

        $this->assertSame(['art-a', 'art-b', 'art-c'], array_column($items, 'article_id'));
        $this->assertSame(['0', '1', '0'], array_column($items, 'is_rental_item'));
    }

    public function testItemRowTemplateSubmitsOneRentalValuePerRow(): void
    {
        $view = (string) file_get_contents(self::VIEW);
        $this->assertSame(1, preg_match('~<template id="invoice-item-row-template">(.*?)</template>~s', $view, $match));
        $template = $match[1];

        // Exactly one submitted field per row, and it must not be a checkbox.
        $this->assertSame(1, preg_match_all('~name="is_rental_item\[\]"~', $template));
        $this->assertMatchesRegularExpression(
            '~<input type="hidden" name="is_rental_item\[\]"[^>]*class="invoice-item-is-rental-value"~',
            $template,
        );
        $this->assertDoesNotMatchRegularExpression('~<input type="checkbox"[^>]*name=~', $template);
        $this->assertStringContainsString('invoice-item-is-rental ', $template);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<int, array<string, string>>
     */
    private function itemsFromPost(array $post): array
    {
        // itemsFromRequest() touches none of the injected services.
        $controller = (new \ReflectionClass(InvoiceController::class))->newInstanceWithoutConstructor();

        $request = new Request('POST', '/rechnungen', [], $post, []);

        return (new \ReflectionMethod($controller, 'itemsFromRequest'))->invoke($controller, $request);
    }
}
