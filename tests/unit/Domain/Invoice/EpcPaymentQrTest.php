<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Invoice;

use App\Domain\Invoice\EpcPaymentQr;
use App\Domain\Settings\InvoicePdfSettings;
use Codeception\Test\Unit;

/** EPC QR code ("GiroCode") on invoices (migration 207). */
final class EpcPaymentQrTest extends Unit
{
    public function testPayloadFollowsTheEpcFormat(): void
    {
        $qr = EpcPaymentQr::create('Licht & Ton Verleih GmbH', 'de02 1203 0000 0000 2020 51', 'byladem1001', 1234.5, 'Rechnung RE-2026-0042');

        self::assertNotNull($qr);
        self::assertSame(
            "BCD\n002\n1\nSCT\nBYLADEM1001\nLicht & Ton Verleih GmbH\nDE02120300000000202051\nEUR1234.50\n\n\nRechnung RE-2026-0042",
            $qr->payload(),
        );
        self::assertSame('DE02 1203 0000 0000 2020 51', $qr->formattedIban());
    }

    public function testOptionalFieldsAreLeftOutAndTextsCut(): void
    {
        $qr = EpcPaymentQr::create(str_repeat('N', 80), 'DE02120300000000202051', 'invalid', 10.0, str_repeat('x', 200));

        self::assertNotNull($qr);
        self::assertNull($qr->bic);
        self::assertSame(70, mb_strlen($qr->name));
        self::assertSame(140, mb_strlen($qr->remittanceText));
        self::assertLessThanOrEqual(EpcPaymentQr::MAX_PAYLOAD_BYTES, strlen($qr->payload()));

        $withoutText = EpcPaymentQr::create('Firma', 'DE02120300000000202051', null, 10.0, '');
        self::assertNotNull($withoutText);
        self::assertSame("BCD\n002\n1\nSCT\n\nFirma\nDE02120300000000202051\nEUR10.00", $withoutText->payload());
    }

    public function testNoCodeWithoutRecipientIbanOrAmount(): void
    {
        self::assertNull(EpcPaymentQr::create('', 'DE02120300000000202051', null, 10.0, null));
        self::assertNull(EpcPaymentQr::create('Firma', null, null, 10.0, null));
        self::assertNull(EpcPaymentQr::create('Firma', 'keine IBAN', null, 10.0, null));
        self::assertNull(EpcPaymentQr::create('Firma', 'DE02120300000000202051', null, 0.0, null));
        self::assertNull(EpcPaymentQr::create('Firma', 'DE02120300000000202051', null, -5.0, null));
    }

    public function testRemittanceTextTemplate(): void
    {
        $values = ['nummer' => 'RE-2026-0042', 'kundennummer' => 'K-1001', 'referenz' => null];

        self::assertSame('Rechnung RE-2026-0042', (new InvoicePdfSettings(null, null))->resolvePaymentQrPurpose($values));
        self::assertSame(
            'RE-2026-0042 K-1001 {unbekannt}',
            (new InvoicePdfSettings(null, null, paymentQrPurpose: '{nummer}  {kundennummer} {referenz} {unbekannt}'))->resolvePaymentQrPurpose($values),
        );
        self::assertSame('Rechnung {nummer}', (new InvoicePdfSettings(null, null, paymentQrPurpose: '  '))->paymentQrPurposeTemplate());
    }
}
