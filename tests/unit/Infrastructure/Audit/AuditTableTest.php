<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Audit;

use App\Application\Audit\AuditContext;
use App\Application\Audit\AuditLogger;
use App\Domain\Audit\AuditAction;
use App\Infrastructure\Persistence\Audit\AuditTable;
use Codeception\Test\Unit;
use PDO;
use Tests\Support\Fakes\InMemoryAuditLogRepository;

final class AuditTableTest extends Unit
{
    private PDO $pdo;
    private InMemoryAuditLogRepository $log;
    private AuditLogger $logger;

    protected function _before(): void
    {
        AuditContext::reset();
        AuditContext::forSystem('test');
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE offers (id TEXT PRIMARY KEY, offer_number TEXT, status TEXT, note TEXT, updated_at TEXT)');
        $this->pdo->exec('CREATE TABLE offer_items (id TEXT PRIMARY KEY, offer_id TEXT, article_id TEXT, quantity INTEGER, sort_order INTEGER)');
        $this->pdo->exec('CREATE TABLE smtp_settings (id INTEGER PRIMARY KEY, host TEXT, password TEXT)');
        $this->pdo->exec("INSERT INTO smtp_settings VALUES (1, 'old.example.org', 'a')");
        $this->pdo->exec('CREATE TABLE payment_methods (id TEXT PRIMARY KEY, name TEXT, is_default INTEGER)');
        $this->pdo->exec("INSERT INTO payment_methods VALUES ('p1', 'Überweisung', 1), ('p2', 'Bar', 0)");
        $this->log = new InMemoryAuditLogRepository();
        $this->logger = new AuditLogger($this->log);
    }

    protected function _after(): void
    {
        AuditContext::reset();
    }

    public function testDocumentLifecycle(): void
    {
        $table = $this->offers();
        $table->save('o1', fn () => $this->pdo->exec("INSERT INTO offers VALUES ('o1', NULL, 'draft', NULL, 't1')"));
        $table->saveChildren('items', 'o1', fn () => $this->pdo->exec("INSERT INTO offer_items VALUES ('i1', 'o1', 'a1', 2, 1)"));

        AuditContext::newCorrelation();
        $table->save('o1', fn () => $this->pdo->exec("UPDATE offers SET updated_at = 't2' WHERE id = 'o1'"));
        $table->saveChildren('items', 'o1', function (): void {
            $this->pdo->exec('DELETE FROM offer_items');
            $this->pdo->exec("INSERT INTO offer_items VALUES ('i2', 'o1', 'a1', 3, 1), ('i3', 'o1', 'a2', 1, 2)");
        });
        $table->save('o1', fn () => $this->pdo->exec("UPDATE offers SET offer_number = 'AN-1', status = 'sent' WHERE id = 'o1'"));

        $entries = $this->log->entries();
        self::assertSame([AuditAction::CREATED, AuditAction::CREATED, AuditAction::UPDATED, AuditAction::FINALIZED], array_map(static fn ($e) => $e->action, $entries));
        self::assertSame(['status' => [null, 'draft']], $entries[0]->changes, 'id, empty and ignored columns are not recorded');
        self::assertSame([null, ['article_id' => 'a1', 'quantity' => 2, 'sort_order' => 1]], $entries[1]->changes['items[1]']);
        self::assertSame([2, 3], $entries[2]->changes['items[1].quantity']);
        self::assertSame([null, ['article_id' => 'a2', 'quantity' => 1, 'sort_order' => 2]], $entries[2]->changes['items[2]']);
        self::assertSame('AN-1', $entries[3]->entityLabel);

        $table->delete('o1', function (): void {
            $this->pdo->exec('DELETE FROM offer_items');
            $this->pdo->exec('DELETE FROM offers');
        });
        $deleted = $this->log->entries()[4];
        self::assertSame(AuditAction::DELETED, $deleted->action);
        self::assertSame(['AN-1', null], $deleted->changes['offer_number']);
        self::assertArrayHasKey('items[2]', $deleted->changes);
    }

    public function testSingleChildIsFoundThroughItsParent(): void
    {
        $table = $this->offers();
        $this->pdo->exec("INSERT INTO offers VALUES ('o1', 'AN-1', 'sent', NULL, 't1')");
        $this->pdo->exec("INSERT INTO offer_items VALUES ('i1', 'o1', 'a1', 2, 1)");

        $table->saveChild('items', 'i1', fn () => $this->pdo->exec("UPDATE offer_items SET quantity = 5 WHERE id = 'i1'"));

        $entry = $this->log->entries()[0];
        self::assertSame('o1', $entry->entityId);
        self::assertSame([2, 5], $entry->changes['items[1].quantity']);
    }

    public function testSingletonSettingsNeverStoreSecrets(): void
    {
        $table = new AuditTable($this->pdo, $this->logger, 'settings', 'smtp_settings', singleton: 'smtp_settings');

        $table->saveSingleton(fn () => $this->pdo->exec("UPDATE smtp_settings SET host = 'new.example.org', password = 'b'"));

        $entry = $this->log->entries()[0];
        self::assertSame('smtp_settings', $entry->entityId);
        self::assertSame(['host' => ['old.example.org', 'new.example.org'], 'password' => ['***', '***']], $entry->changes);
    }

    public function testWriteTouchingSeveralRowsRecordsEachRow(): void
    {
        $table = new AuditTable($this->pdo, $this->logger, 'payment_method', 'payment_methods', labelColumns: ['name']);

        $table->saveAll(function (): void {
            $this->pdo->exec('UPDATE payment_methods SET is_default = 0');
            $this->pdo->exec("UPDATE payment_methods SET is_default = 1 WHERE id = 'p2'");
        });

        $entries = $this->log->entries();
        self::assertCount(2, $entries);
        self::assertSame(['Überweisung', 'Bar'], array_map(static fn ($e) => $e->entityLabel, $entries));
        self::assertSame(['is_default' => [1, 0]], $entries[0]->changes);
    }

    public function testKeyedChildrenAndColumnFilter(): void
    {
        $table = new AuditTable($this->pdo, $this->logger, 'offer', 'offers', only: ['note'], children: [
            'items' => ['table' => 'offer_items', 'fk' => 'offer_id', 'order' => 'id', 'key' => 'id', 'only' => ['quantity']],
        ]);
        $this->pdo->exec("INSERT INTO offers VALUES ('o1', NULL, 'draft', NULL, 't1')");
        $this->pdo->exec("INSERT INTO offer_items VALUES ('i1', 'o1', 'a1', 2, 1)");

        $table->save('o1', fn () => $this->pdo->exec("UPDATE offers SET status = 'sent' WHERE id = 'o1'"));
        $table->saveChildren('items', 'o1', fn () => $this->pdo->exec("UPDATE offer_items SET quantity = 4, sort_order = 9 WHERE id = 'i1'"));

        $entries = $this->log->entries();
        self::assertCount(1, $entries, 'status is not among the recorded columns');
        self::assertSame(['items[i1].quantity' => [2, 4]], $entries[0]->changes);
    }

    private function offers(): AuditTable
    {
        return new AuditTable(
            $this->pdo,
            $this->logger,
            'offer',
            'offers',
            labelColumns: ['offer_number'],
            children: ['items' => ['table' => 'offer_items', 'fk' => 'offer_id', 'order' => 'sort_order, id']],
            transitions: [['offer_number', null, AuditAction::FINALIZED], ['status', 'sent', AuditAction::ISSUED]],
        );
    }
}
