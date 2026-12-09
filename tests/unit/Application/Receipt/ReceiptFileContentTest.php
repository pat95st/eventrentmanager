<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Receipt;

use App\Application\Receipt\Command\CreateReceipt;
use App\Application\Receipt\Command\CreateReceiptHandler;
use App\Application\Receipt\Command\UpdateReceipt;
use App\Application\Receipt\Command\UpdateReceiptHandler;
use App\Domain\DocumentStorage\DocumentStorageAssignmentRepositoryInterface;
use App\Domain\DocumentStorage\DocumentStorageTargetRepositoryInterface;
use App\Domain\DocumentStorage\DocumentStorageUploadLogRepositoryInterface;
use App\Domain\Exception\ValidationException;
use App\Domain\Receipt\Receipt;
use App\Domain\Receipt\ReceiptRepositoryInterface;
use App\Domain\Supplier\Supplier;
use App\Domain\Supplier\SupplierRepositoryInterface;
use App\Domain\Supplier\SupplierType;
use App\Infrastructure\DocumentStorage\DocumentStoragePusher;
use App\Infrastructure\DocumentStorage\StorageClientFactory;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Shared\InMemoryFile;
use Codeception\Test\Unit;
use DateTimeImmutable;
use ReflectionClass;
use Tests\Unit\Shared\InMemoryFileTest;

/** Receipts whose document is sent as bytes (MCP, base64) instead of a multipart upload. */
final class ReceiptFileContentTest extends Unit
{
    private string $dir;
    /** @var array<string, Receipt> */
    private array $saved = [];

    protected function _before(): void
    {
        $this->dir = sys_get_temp_dir() . '/receipt-file-content-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->saved = [];
    }

    protected function _after(): void
    {
        foreach (glob($this->dir . '/receipts/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->dir . '/receipts');
        @rmdir($this->dir);
    }

    public function testCreatesAReceiptFromBytes(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n";

        $id = $this->createHandler()->handle($this->create(new InMemoryFile($pdf, '../../Rechnung 4711.PNG')));

        $receipt = $this->saved[$id];
        $this->assertSame('Rechnung 4711.pdf', $receipt->originalFilename, 'path removed, extension follows the content');
        $this->assertSame($id . '.pdf', $receipt->storedFilename);
        $this->assertSame('application/pdf', $receipt->mimeType);
        $this->assertSame(strlen($pdf), $receipt->sizeBytes);
        $this->assertSame($pdf, file_get_contents($this->dir . '/receipts/' . $id . '.pdf'));
        $this->assertSame('119.00', $receipt->amount);
    }

    public function testRejectsFilesOfOtherTypes(): void
    {
        try {
            $this->createHandler()->handle($this->create(new InMemoryFile("PK\x03\x04 zip archive", 'beleg.pdf')));
            $this->fail('Only PDF, JPG and PNG are allowed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('document', $e->errors());
        }
        $this->assertSame([], $this->saved);
    }

    public function testStillRequiresADocument(): void
    {
        $this->expectException(ValidationException::class);
        $this->createHandler()->handle($this->create(null));
    }

    public function testReplacesTheDocumentOfAnExistingReceipt(): void
    {
        $handler = $this->createHandler();
        $id = $handler->handle($this->create(new InMemoryFile("%PDF-1.4\n%%EOF\n", 'alt.pdf')));

        $update = new UpdateReceiptHandler($this->receipts(), $this->suppliers(), new LocalFileStorage($this->dir), $this->pusher());
        $update->handle(new UpdateReceipt($id, 's1', 'R-4711', '119,00', '2026-11-30', 'werkzeug', '', null, new InMemoryFile(InMemoryFileTest::png(), 'foto')));

        $receipt = $this->saved[$id];
        $this->assertSame('foto.png', $receipt->originalFilename);
        $this->assertSame($id . '.png', $receipt->storedFilename);
        $this->assertSame('image/png', $receipt->mimeType);
        $this->assertFileDoesNotExist($this->dir . '/receipts/' . $id . '.pdf', 'the old document is removed');
        $this->assertFileExists($this->dir . '/receipts/' . $id . '.png');
    }

    private function create(?InMemoryFile $file): CreateReceipt
    {
        return new CreateReceipt('s1', 'R-4711', '119,00', '2026-11-30', 'werkzeug', '', null, $file);
    }

    private function createHandler(): CreateReceiptHandler
    {
        return new CreateReceiptHandler($this->receipts(), $this->suppliers(), new LocalFileStorage($this->dir), $this->pusher());
    }

    private function receipts(): ReceiptRepositoryInterface
    {
        return $this->makeEmpty(ReceiptRepositoryInterface::class, [
            'save' => function (Receipt $receipt): void {
                $this->saved[$receipt->id] = clone $receipt;
            },
            'findById' => fn (string $id): ?Receipt => isset($this->saved[$id]) ? clone $this->saved[$id] : null,
        ]);
    }

    private function suppliers(): SupplierRepositoryInterface
    {
        $now = new DateTimeImmutable();

        return $this->makeEmpty(SupplierRepositoryInterface::class, [
            'findById' => static fn (string $id): ?Supplier => $id === 's1' ? new Supplier('s1', 'Thomann', SupplierType::Kauf, 'Hans-Thomann-Str. 1', '96138', 'Burgebrach', null, null, null, $now, $now) : null,
        ]);
    }

    private function pusher(): DocumentStoragePusher
    {
        return new DocumentStoragePusher(
            $this->makeEmpty(DocumentStorageAssignmentRepositoryInterface::class, ['findEnabledForDocumentType' => []]),
            $this->makeEmpty(DocumentStorageTargetRepositoryInterface::class),
            $this->makeEmpty(DocumentStorageUploadLogRepositoryInterface::class),
            (new ReflectionClass(StorageClientFactory::class))->newInstanceWithoutConstructor(),
        );
    }
}
