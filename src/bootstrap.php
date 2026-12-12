<?php

declare(strict_types=1);

// Zentrale Verdrahtung der Anwendung: Autoloader, DB-Verbindung, Repositories,
// Command-/Query-Bus-Registrierung und Routing. Bewusst ohne Framework/DI-
// Container gehalten, damit die CQRS/UseCase-Struktur unmittelbar sichtbar bleibt.

require_once __DIR__ . '/autoload.php';

// Translator.php definiert neben der Translator-Klasse auch die globale
// Helferfunktion t() (siehe dort) — der Klassen-Autoloader greift nur bei
// Klassenreferenzen, ein reiner Funktionsaufruf t() in einer View würde die
// Datei sonst nie laden. Analog zu e() in View.php, das aber bereits durch
// den Aufruf View::setViewsPath() weiter unten mitgeladen wird.
require_once __DIR__ . '/Infrastructure/Http/Translator.php';

// LiveSearchField.php enthält ausschließlich die globale Helferfunktion
// renderLiveSearchField() (keine Klasse) — aus demselben Grund wie bei
// Translator.php oben explizit requiret, da ein reiner Funktionsaufruf den
// Klassen-Autoloader nicht auslösen würde.
require_once __DIR__ . '/Infrastructure/Http/LiveSearchField.php';

// ArticlePickerModal.php enthält ausschließlich die globale Helferfunktion
// renderArticlePickerModal() (keine Klasse) — aus demselben Grund wie bei
// LiveSearchField.php direkt darüber explizit requiret.
require_once __DIR__ . '/Infrastructure/Http/ArticlePickerModal.php';

use App\Application\Article\Command\AddArticleAccessoryHandler;
use App\Application\Article\Command\AddArticleImageHandler;
use App\Application\Article\Command\AddInventoryNumberHandler;
use App\Application\Article\Command\CreateArticleHandler;
use App\Application\Article\Command\DeleteArticleAccessoryHandler;
use App\Application\Article\Command\DeleteArticleHandler;
use App\Application\Article\Command\DeleteArticleImageHandler;
use App\Application\Article\Command\DeleteInventoryNumberHandler;
use App\Application\Article\Command\UpdateArticleAccessoryHandler;
use App\Application\Article\Command\UpdateArticleHandler;
use App\Application\Article\Command\UpdateInventoryNumberHandler;
use App\Application\Article\Query\GetArticleHandler;
use App\Application\Article\Query\GetInventoryNumberContextHandler;
use App\Application\Article\Query\ListArticlesHandler;
use App\Application\CaseItem\Command\AddCaseContentItemHandler;
use App\Application\CaseItem\Command\AddCaseInventoryNumberHandler;
use App\Application\CaseItem\Command\CreateCaseItemHandler;
use App\Application\CaseItem\Command\DeleteCaseContentItemHandler;
use App\Application\CaseItem\Command\DeleteCaseInventoryNumberHandler;
use App\Application\CaseItem\Command\DeleteCaseItemHandler;
use App\Application\CaseItem\Command\UpdateCaseContentItemHandler;
use App\Application\CaseItem\Command\UpdateCaseInventoryNumberHandler;
use App\Application\CaseItem\Command\UpdateCaseItemHandler;
use App\Application\CaseItem\Query\GetCaseItemHandler;
use App\Application\CaseItem\Query\ListCaseItemsHandler;
use App\Application\Category\Command\CreateCategoryHandler;
use App\Application\Category\Command\DeleteCategoryHandler;
use App\Application\Category\Command\UpdateCategoryHandler;
use App\Application\Category\Query\ListCategoriesHandler;
use App\Application\Command\CommandBus;
use App\Application\Customer\Command\CreateCustomerHandler;
use App\Application\Customer\Command\DeleteCustomerHandler;
use App\Application\Customer\Command\UpdateCustomerHandler;
use App\Application\Customer\Query\GetCustomerHandler;
use App\Application\Customer\Query\ListCustomersHandler;
use App\Application\LaborTime\Command\CreateLaborTimeArticleHandler;
use App\Application\LaborTime\Command\DeleteLaborTimeArticleHandler;
use App\Application\LaborTime\Command\UpdateLaborTimeArticleHandler;
use App\Application\LaborTime\Query\ListLaborTimeArticlesHandler;
use App\Application\Manufacturer\Command\CreateManufacturerHandler;
use App\Application\Manufacturer\Command\DeleteManufacturerHandler;
use App\Application\Manufacturer\Command\UpdateManufacturerHandler;
use App\Application\Manufacturer\Query\ListManufacturersHandler;
use App\Application\Printing\Command\CreateLabelPrinterHandler;
use App\Application\Printing\Command\DeleteLabelPrinterHandler;
use App\Application\Printing\Command\PrintInventoryNumberLabelHandler;
use App\Application\Printing\Command\SendTestPrintHandler;
use App\Application\Printing\Command\UpdateLabelPrinterHandler;
use App\Application\Printing\Query\ListLabelPrintersHandler;
use App\Application\Query\QueryBus;
use App\Application\Rental\Command\AddRentalItemHandler;
use App\Application\Rental\Command\ConfirmRentalItemAccessoriesHandler;
use App\Application\Rental\Command\CreateRentalHandler;
use App\Application\Rental\Command\DeleteRentalHandler;
use App\Application\Rental\Command\DeleteRentalItemHandler;
use App\Application\Rental\Command\EmailPackingListPdfHandler;
use App\Application\Rental\Command\IssueRentalItemHandler;
use App\Application\Rental\Command\ReturnRentalItemHandler;
use App\Application\Rental\Command\UndoReturnRentalItemHandler;
use App\Application\Rental\Command\UnissueRentalItemHandler;
use App\Application\Rental\Command\UpdateRentalHandler;
use App\Application\Rental\Command\UpdateRentalItemHandler;
use App\Application\Rental\Query\GetArticleAvailabilityHandler;
use App\Application\Rental\Query\GetRentalHandler;
use App\Application\Rental\Query\ListRentalHistoryForInventoryNumberHandler;
use App\Application\Rental\Query\ListRentalsForArticleHandler;
use App\Application\Rental\Query\ListRentalsForVenueHandler;
use App\Application\Rental\Query\ListRentalsHandler;
use App\Application\Rental\Query\ListRentalsInRangeHandler;
use App\Application\ElectricalInspection\Command\CreateElectricalInspectionHandler;
use App\Application\ElectricalInspection\Query\GetElectricalInspectionHandler;
use App\Application\ElectricalInspection\Query\ListElectricalInspectionsForInventoryNumberHandler;
use App\Application\Rma\Command\AttachRmaDocumentHandler;
use App\Application\Rma\Command\AttachRmaPackagePhotoHandler;
use App\Application\Rma\Command\CreateRmaHandler;
use App\Application\Rma\Command\DeleteRmaDocumentHandler;
use App\Application\Rma\Command\DeleteRmaPackagePhotoHandler;
use App\Application\Rma\Command\DeleteRmaHandler;
use App\Application\Rma\Command\UpdateRmaHandler;
use App\Application\Rma\Query\GetRmaHandler;
use App\Application\Rma\Query\ListRmasForInventoryNumberHandler;
use App\Application\Rma\Query\ListRmasHandler;
use App\Application\Supplier\Command\CreateSupplierHandler;
use App\Application\Supplier\Command\DeleteSupplierHandler;
use App\Application\Supplier\Command\UpdateSupplierHandler;
use App\Application\Supplier\Query\GetSupplierHandler;
use App\Application\Supplier\Query\ListSuppliersHandler;
use App\Application\Venue\Command\AddStageRiserHandler;
use App\Application\Venue\Command\AddVenuePowerConnectionHandler;
use App\Application\Venue\Command\AddVenueStageHandler;
use App\Application\Venue\Command\CreateVenueHandler;
use App\Application\Venue\Command\DeleteStageRiserHandler;
use App\Application\Venue\Command\DeleteVenueHandler;
use App\Application\Venue\Command\MoveStageRiserHandler;
use App\Application\Venue\Command\UpdateStageRiserHandler;
use App\Application\Venue\Command\DeleteVenuePowerConnectionHandler;
use App\Application\Venue\Command\DeleteVenueStageHandler;
use App\Application\Venue\Command\UpdateVenueHandler;
use App\Application\Venue\Command\UpdateVenuePowerConnectionHandler;
use App\Application\Venue\Command\UpdateVenueStageHandler;
use App\Application\Venue\Query\GetVenueHandler;
use App\Application\Venue\Query\GetVenuesNeedDistributorFlagsHandler;
use App\Application\Venue\Query\ListVenuePowerConnectionsHandler;
use App\Application\Venue\Query\ListVenueStageRisersHandler;
use App\Application\Venue\Query\ListVenueStagesHandler;
use App\Application\Venue\Query\ListVenuesHandler;
use App\Application\Warehouse\Command\CreateWarehouseHandler;
use App\Application\Warehouse\Command\DeleteWarehouseHandler;
use App\Application\Warehouse\Command\UpdateWarehouseHandler;
use App\Application\Rental\Command\UpdateRentalLogisticsHandler;
use App\Application\Warehouse\Query\GetWarehouseHandler;
use App\Application\Warehouse\Query\ListWarehousesHandler;
use App\Application\Auth\Command\AuthenticatePasswordHandler;
use App\Application\Auth\Command\BeginPasskeyLoginHandler;
use App\Application\Auth\Command\BeginPasskeyRegistrationHandler;
use App\Application\Auth\Command\CompletePasskeyLoginHandler;
use App\Application\Auth\Command\CompletePasskeyRegistrationHandler;
use App\Application\Auth\Command\CompletePasswordSetupHandler;
use App\Application\Auth\Command\DeletePasskeyHandler;
use App\Application\Auth\PasswordSetupTokenIssuer;
use App\Application\Mail\EmailTemplateRenderer;
use App\Application\Auth\Query\ListPasskeysForUserHandler;
use App\Application\Auth\Command\RequestEmailOtpHandler;
use App\Application\Auth\Command\RequestPasswordSetupHandler;
use App\Application\Auth\Command\VerifyTwoFactorCodeHandler;
use App\Application\Settings\Command\DeleteCompanyBackgroundImageHandler;
use App\Application\Settings\Command\DeleteCompanyDarkLogoHandler;
use App\Application\Settings\Command\DeleteCompanyLogoHandler;
use App\Application\Settings\Command\SendTestMailHandler;
use App\Application\Settings\Command\UpdateCompanySettingsHandler;
use App\Application\Settings\Command\UpdateLegalSettingsHandler;
use App\Application\Settings\Command\UpdateOfferPdfSettingsHandler;
use App\Application\Settings\Command\UpdatePriceTiersHandler;
use App\Application\Settings\Command\UpdateSmtpSettingsHandler;
use App\Application\Settings\Command\UploadCompanyBackgroundImageHandler;
use App\Application\Settings\Command\UploadCompanyDarkLogoHandler;
use App\Application\Settings\Command\UploadCompanyLogoHandler;
use App\Application\Settings\Query\GetCompanySettingsHandler;
use App\Application\Settings\Query\GetLegalSettingsHandler;
use App\Application\Settings\Query\GetOfferPdfSettingsHandler;
use App\Application\Settings\Query\GetPriceTiersHandler;
use App\Application\Settings\Query\GetSmtpSettingsHandler;
use App\Application\User\Command\ChangeOwnPasswordHandler;
use App\Application\User\Command\ChangePasswordHandler;
use App\Application\User\Command\CreateUserHandler;
use App\Application\User\Command\DeleteUserHandler;
use App\Application\User\Command\DisableTwoFactorHandler;
use App\Application\User\Command\EnableEmailOtpHandler;
use App\Application\User\Command\EnableTotpHandler;
use App\Application\User\Command\UpdateDefaultPageSizeHandler;
use App\Application\User\Command\UpdateLocaleHandler;
use App\Application\User\Command\UpdateUserHandler;
use App\Application\User\Query\GetUserHandler;
use App\Application\User\Query\ListUsersHandler;
use App\Domain\User\Permission;
use App\Infrastructure\Config\FlatYamlConfig;
use App\Infrastructure\FileStorage\LocalFileStorage;
use App\Infrastructure\Http\Auth\AuthGuard;
use App\Infrastructure\Http\Controllers\ArticleController;
use App\Infrastructure\Http\Controllers\AuthController;
use App\Infrastructure\Http\Controllers\CaseController;
use App\Infrastructure\Http\Controllers\CategoryController;
use App\Infrastructure\Http\Controllers\CustomerController;
use App\Infrastructure\Http\Controllers\DashboardController;
use App\Infrastructure\Http\Controllers\InventoryNumberController;
use App\Infrastructure\Http\Controllers\LabelPrinterController;
use App\Infrastructure\Http\Controllers\LaborTimeArticleController;
use App\Infrastructure\Http\Controllers\ManufacturerController;
use App\Infrastructure\Http\Controllers\CalendarController;
use App\Infrastructure\Http\Controllers\PasskeyController;
use App\Infrastructure\Http\Controllers\ProfileController;
use App\Infrastructure\Http\Controllers\RentalController;
use App\Infrastructure\Http\Controllers\OfferController;
use App\Infrastructure\Http\Controllers\OrderConfirmationController;
use App\Infrastructure\Http\Controllers\SetupPasswordController;
use App\Infrastructure\Csv\PriceListCsvExporter;
use App\Infrastructure\Pdf\PackingListPdfGenerator;
use App\Infrastructure\Pdf\PriceListPdfGenerator;
use App\Infrastructure\Pdf\OfferPdfGenerator;
use App\Infrastructure\Pdf\OrderConfirmationPdfGenerator;
use App\Infrastructure\Pdf\InvoicePdfGenerator;
use App\Infrastructure\Pdf\RichTextPdfRenderer;
use App\Infrastructure\RichText\HtmlSanitizer;
use App\Infrastructure\RichText\HtmlToRichTextParser;
use App\Infrastructure\EInvoice\XRechnungGenerator;
use App\Infrastructure\Persistence\Pdo\DocumentNumberSequence;
use App\Infrastructure\Persistence\Pdo\MariadbDocumentNumberingSettingsRepository;
use App\Application\Invoice\Command\CreateInvoiceHandler;
use App\Application\Invoice\Command\UpdateInvoiceHandler;
use App\Application\Invoice\Command\DeleteInvoiceHandler;
use App\Application\Invoice\Command\MarkInvoiceSentHandler;
use App\Application\Invoice\Command\MarkInvoicePaidHandler;
use App\Application\Invoice\Command\MarkInvoiceCancelledHandler;
use App\Application\Invoice\Command\CreateInvoiceFromOfferHandler;
use App\Application\Invoice\Command\CreateInvoiceFromRentalHandler;
use App\Application\Invoice\Command\EmailInvoicePdfHandler;
use App\Application\Invoice\Query\GetInvoiceHandler;
use App\Application\Invoice\Query\ListInvoicesHandler;
use App\Application\Settings\Command\UpdateInvoiceSettingsHandler;
use App\Application\Settings\Command\UpdatePricingSettingsHandler;
use App\Application\Settings\Command\UpdateInvoicePdfSettingsHandler;
use App\Application\Settings\Query\GetInvoiceSettingsHandler;
use App\Application\Settings\Query\GetPricingSettingsHandler;
use App\Application\Settings\Query\GetInvoicePdfSettingsHandler;
use App\Infrastructure\Http\Controllers\InvoiceController;
use App\Infrastructure\Http\Controllers\InvoiceSettingsController;
use App\Infrastructure\Http\Controllers\DocumentNumberingSettingsController;
use App\Infrastructure\Http\Controllers\PricingSettingsController;
use App\Infrastructure\Http\Controllers\InvoicePdfTemplateSettingsController;
use App\Infrastructure\Persistence\Pdo\MariadbInvoiceRepository;
use App\Application\BankImport\Command\CancelBankImportHandler;
use App\Application\BankImport\Command\ConfirmBankImportHandler;
use App\Application\BankImport\Command\ImportBankStatementHandler;
use App\Infrastructure\BankImport\BankImportStaging;
use App\Infrastructure\Http\Controllers\BankImportController;
use App\Infrastructure\Persistence\Pdo\MariadbInvoiceSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbPricingSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbInvoicePdfSettingsRepository;
use App\Application\Receipt\Command\CreateReceiptHandler;
use App\Application\Receipt\Command\UpdateReceiptHandler;
use App\Application\Receipt\Command\DeleteReceiptHandler;
use App\Application\Receipt\Command\MarkReceiptPaidHandler;
use App\Application\Receipt\Command\MarkReceiptOpenHandler;
use App\Application\Receipt\Query\ListReceiptsHandler;
use App\Application\Receipt\Query\GetReceiptHandler;
use App\Infrastructure\Http\Controllers\ReceiptController;
use App\Infrastructure\Persistence\Pdo\MariadbReceiptRepository;
use App\Application\Settings\Command\UpdateMailboxSettingsHandler;
use App\Application\Settings\Command\TestMailboxConnectionHandler;
use App\Application\Settings\Query\GetMailboxSettingsHandler;
use App\Application\ReceiptInbox\Command\AddAllowedSenderHandler;
use App\Application\ReceiptInbox\Command\DeleteAllowedSenderHandler;
use App\Application\ReceiptInbox\Command\ImportReceiptEmailsHandler;
use App\Application\ReceiptInbox\Command\ConvertReceiptInboxAttachmentToReceiptHandler;
use App\Application\ReceiptInbox\Query\ListAllowedSendersHandler;
use App\Application\ReceiptInbox\Query\ListReceiptInboxMessagesHandler;
use App\Application\User\Command\UpdateNotifyOnNewReceiptEmailHandler;
use App\Infrastructure\Http\Controllers\MailboxSettingsController;
use App\Infrastructure\Http\Controllers\ReceiptInboxController;
use App\Infrastructure\Http\ReceiptInboxBadge;
use App\Infrastructure\Persistence\Pdo\MariadbMailboxSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbReceiptInboxAllowedSenderRepository;
use App\Infrastructure\Persistence\Pdo\MariadbReceiptInboxMessageRepository;
use App\Infrastructure\Persistence\Pdo\MariadbReceiptInboxAttachmentRepository;
use App\Infrastructure\Persistence\Pdo\MariadbPushSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbPushSubscriptionRepository;
use App\Application\Settings\Command\EnsureVapidKeysGeneratedHandler;
use App\Application\Settings\Command\UpdatePushSettingsHandler;
use App\Application\Settings\Query\GetPushSettingsHandler;
use App\Application\Push\Command\SubscribeToPushHandler;
use App\Application\Push\Command\UnsubscribeFromPushHandler;
use App\Application\Push\Query\ListPushSubscriptionsForUserHandler;
use App\Infrastructure\Http\Controllers\PushSettingsController;
use App\Application\Offer\Command\CreateOfferHandler;
use App\Application\Offer\Command\UpdateOfferHandler;
use App\Application\Offer\Command\MarkOfferSentHandler;
use App\Application\Offer\Command\MarkOfferAcceptedHandler;
use App\Application\Offer\Command\MarkOfferDeclinedHandler;
use App\Application\Offer\Command\DeleteOfferHandler;
use App\Application\Offer\Command\ConvertOfferToRentalHandler;
use App\Application\Offer\Command\EmailOfferPdfHandler;
use App\Application\Offer\Query\GetOfferHandler;
use App\Application\Offer\Query\ListOffersHandler;
use App\Infrastructure\Http\Controllers\RmaController;
use App\Infrastructure\Http\Controllers\CompanySettingsController;
use App\Infrastructure\Http\Controllers\EmailTemplateSettingsController;
use App\Infrastructure\Http\Controllers\LegalPageController;
use App\Infrastructure\Http\Controllers\LegalSettingsController;
use App\Infrastructure\Http\Controllers\LocaleController;
use App\Infrastructure\Http\Controllers\OfferPdfTemplateSettingsController;
use App\Infrastructure\Http\Controllers\PriceTierSettingsController;
use App\Infrastructure\Http\Controllers\SmtpSettingsController;
use App\Infrastructure\Http\Controllers\SupplierController;
use App\Infrastructure\Http\Controllers\UserController;
use App\Infrastructure\Http\Controllers\VenueController;
use App\Infrastructure\Http\Controllers\VoucherController;
use App\Infrastructure\Http\Controllers\VoucherSettingsController;
use App\Infrastructure\Http\Controllers\WarehouseController;
use App\Infrastructure\Http\Locale;
use App\Infrastructure\Http\Router;
use App\Infrastructure\Http\View;
use App\Infrastructure\Geocoding\NominatimGeocoder;
use App\Infrastructure\Mail\SmtpMailer;
use App\Infrastructure\Persistence\Pdo\Connection;
use App\Infrastructure\Persistence\Pdo\MariadbArticleAccessoryRepository;
use App\Infrastructure\Persistence\Pdo\MariadbArticleChannelListingRepository;
use App\Infrastructure\Persistence\Pdo\MariadbArticleRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCaseContentItemRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCaseInventoryNumberRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCaseItemRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCategoryRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCustomerRepository;
use App\Infrastructure\Persistence\Pdo\MariadbInventoryNumberRepository;
use App\Infrastructure\Persistence\Pdo\MariadbLabelPrinterRepository;
use App\Infrastructure\Persistence\Pdo\MariadbLoginChallengeRepository;
use App\Infrastructure\Persistence\Pdo\MariadbLaborTimeArticleRepository;
use App\Infrastructure\Persistence\Pdo\MariadbManufacturerRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRentalIssuedItemRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRentalItemRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRentalRepository;
use App\Infrastructure\Persistence\Pdo\MariadbOfferRepository;
use App\Infrastructure\Persistence\Pdo\MariadbPasswordSetupTokenRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRmaDocumentRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRmaPackagePhotoRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRmaReceiptRepository;
use App\Infrastructure\Persistence\Pdo\MariadbRmaRepository;
use App\Infrastructure\Persistence\Pdo\MariadbCompanySettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbEmailTemplateRepository;
use App\Infrastructure\Persistence\Pdo\MariadbGoogleBusinessSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbGoogleMerchantSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbIntegrationBaseSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbLegalSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbOfferPdfSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbPriceTierRepository;
use App\Infrastructure\Persistence\Pdo\MariadbSmtpSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbWhatsappBusinessSettingsRepository;
use App\Infrastructure\Persistence\Pdo\MariadbSupplierRepository;
use App\Infrastructure\Persistence\Pdo\MariadbUserRepository;
use App\Infrastructure\Persistence\Pdo\MariadbVenuePowerConnectionRepository;
use App\Infrastructure\Persistence\Pdo\MariadbVenueStageRepository;
use App\Infrastructure\Persistence\Pdo\MariadbVenueStageRiserRepository;
use App\Infrastructure\Persistence\Pdo\MariadbVenueRepository;
use App\Infrastructure\Persistence\Pdo\MariadbWarehouseRepository;
use App\Infrastructure\Persistence\Pdo\MariadbUserSessionRepository;
use App\Infrastructure\Persistence\Pdo\MariadbWebauthnChallengeRepository;
use App\Infrastructure\Persistence\Pdo\MariadbWebauthnCredentialRepository;
use App\Infrastructure\Printing\LabelPrinterDriverRegistry;
use App\Infrastructure\Printing\TcpPrinterTransport;
use App\Infrastructure\WebAuthn\WebAuthnService;

View::setViewsPath(__DIR__ . '/../resources/views');

// Request-weite Erstauflösung der Oberflächensprache aus der Session (für
// anonyme Seiten wie den Login); für angemeldete Benutzer überschreibt
// AuthGuard::guard() dies anschließend mit der in der Datenbank
// hinterlegten Präferenz, siehe Locale::setFromUser().
Locale::resolveFromSession();

// --- Infrastruktur -----------------------------------------------------
//
// Die DB-Zugangsdaten liegen bewusst NICHT im Projekt-Wurzelverzeichnis
// (also nicht unter dem, was der Webserver als DocumentRoot/Projekt sieht),
// sondern in einer database.yaml außerhalb davon, siehe README.
//
// Reihenfolge der Pfadauflösung:
//   1. Umgebungsvariable DATABASE_CONFIG_PATH (voller, absoluter Pfad), falls gesetzt
//   2. storage/database.yaml (projektrelativ, außerhalb von public/ also nicht
//      vom Webserver ausgeliefert) — hierhin schreibt der Web-Installer
//      (public/install.php) automatisch, siehe dort
//   3. Fester Standardpfad des allerersten Deployments (Altlast, nur noch für
//      Rückwärtskompatibilität mit Installationen von vor Einführung des
//      Installers)
$storageDatabaseConfigPath = __DIR__ . '/../storage/database.yaml';
$legacyDefaultDatabaseConfigPath = '/usr/home/patricya/material_database.yaml';

$databaseConfigPath = getenv('DATABASE_CONFIG_PATH');
if ($databaseConfigPath === false || trim($databaseConfigPath) === '') {
    $databaseConfigPath = is_file($storageDatabaseConfigPath) ? $storageDatabaseConfigPath : $legacyDefaultDatabaseConfigPath;
}

if (!is_file($databaseConfigPath)) {
    throw new \App\Infrastructure\Config\NotInstalledException($databaseConfigPath);
}

$databaseConfig = FlatYamlConfig::load($databaseConfigPath);

$pdo = Connection::fromConfig($databaseConfig);
// Audit log (Änderungsprotokoll, migration 195): append-only, hash-chained;
// written by the auditing repository decorators and business event handlers.
$auditLogRepository = new \App\Infrastructure\Persistence\Pdo\MariadbAuditLogRepository($pdo);
$auditLogger = new \App\Application\Audit\AuditLogger($auditLogRepository, new \App\Infrastructure\Persistence\Pdo\PdoAuditReferenceResolver($pdo));
$auditRedactor = new \App\Application\Audit\AuditRedactor($auditLogRepository, $auditLogger);
$fileStorage = new LocalFileStorage(__DIR__ . '/../storage/uploads');
// Image optimization with ImageMagick (Settings › Bildoptimierung, migration 191).
$imageOptimizationSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbImageOptimizationSettingsRepository($pdo);
$optimizedImageRegistry = new \App\Infrastructure\Persistence\Pdo\MariadbOptimizedImageRegistry($pdo);
$imageOptimizer = new \App\Infrastructure\Image\ImageMagickImageOptimizer();
$uploadedImageOptimizer = new \App\Application\Image\UploadedImageOptimizer($imageOptimizationSettingsRepository, $imageOptimizer, $fileStorage, $optimizedImageRegistry);

$minuteProgramRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMinuteProgramRepository($pdo);
$minuteProgramItemRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMinuteProgramItemRepository($pdo);
$minuteProgramTemplateRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMinuteProgramTemplateRepository($pdo);
$minuteProgramTemplateItemRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMinuteProgramTemplateItemRepository($pdo);
$minuteProgramShareLinkRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMinuteProgramShareLinkRepository($pdo);
// Trades / technicians (migration 134) – also used for the trade notes of minute programs (migration 172).
$tradeRepository = new \App\Infrastructure\Persistence\Pdo\MariadbTradeRepository($pdo);
$rentalTechnicianRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalTechnicianRepository($pdo);
$minuteProgramTradeResolver = new \App\Application\MinuteProgram\Query\MinuteProgramTradeResolver($tradeRepository, $rentalTechnicianRepository);
$minuteProgramDetailBuilder = new \App\Application\MinuteProgram\Query\MinuteProgramDetailBuilder($minuteProgramItemRepository, $minuteProgramTradeResolver);
$noticeDocumentRepository = new \App\Infrastructure\Persistence\Pdo\MariadbNoticeDocumentRepository($pdo);
$noticeDocumentArticleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbNoticeDocumentArticleRepository($pdo);
$categoryRepository = new MariadbCategoryRepository($pdo);
$closingTextTemplateFolderRepository = new \App\Infrastructure\Persistence\Pdo\MariadbClosingTextTemplateFolderRepository($pdo);
$closingTextTemplateRepository = new \App\Infrastructure\Persistence\Pdo\MariadbClosingTextTemplateRepository($pdo);
$manufacturerRepository = new MariadbManufacturerRepository($pdo);
$laborTimeArticleRepository = new \App\Infrastructure\Persistence\Audit\AuditingLaborTimeArticleRepository(new MariadbLaborTimeArticleRepository($pdo), $pdo, $auditLogger);
$articleRepository = new \App\Infrastructure\Persistence\Audit\AuditingArticleRepository(new MariadbArticleRepository($pdo), $pdo, $auditLogger);
$articleAccessoryRepository = new MariadbArticleAccessoryRepository($pdo);
$articlePreIssueCheckRepository = new \App\Infrastructure\Persistence\Pdo\MariadbArticlePreIssueCheckRepository($pdo);
$articleAdImageRepository = new \App\Infrastructure\Persistence\Pdo\MariadbArticleAdImageRepository($pdo);
$articleChannelListingRepository = new MariadbArticleChannelListingRepository($pdo);
$inventoryNumberRepository = new MariadbInventoryNumberRepository($pdo);
$firmwareVersionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbFirmwareVersionRepository($pdo);
$saleRepository = new \App\Infrastructure\Persistence\Audit\AuditingSaleRepository(new \App\Infrastructure\Persistence\Pdo\MariadbSaleRepository($pdo), $pdo, $auditLogger);
$purchaseOrderRepository = new \App\Infrastructure\Persistence\Audit\AuditingPurchaseOrderRepository(new \App\Infrastructure\Persistence\Pdo\MariadbPurchaseOrderRepository($pdo), $pdo, $auditLogger);
$saleStockLotRepository = new \App\Infrastructure\Persistence\Pdo\MariadbSaleStockLotRepository($pdo);
$saleStockConsumptionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbSaleStockConsumptionRepository($pdo);
$rmaRepository = new MariadbRmaRepository($pdo);
$rmaDocumentRepository = new MariadbRmaDocumentRepository($pdo);
$rmaPackagePhotoRepository = new MariadbRmaPackagePhotoRepository($pdo);
$rmaReceiptRepository = new MariadbRmaReceiptRepository($pdo);
// Inspections (migration 190)
$inspectionTypeRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionTypeRepository($pdo);
$inspectionAssignmentRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionAssignmentRepository($pdo);
$inspectionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionRepository($pdo);
$inspectionRegulationRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionRegulationRepository($pdo);
$inspectionRightRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionRightRepository($pdo);
$inspectionProviderRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionProviderRepository($pdo);
$inspectionReleaseRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInspectionReleaseRepository($pdo);
$rentalInspectionConfirmationRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalInspectionConfirmationRepository($pdo);
$inspectionSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingInspectionSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbInspectionSettingsRepository($pdo), $pdo, $auditLogger);
$articleInspectionAssignment = new \App\Application\Inspection\ArticleInspectionAssignment($inspectionTypeRepository, $inspectionAssignmentRepository);
// Deprecated /electrical-inspections API: read-only view of the type "Elektroprüfung".
$electricalInspectionRepository = new \App\Infrastructure\Persistence\Pdo\LegacyElectricalInspectionRepository($inspectionRepository, $inspectionTypeRepository);
$customerRepository = new \App\Infrastructure\Persistence\Audit\AuditingCustomerRepository(new MariadbCustomerRepository($pdo), $pdo, $auditLogger);
$customerContactRepository = new \App\Infrastructure\Persistence\Audit\AuditingCustomerContactRepository(new \App\Infrastructure\Persistence\Pdo\MariadbCustomerContactRepository($pdo), $pdo, $auditLogger);
$caseItemRepository = new MariadbCaseItemRepository($pdo);
$caseInventoryNumberRepository = new MariadbCaseInventoryNumberRepository($pdo);
$powerDistributorRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPowerDistributorRepository($pdo);
$cableRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCableRepository($pdo); // Leitungen (Migration 125)
$digitalStageboxRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDigitalStageboxRepository($pdo); // Digitale Stageboxen (Migration 152)
$mixingConsoleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMixingConsoleRepository($pdo); // Tonmischpulte (Migration 154)
// Networks and IP addresses (migration 155)
$networkRepository = new \App\Infrastructure\Persistence\Pdo\MariadbNetworkRepository($pdo);
$networkInterfaceResolver = new \App\Application\Network\NetworkInterfaceResolver($networkRepository, $categoryRepository, $digitalStageboxRepository, $mixingConsoleRepository);
$inventoryNumberNetworkService = new \App\Application\Network\InventoryNumberNetworkService($networkRepository, $networkInterfaceResolver);
$pdfFontRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPdfFontRepository($pdo);
// Schriftarten je Bereich für alle PDFs (Migration 116), erst beim ersten PDF geladen.
\App\Infrastructure\Pdf\SimplePdfWriter::useFontConfiguration(static function () use ($pdfFontRepository, $fileStorage): array {
    $configuration = [];
    foreach ($pdfFontRepository->assignments() as $role => $fontId) {
        if (str_starts_with($role, 'ui_')) {
            continue; // Oberflächen-Schriften, siehe UiFonts
        }
        $font = $pdfFontRepository->findById($fontId);
        if ($font !== null) {
            $configuration[$role] = array_map(static fn (?string $file) => $file !== null ? $fileStorage->absolutePath('fonts', $file) : null, $font->files());
        }
    }

    return $configuration;
});
// Schriftarten der Oberfläche je Bereich (Einstellungen › Schriftarten, Rollen "ui_*").
try {
    $uiFonts = [];
    foreach ($pdfFontRepository->assignments() as $role => $fontId) {
        if (\App\Domain\Settings\UiFontRole::tryFrom($role) !== null && ($font = $pdfFontRepository->findById($fontId)) !== null) {
            $uiFonts[$role] = $font;
        }
    }
    \App\Infrastructure\Http\UiFonts::set($uiFonts);
} catch (\PDOException) {
    // Tabelle fehlt (Migration 116 nicht eingespielt): Systemschrift.
}
$rackRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRackRepository($pdo);
$caseInventoryNumberImageRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCaseInventoryNumberImageRepository($pdo);
$caseContentItemRepository = new MariadbCaseContentItemRepository($pdo);
$supplierRepository = new \App\Infrastructure\Persistence\Audit\AuditingSupplierRepository(new MariadbSupplierRepository($pdo), $pdo, $auditLogger);
$rentalRepository = new \App\Infrastructure\Persistence\Audit\AuditingRentalRepository(new MariadbRentalRepository($pdo), $pdo, $auditLogger);
// Betriebsurlaub / exklusive Veranstaltungen (Migration 130)
$companyHolidayRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCompanyHolidayRepository($pdo);
$rentalScheduleRules = new \App\Application\Rental\RentalScheduleRules($rentalRepository, $companyHolidayRepository);
$venueRepository = new MariadbVenueRepository($pdo);
$venuePowerConnectionRepository = new MariadbVenuePowerConnectionRepository($pdo);
$venueImageRepository = new \App\Infrastructure\Persistence\Pdo\MariadbVenueImageRepository($pdo);
$venueStageRepository = new MariadbVenueStageRepository($pdo);
$venueStageRiserRepository = new MariadbVenueStageRiserRepository($pdo);
$warehouseRepository = new MariadbWarehouseRepository($pdo);
$geocoder = new NominatimGeocoder();
$rentalItemRepository = new \App\Infrastructure\Persistence\Audit\AuditingRentalItemRepository(new MariadbRentalItemRepository($pdo), $pdo, $auditLogger);
// Bundles (Migration 107)
$articleBundleComponentRepository = new \App\Infrastructure\Persistence\Pdo\MariadbArticleBundleComponentRepository($pdo);
$rentalBundleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalBundleRepository($pdo);
// Sets (Migration 113)
$articleSetRepository = new \App\Infrastructure\Persistence\Audit\AuditingArticleSetRepository(new \App\Infrastructure\Persistence\Pdo\MariadbArticleSetRepository($pdo), $pdo, $auditLogger);
$rentalSetBookingRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalSetBookingRepository($pdo);
$articleLabelResolver = new \App\Application\ArticleSet\ArticleLabelResolver($articleRepository, $manufacturerRepository);
$bundleComponentResolver = new \App\Application\Article\Query\BundleComponentResolver($articleBundleComponentRepository, $articleRepository, $manufacturerRepository);
$rentalIssuedItemRepository = new MariadbRentalIssuedItemRepository($pdo);
$rentalBundlePlanner = new \App\Application\Rental\RentalBundlePlanner($rentalItemRepository, $rentalBundleRepository, $articleBundleComponentRepository, $inventoryNumberRepository, $rentalIssuedItemRepository, $rentalRepository, setBookings: $rentalSetBookingRepository);
$rentalSetPlanner = new \App\Application\Rental\RentalSetPlanner($articleSetRepository, $articleRepository, $rentalItemRepository, $rentalSetBookingRepository, $inventoryNumberRepository, $rentalBundlePlanner, $rentalIssuedItemRepository);
$rentalReminderRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalReminderRepository($pdo);
$rentalReminderSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingRentalReminderSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbRentalReminderSettingsRepository($pdo), $pdo, $auditLogger);
$rentalCustomerChecklistTokenRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalCustomerChecklistTokenRepository($pdo);
$overageSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingOverageSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbOverageSettingsRepository($pdo), $pdo, $auditLogger);
// Sicherheits-Einstellungen (Migration 127): Session-Timeout, MUSS vor dem
// ersten session_start() gesetzt werden (siehe SessionTimeout).
$securitySettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingSecuritySettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbSecuritySettingsRepository($pdo), $pdo, $auditLogger);
$securitySettings = $securitySettingsRepository->get();
\App\Infrastructure\Http\Auth\SessionTimeout::configure($securitySettings->sessionTimeoutMinutes, __DIR__ . '/../storage/sessions');
\App\Infrastructure\Http\ConfirmPolicy::configure($securitySettings);
$vehicleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbVehicleRepository($pdo);
$vehicleSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingVehicleSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbVehicleSettingsRepository($pdo), $pdo, $auditLogger);
$rentalVehicleLoadRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalVehicleLoadRepository($pdo);
$rentalVehicleTowRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalVehicleTowRepository($pdo);
$voucherRepository = new \App\Infrastructure\Persistence\Audit\AuditingVoucherRepository(new \App\Infrastructure\Persistence\Pdo\MariadbVoucherRepository($pdo), $pdo, $auditLogger);
$voucherRedemptionRepository = new \App\Infrastructure\Persistence\Audit\AuditingVoucherRedemptionRepository(new \App\Infrastructure\Persistence\Pdo\MariadbVoucherRedemptionRepository($pdo), $pdo, $auditLogger);
$voucherSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingVoucherSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbVoucherSettingsRepository($pdo), $pdo, $auditLogger);
$userRepository = new \App\Infrastructure\Persistence\Audit\AuditingUserRepository(new MariadbUserRepository($pdo), $pdo, $auditLogger);
$loginChallengeRepository = new MariadbLoginChallengeRepository($pdo);
$webauthnCredentialRepository = new MariadbWebauthnCredentialRepository($pdo);
$webauthnChallengeRepository = new MariadbWebauthnChallengeRepository($pdo);
$userSessionRepository = new MariadbUserSessionRepository($pdo);
$trustedDeviceRepository = new \App\Infrastructure\Persistence\Pdo\MariadbTrustedDeviceRepository($pdo);
$trustedDeviceService = new \App\Application\Auth\TrustedDeviceService($trustedDeviceRepository);
$recordUserSession = new \App\Infrastructure\Http\Auth\RecordUserSession($userSessionRepository);
$impersonationRepository = new \App\Infrastructure\Persistence\Pdo\MariadbImpersonationRepository($pdo);
$webAuthnService = new WebAuthnService();
$smtpSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingSmtpSettingsRepository(new MariadbSmtpSettingsRepository($pdo), $pdo, $auditLogger);
$priceTierRepository = new \App\Infrastructure\Persistence\Audit\AuditingPriceTierRepository(new MariadbPriceTierRepository($pdo), $pdo, $auditLogger);
$dryHireRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDryHireRepository($pdo);
\App\Infrastructure\Http\DryHireLookup::set($dryHireRepository);
$companySettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingCompanySettingsRepository(new MariadbCompanySettingsRepository($pdo), $pdo, $auditLogger);
$googleMerchantSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingGoogleMerchantSettingsRepository(new MariadbGoogleMerchantSettingsRepository($pdo), $pdo, $auditLogger);
$googleBusinessSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingGoogleBusinessSettingsRepository(new MariadbGoogleBusinessSettingsRepository($pdo), $pdo, $auditLogger);
$whatsappBusinessSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingWhatsappBusinessSettingsRepository(new MariadbWhatsappBusinessSettingsRepository($pdo), $pdo, $auditLogger);
$integrationBaseSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingIntegrationBaseSettingsRepository(new MariadbIntegrationBaseSettingsRepository($pdo), $pdo, $auditLogger);
$aiAdImageSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingAiAdImageSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbAiAdImageSettingsRepository($pdo), $pdo, $auditLogger);
$apiSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingApiSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbApiSettingsRepository($pdo), $pdo, $auditLogger);
$apiTokenRepository = new \App\Infrastructure\Persistence\Audit\AuditingApiTokenRepository(new \App\Infrastructure\Persistence\Pdo\MariadbApiTokenRepository($pdo), $pdo, $auditLogger);
$calendarRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCalendarRepository($pdo);
$calendarAccessRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCalendarAccessRepository($pdo);
$calDavCredentialRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCalDavCredentialRepository($pdo);
$calDavSigningSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingCalDavSigningSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbCalDavSigningSettingsRepository($pdo), $pdo, $auditLogger);
$cardDavCredentialRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCardDavCredentialRepository($pdo);
$googleMerchantApiClient = new \App\Infrastructure\Integration\Google\GoogleMerchantApiClient();
$googleBusinessApiClient = new \App\Infrastructure\Integration\Google\GoogleBusinessApiClient();
$whatsappCatalogApiClient = new \App\Infrastructure\Integration\Whatsapp\WhatsappCatalogApiClient();
$articleChannelUrlBuilder = new \App\Application\Article\Channel\ArticleChannelUrlBuilder($integrationBaseSettingsRepository, $googleMerchantSettingsRepository);
$rentalCustomerChecklistTokenIssuer = new \App\Application\Rental\RentalCustomerChecklistTokenIssuer($rentalCustomerChecklistTokenRepository);
$rentalCustomerChecklistUrlBuilder = new \App\Application\Rental\RentalCustomerChecklistUrlBuilder($integrationBaseSettingsRepository);
$articleChannelPublisherRegistry = new \App\Application\Article\Channel\ArticleChannelPublisherRegistry([
    new \App\Application\Article\Channel\GoogleMerchantChannelPublisher($googleMerchantSettingsRepository, $fileStorage, $googleMerchantApiClient),
    new \App\Application\Article\Channel\GoogleBusinessChannelPublisher($googleBusinessSettingsRepository, $googleBusinessApiClient),
    new \App\Application\Article\Channel\WhatsappChannelPublisher($whatsappBusinessSettingsRepository, $whatsappCatalogApiClient),
]);
$legalSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingLegalSettingsRepository(new MariadbLegalSettingsRepository($pdo), $pdo, $auditLogger);
// Migration 205: immutable versions of the rental terms.
$rentalTermsVersionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalTermsVersionRepository($pdo);
$rentalTermsVersioning = new \App\Application\Settings\RentalTermsVersioning($rentalTermsVersionRepository);
$offerPdfSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingOfferPdfSettingsRepository(new MariadbOfferPdfSettingsRepository($pdo), $pdo, $auditLogger);
$pdfDesignSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingPdfDesignSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbPdfDesignSettingsRepository($pdo), $pdo, $auditLogger);
$pdfLayoutSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPdfLayoutSettingsRepository($pdo);
// Configurable document footer, Einstellungen › PDF-Layout (migration 196).
$documentFooterSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDocumentFooterSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDocumentFooterSettingsRepository($pdo), $pdo, $auditLogger);
$emailTemplateRepository = new MariadbEmailTemplateRepository($pdo);
$emailTemplateRenderer = new EmailTemplateRenderer($emailTemplateRepository, $companySettingsRepository, $fileStorage);
$mailer = new SmtpMailer($smtpSettingsRepository);
$labelPrinterRepository = new MariadbLabelPrinterRepository($pdo);
$labelPrinterDrivers = new LabelPrinterDriverRegistry();
$printerTransport = new TcpPrinterTransport();
$offerRepository = new \App\Infrastructure\Persistence\Audit\AuditingOfferRepository(new MariadbOfferRepository($pdo), $pdo, $auditLogger);
// Online offer acceptance (Migration 205)
$offerAcceptanceSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbOfferAcceptanceSettingsRepository($pdo);
$offerAcceptanceTokenRepository = new \App\Infrastructure\Persistence\Pdo\MariadbOfferAcceptanceTokenRepository($pdo);
$offerCustomerResponseRepository = new \App\Infrastructure\Persistence\Pdo\MariadbOfferCustomerResponseRepository($pdo);
$offerAcceptanceTokenIssuer = new \App\Application\Offer\OnlineAcceptance\OfferAcceptanceTokenIssuer($offerAcceptanceTokenRepository);
$offerAcceptanceUrlBuilder = new \App\Application\Offer\OnlineAcceptance\OfferAcceptanceUrlBuilder($integrationBaseSettingsRepository);
// Customer portal (Migration 206)
$customerPortalSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCustomerPortalSettingsRepository($pdo);
$customerPortalAccessRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCustomerPortalAccessRepository($pdo);
$customerPortalCatalogRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCustomerPortalCatalogRepository($pdo);
$customerPortalReadModel = new \App\Infrastructure\Persistence\Pdo\PdoCustomerPortalReadModel($pdo);
$inquiryRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInquiryRepository($pdo);
$publicFormThrottle = new \App\Application\CustomerPortal\PublicFormThrottle(new \App\Infrastructure\Persistence\Pdo\MariadbPublicFormAttemptRepository($pdo));
$customerPortalUrls = new \App\Application\CustomerPortal\CustomerPortalUrls($integrationBaseSettingsRepository, $customerPortalSettingsRepository);
$invoiceRepository = new \App\Infrastructure\Persistence\Audit\AuditingInvoiceRepository(new MariadbInvoiceRepository($pdo), $auditLogger);

// Damages (migration 192), see App\Domain\Damage\Damage.
$damageRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDamageRepository($pdo);
$damageFileRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDamageFileRepository($pdo);
$damageSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDamageSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDamageSettingsRepository($pdo), $pdo, $auditLogger);
// Missing accessories at return (migration 209)
$accessoryDamages = new \App\Application\Damage\AccessoryDamages($articleAccessoryRepository, $damageRepository, $rmaRepository, $damageSettingsRepository);
$replacementValueRepository = new \App\Infrastructure\Persistence\Pdo\MariadbReplacementValueRepository($pdo);
$totalLossValue = new \App\Application\Damage\TotalLossValue($inventoryNumberRepository, $articleRepository, $replacementValueRepository);
$damageLabels = new \App\Application\Damage\DamageLabels($articleRepository, $manufacturerRepository, $inventoryNumberRepository, $customerRepository, $rentalRepository);
$damageIssueGate = new \App\Application\Damage\DamageIssueGate($damageRepository, $rmaRepository);
\App\Infrastructure\Http\DamageLookup::set($damageRepository, $damageIssueGate, $replacementValueRepository, $damageSettingsRepository);
// Routine maintenance by operating hours, rentals or months (migration 208).
$routineMaintenanceConfigRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRoutineMaintenanceConfigRepository($pdo);
$routineMaintenanceUnitRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRoutineMaintenanceUnitRepository($pdo);
$routineMaintenanceSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRoutineMaintenanceSettingsRepository($pdo);
$routineMaintenanceService = new \App\Application\RoutineMaintenance\RoutineMaintenanceService($routineMaintenanceConfigRepository, $routineMaintenanceUnitRepository, $rmaRepository, $inventoryNumberRepository);
$routineMaintenanceIssueGate = new \App\Application\RoutineMaintenance\RoutineMaintenanceIssueGate($routineMaintenanceService, $routineMaintenanceUnitRepository);
$routineMaintenanceConfigService = new \App\Application\RoutineMaintenance\RoutineMaintenanceConfigService($routineMaintenanceConfigRepository, $routineMaintenanceSettingsRepository);
\App\Infrastructure\Http\RoutineMaintenanceLookup::set($routineMaintenanceService, $routineMaintenanceConfigRepository);
\App\Infrastructure\Pdf\TaxNote::useDamageSettings($damageSettingsRepository);

// Deposits (migration 194), see App\Application\Deposit\DepositCalculator.
$depositSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDepositSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDepositSettingsRepository($pdo), $pdo, $auditLogger);
$depositRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDepositRepository($pdo);
$depositTransactionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDepositTransactionRepository($pdo);
$depositOnlinePaymentRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDepositOnlinePaymentRepository($pdo);
$customerDepositRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCustomerDepositRepository($pdo);
$articleDepositRepository = new \App\Infrastructure\Persistence\Pdo\MariadbArticleDepositRepository($pdo);
$depositCalculator = new \App\Application\Deposit\DepositCalculator($depositSettingsRepository, $customerRepository, $customerDepositRepository, $articleDepositRepository, $depositRepository, $rentalItemRepository);
$depositService = new \App\Application\Deposit\DepositService($depositCalculator, $depositRepository, $depositTransactionRepository, $depositOnlinePaymentRepository, $rentalIssuedItemRepository);
$depositIssueGate = new \App\Application\Deposit\DepositIssueGate($depositSettingsRepository, $depositService);
\App\Infrastructure\Http\DepositLookup::set($depositService, $depositCalculator, $depositIssueGate, $depositSettingsRepository, $articleDepositRepository, $customerDepositRepository);
$bankImportStaging = new BankImportStaging($fileStorage);
$invoiceSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingInvoiceSettingsRepository(new MariadbInvoiceSettingsRepository($pdo), $pdo, $auditLogger);
$pricingSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingPricingSettingsRepository(new MariadbPricingSettingsRepository($pdo), $pdo, $auditLogger);
$invoicePdfSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingInvoicePdfSettingsRepository(new MariadbInvoicePdfSettingsRepository($pdo), $pdo, $auditLogger);
$documentNumberingSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDocumentNumberingSettingsRepository(new MariadbDocumentNumberingSettingsRepository($pdo), $pdo, $auditLogger);
$documentNumberSequence = new DocumentNumberSequence($pdo, $documentNumberingSettingsRepository);
$dunningLevelRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDunningLevelRepository($pdo);
$bankAccountRepository = new \App\Infrastructure\Persistence\Audit\AuditingBankAccountRepository(new \App\Infrastructure\Persistence\Pdo\MariadbBankAccountRepository($pdo), $pdo, $auditLogger);
$documentFooter = new \App\Infrastructure\Pdf\DocumentFooter($companySettingsRepository, $invoiceSettingsRepository, $bankAccountRepository, $documentFooterSettingsRepository);
$paymentMethodRepository = new \App\Infrastructure\Persistence\Audit\AuditingPaymentMethodRepository(new \App\Infrastructure\Persistence\Pdo\MariadbPaymentMethodRepository($pdo), $pdo, $auditLogger);
$dunningNoticeRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDunningNoticeRepository($pdo);
$dunningSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDunningSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDunningSettingsRepository($pdo), $pdo, $auditLogger);
$invoiceCorrectionRepository = new \App\Infrastructure\Persistence\Audit\AuditingInvoiceCorrectionRepository(new \App\Infrastructure\Persistence\Pdo\MariadbInvoiceCorrectionRepository($pdo), $auditLogger);
// Währungsangabe auf Dokumenten ("EUR" oder "€"), Einstellungen › PDF-Design (Migration 110).
$pdfAmountFormatter = new \App\Infrastructure\Pdf\PdfAmountFormatter($pdfDesignSettingsRepository);
// Starttexte je Dokumenttyp (Migration 113)
$documentIntroTextRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDocumentIntroTextRepository($pdo);
$documentIntroTextRenderer = new \App\Application\Settings\DocumentIntroTextRenderer($documentIntroTextRepository);
$dunningPdfGenerator = new \App\Infrastructure\Pdf\DunningPdfGenerator($documentFooter, $pdfAmountFormatter);
$invoiceDueReminderRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInvoiceDueReminderRepository($pdo);
$invoiceDueReminderSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingInvoiceDueReminderSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbInvoiceDueReminderSettingsRepository($pdo), $pdo, $auditLogger);
$receiptRepository = new MariadbReceiptRepository($pdo);
// Kontoführung (Migration 131)
$accountLedgerRepository = new \App\Infrastructure\Persistence\Audit\AuditingAccountLedgerRepository(new \App\Infrastructure\Persistence\Pdo\MariadbAccountLedgerRepository($pdo), $pdo, $auditLogger);
$mailboxSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingMailboxSettingsRepository(new MariadbMailboxSettingsRepository($pdo), $pdo, $auditLogger);
$receiptInboxAllowedSenderRepository = new MariadbReceiptInboxAllowedSenderRepository($pdo);
$receiptInboxMessageRepository = new MariadbReceiptInboxMessageRepository($pdo);
$receiptInboxAttachmentRepository = new MariadbReceiptInboxAttachmentRepository($pdo);
$pushSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingPushSettingsRepository(new MariadbPushSettingsRepository($pdo), $pdo, $auditLogger);
$pushSubscriptionRepository = new MariadbPushSubscriptionRepository($pdo);

// Subrentals (migration 199): material rented from third-party suppliers.
$subrentalRepository = new \App\Infrastructure\Persistence\Pdo\MariadbSubrentalRepository($pdo);
$subrentalIssueRepository = new \App\Infrastructure\Persistence\Pdo\MariadbSubrentalIssueRepository($pdo);
$subrentalSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbSubrentalSettingsRepository($pdo);
// Partner instances / federation (migration 160)
$partnerInstanceRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPartnerInstanceRepository($pdo);
$partnerInvitationRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPartnerInvitationRepository($pdo);
$partnerRequestRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPartnerRequestRepository($pdo);
// Migration 201: partner material linked to own articles counts towards the stock.
$partnerRequestItemLinkRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPartnerRequestItemLinkRepository($pdo);
$partnerMaterialCoverage = new \App\Application\Federation\PartnerMaterialCoverage($partnerRequestRepository, $partnerRequestItemLinkRepository, $partnerInstanceRepository);
$subrentalCapacity = new \App\Application\Subrental\SubrentalCapacity($subrentalRepository, $partnerMaterialCoverage);
$subrentalReadModel = new \App\Application\Subrental\Query\SubrentalReadModel($subrentalRepository, $subrentalIssueRepository, $supplierRepository, $rentalRepository, $articleRepository, $manufacturerRepository);
$subrentalIssueService = new \App\Application\Subrental\SubrentalIssueService($subrentalCapacity, $subrentalIssueRepository, $rentalItemRepository, $rentalIssuedItemRepository);
$subrentalRentalNotes = new \App\Application\Subrental\SubrentalRentalNotes($subrentalRepository, $supplierRepository, $subrentalReadModel);
$rentalShortageService = new \App\Application\Subrental\RentalShortageService($rentalRepository, $rentalItemRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository, $subrentalCapacity);
// Overbooking overview: short material of all events with suggestions.
$articleAlternatives = new \App\Application\Overbooking\ArticleAlternatives($articleBundleComponentRepository);
$overbookingOverviewService = new \App\Application\Overbooking\OverbookingOverviewService($rentalRepository, $rentalItemRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository, $subrentalCapacity, $customerRepository, $articleAlternatives, $rentalIssuedItemRepository, $subrentalRepository, $supplierRepository, $partnerMaterialCoverage);
$subrentalOrderPdfGenerator = new \App\Infrastructure\Pdf\SubrentalOrderPdfGenerator($fileStorage);
\App\Infrastructure\Http\SubrentalLookup::set($subrentalRepository, $subrentalIssueRepository, $subrentalReadModel, $subrentalRentalNotes, $subrentalIssueService);
$messagingSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingMessagingSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbMessagingSettingsRepository($pdo), $pdo, $auditLogger);
$messageTemplateRepository = new \App\Infrastructure\Persistence\Pdo\MariadbMessageTemplateRepository($pdo);
$messagingTemplateRenderer = new \App\Application\Messaging\MessagingTemplateRenderer($messageTemplateRepository);
$messageSender = new \App\Infrastructure\Messaging\HttpMessageSender($messagingSettingsRepository);
// Techniker & Gewerke (Migration 134): $tradeRepository and
// $rentalTechnicianRepository are created next to the minute programs.
$technicianProfileRepository = new \App\Infrastructure\Persistence\Pdo\MariadbTechnicianProfileRepository($pdo);
$technicianSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingTechnicianSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbTechnicianSettingsRepository($pdo), $pdo, $auditLogger);
$documentStorageTargetRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDocumentStorageTargetRepository($pdo);
$documentStorageAssignmentRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDocumentStorageAssignmentRepository($pdo);
$documentStorageUploadLogRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDocumentStorageUploadLogRepository($pdo);
$documentStorageCloudHttp = new \App\Infrastructure\DocumentStorage\Cloud\CurlCloudHttpClient();
$documentStorageOAuthClient = new \App\Infrastructure\DocumentStorage\Cloud\CloudOAuthClient($documentStorageCloudHttp);
$documentStorageClientFactory = new \App\Infrastructure\DocumentStorage\StorageClientFactory($documentStorageTargetRepository, $documentStorageCloudHttp, $documentStorageOAuthClient);
// Ordner für Veranstaltungen/Kunden (Migration 148)
$storageFolderRepository = new \App\Infrastructure\Persistence\Pdo\MariadbStorageFolderRepository($pdo);
$documentStoragePusher = new \App\Infrastructure\DocumentStorage\DocumentStoragePusher(
    $documentStorageAssignmentRepository,
    $documentStorageTargetRepository,
    $documentStorageUploadLogRepository,
    $documentStorageClientFactory,
);
$passwordSetupTokenRepository = new MariadbPasswordSetupTokenRepository($pdo);
$passwordSetupTokenIssuer = new PasswordSetupTokenIssuer($passwordSetupTokenRepository, $mailer, $emailTemplateRenderer);

// --- Backup-Export/-Import (siehe App\Infrastructure\Backup\*) ----------
$backupTempDirectory = __DIR__ . '/../storage/tmp';
$backupDatabaseDumper = new \App\Infrastructure\Persistence\Pdo\MariadbDatabaseDumper($pdo);
$backupDatabaseRestorer = new \App\Infrastructure\Persistence\Pdo\MariadbDatabaseRestorer($pdo);
$backupArchiveBuilder = new \App\Infrastructure\Backup\BackupArchiveBuilder($backupDatabaseDumper, __DIR__ . '/../storage/uploads', $backupTempDirectory);
$backupMigrationRunner = new \App\Infrastructure\Migrations\MigrationRunner($pdo, __DIR__ . '/../database/migrations');
$backupArchiveImporter = new \App\Infrastructure\Backup\BackupArchiveImporter($backupDatabaseRestorer, $backupMigrationRunner, __DIR__ . '/../storage/uploads', $backupTempDirectory);
// Automatic backup to storage targets (migration 156, bin/run-automatic-backup.php).
$backupSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingBackupSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbBackupSettingsRepository($pdo), $pdo, $auditLogger);
$backupRunRepository = new \App\Infrastructure\Persistence\Pdo\MariadbBackupRunRepository($pdo);

// --- Command-Bus ---------------------------------------------------------
$commandBus = new CommandBus();
$commandBus->register(\App\Application\Overbooking\Command\SwapRentalArticle::class, new \App\Application\Overbooking\Command\SwapRentalArticleHandler($rentalRepository, $rentalItemRepository, $rentalIssuedItemRepository, $articleRepository, $articleAlternatives, $rentalBundleRepository, $rentalBundlePlanner, $articleBundleComponentRepository, $rentalSetBookingRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateDocumentIntroTexts::class, new \App\Application\Settings\Command\UpdateDocumentIntroTextsHandler($documentIntroTextRepository));
$setPositionValidator = new \App\Application\ArticleSet\SetPositionValidator($articleSetRepository);
// Sets (Migration 113)
$commandBus->register(\App\Application\ArticleSet\Command\CreateArticleSet::class, new \App\Application\ArticleSet\Command\CreateArticleSetHandler($articleSetRepository, $articleRepository));
$commandBus->register(\App\Application\ArticleSet\Command\UpdateArticleSet::class, new \App\Application\ArticleSet\Command\UpdateArticleSetHandler($articleSetRepository, $articleRepository));
$commandBus->register(\App\Application\ArticleSet\Command\DeleteArticleSet::class, new \App\Application\ArticleSet\Command\DeleteArticleSetHandler($articleSetRepository, $rentalSetBookingRepository));

// --- Query-Bus -------------------------------------------------------------
// Bewusst bereits hier (statt erst unten vor den eigentlichen Query-Registrierungen)
// instanziiert: einzelne Query-Registrierungen stehen aus historischen Gründen
// zwischen den Command-Registrierungen weiter oben im Dateiverlauf (z. B.
// Auftragsbestätigungen, Überzugs-/Fälligkeits-Einstellungen) und würden sonst
// "Undefined variable $queryBus" auslösen, da $queryBus zum Zeitpunkt ihrer
// Ausführung noch nicht existierte.
$queryBus = new QueryBus();
$queryBus->register(\App\Application\Settings\Query\GetDocumentIntroTexts::class, new \App\Application\Settings\Query\GetDocumentIntroTextsHandler($documentIntroTextRepository));
// Sets (Migration 113)
$getArticleSetHandler = new \App\Application\ArticleSet\Query\GetArticleSetHandler($articleSetRepository, $articleLabelResolver);
$queryBus->register(\App\Application\ArticleSet\Query\GetArticleSet::class, $getArticleSetHandler);
$setContentsResolver = new \App\Application\ArticleSet\SetContentsResolver($getArticleSetHandler, $articleSetRepository, $articleLabelResolver);
$queryBus->register(\App\Application\ArticleSet\Query\ListArticleSets::class, new \App\Application\ArticleSet\Query\ListArticleSetsHandler($articleSetRepository, $getArticleSetHandler));

$queryBus->register(\App\Application\Settings\Query\GetPdfLayoutSettings::class, new \App\Application\Settings\Query\GetPdfLayoutSettingsHandler($pdfLayoutSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePdfLayoutSettings::class, new \App\Application\Settings\Command\UpdatePdfLayoutSettingsHandler($pdfLayoutSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\CopyPdfLayout::class, new \App\Application\Settings\Command\CopyPdfLayoutHandler($pdfLayoutSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateDocumentFooterSettings::class, new \App\Application\Settings\Command\UpdateDocumentFooterSettingsHandler($documentFooterSettingsRepository));

$commandBus->register(\App\Application\Category\Command\CreateCategory::class, new CreateCategoryHandler($categoryRepository));
$commandBus->register(\App\Application\Category\Command\UpdateCategory::class, new UpdateCategoryHandler($categoryRepository));
$commandBus->register(\App\Application\Category\Command\DeleteCategory::class, new DeleteCategoryHandler($categoryRepository, $articleRepository));

$commandBus->register(\App\Application\ClosingTextTemplate\Command\CreateClosingTextTemplateFolder::class, new \App\Application\ClosingTextTemplate\Command\CreateClosingTextTemplateFolderHandler($closingTextTemplateFolderRepository));
$commandBus->register(\App\Application\ClosingTextTemplate\Command\UpdateClosingTextTemplateFolder::class, new \App\Application\ClosingTextTemplate\Command\UpdateClosingTextTemplateFolderHandler($closingTextTemplateFolderRepository));
$commandBus->register(\App\Application\ClosingTextTemplate\Command\DeleteClosingTextTemplateFolder::class, new \App\Application\ClosingTextTemplate\Command\DeleteClosingTextTemplateFolderHandler($closingTextTemplateFolderRepository, $closingTextTemplateRepository));
$commandBus->register(\App\Application\ClosingTextTemplate\Command\DeleteClosingTextTemplate::class, new \App\Application\ClosingTextTemplate\Command\DeleteClosingTextTemplateHandler($closingTextTemplateRepository));
// CreateClosingTextTemplate/UpdateClosingTextTemplate werden weiter unten
// registriert (siehe dort), da sie $htmlSanitizer benötigen, das erst
// später instanziiert wird.

$commandBus->register(\App\Application\Manufacturer\Command\CreateManufacturer::class, new CreateManufacturerHandler($manufacturerRepository));
$commandBus->register(\App\Application\Manufacturer\Command\UpdateManufacturer::class, new UpdateManufacturerHandler($manufacturerRepository));
$commandBus->register(\App\Application\Manufacturer\Command\DeleteManufacturer::class, new DeleteManufacturerHandler($manufacturerRepository));
$commandBus->register(\App\Application\LaborTime\Command\CreateLaborTimeArticle::class, new CreateLaborTimeArticleHandler($laborTimeArticleRepository));
$commandBus->register(\App\Application\LaborTime\Command\UpdateLaborTimeArticle::class, new UpdateLaborTimeArticleHandler($laborTimeArticleRepository));
$commandBus->register(\App\Application\LaborTime\Command\DeleteLaborTimeArticle::class, new DeleteLaborTimeArticleHandler($laborTimeArticleRepository));

$commandBus->register(\App\Application\Article\Command\CreateArticle::class, new CreateArticleHandler($articleRepository, $manufacturerRepository, $categoryRepository, $articleBundleComponentRepository, $rentalBundleRepository, $inventoryNumberRepository, powerDistributors: $powerDistributorRepository, cables: $cableRepository, digitalStageboxes: $digitalStageboxRepository, mixingConsoles: $mixingConsoleRepository, inspectionAssignment: $articleInspectionAssignment));
$commandBus->register(\App\Application\Article\Command\UpdateArticle::class, new UpdateArticleHandler($articleRepository, $manufacturerRepository, $categoryRepository, $articleBundleComponentRepository, $rentalBundleRepository, $inventoryNumberRepository, powerDistributors: $powerDistributorRepository, cables: $cableRepository, digitalStageboxes: $digitalStageboxRepository, mixingConsoles: $mixingConsoleRepository, inspectionAssignment: $articleInspectionAssignment));
// Leitungen (Migration 125)
$cableSettingsHandler = new \App\Application\Cable\Command\CableSettingsHandler($cableRepository);
// Techniker & Gewerke (Migration 134)
$technicianNotifier = new \App\Application\Technician\TechnicianNotifier(
    $rentalTechnicianRepository,
    $rentalRepository,
    $userRepository,
    $technicianProfileRepository,
    $tradeRepository,
    $mailer,
    $emailTemplateRenderer,
    $smtpSettingsRepository,
    $companySettingsRepository,
    $integrationBaseSettingsRepository,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
);
$commandBus->register(\App\Application\Technician\Command\SaveTrade::class, new \App\Application\Technician\Command\SaveTradeHandler($tradeRepository));
$commandBus->register(\App\Application\Technician\Command\DeleteTrade::class, new \App\Application\Technician\Command\DeleteTradeHandler($tradeRepository));
$commandBus->register(\App\Application\Technician\Command\SaveTechnicianSettings::class, new \App\Application\Technician\Command\SaveTechnicianSettingsHandler($technicianSettingsRepository));
$commandBus->register(\App\Application\Technician\Command\SaveTechnicianProfile::class, new \App\Application\Technician\Command\SaveTechnicianProfileHandler($technicianProfileRepository));
$commandBus->register(\App\Application\Technician\Command\SetRentalTrades::class, new \App\Application\Technician\Command\SetRentalTradesHandler($tradeRepository));
$commandBus->register(\App\Application\Technician\Command\AssignTechnician::class, new \App\Application\Technician\Command\AssignTechnicianHandler($rentalTechnicianRepository, $rentalRepository, $userRepository, $technicianProfileRepository, $tradeRepository, $technicianNotifier));
$commandBus->register(\App\Application\Technician\Command\UpdateRentalTechnician::class, new \App\Application\Technician\Command\UpdateRentalTechnicianHandler($rentalTechnicianRepository, $tradeRepository));
$commandBus->register(\App\Application\Technician\Command\RemoveRentalTechnician::class, new \App\Application\Technician\Command\RemoveRentalTechnicianHandler($rentalTechnicianRepository));
$commandBus->register(\App\Application\Technician\Command\RespondToTechnicianRequest::class, new \App\Application\Technician\Command\RespondToTechnicianRequestHandler($rentalTechnicianRepository, $rentalRepository));
$commandBus->register(\App\Application\Technician\Command\NotifyTechnician::class, new \App\Application\Technician\Command\NotifyTechnicianHandler($technicianNotifier));
$queryBus->register(\App\Application\Technician\Query\GetRentalTechnicians::class, new \App\Application\Technician\Query\GetRentalTechniciansHandler($rentalTechnicianRepository, $tradeRepository, $userRepository, $technicianProfileRepository));
$queryBus->register(\App\Application\Technician\Query\ListTechnicianRentals::class, new \App\Application\Technician\Query\ListTechnicianRentalsHandler($rentalTechnicianRepository, $rentalRepository, $tradeRepository));
// Veranstaltungs-Audio (Migration 135)
$rentalAudioFileRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalAudioFileRepository($pdo);
$audioPlayerRepository = new \App\Infrastructure\Persistence\Pdo\MariadbAudioPlayerRepository($pdo);
$audioSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbAudioSettingsRepository($pdo);
$rentalAudioSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalAudioSettingsRepository($pdo);
$organizerLoginRepository = new \App\Infrastructure\Persistence\Pdo\MariadbOrganizerLoginRepository($pdo);
$playbackRequestRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPlaybackRequestRepository($pdo);
$rentalAudioFileHandler = new \App\Application\EventAudio\Command\RentalAudioFileHandler($rentalAudioFileRepository, $audioSettingsRepository, $fileStorage);
foreach (['UploadRentalAudioFile', 'UpdateRentalAudioFile', 'DeleteRentalAudioFile'] as $eaCommand) {
    $commandBus->register('App\\Application\\EventAudio\\Command\\' . $eaCommand, $rentalAudioFileHandler);
}
$audioAdminHandler = new \App\Application\EventAudio\Command\AudioAdminHandler($audioPlayerRepository, $audioSettingsRepository, $rentalAudioSettingsRepository, $fileStorage);
foreach (['SaveAudioPlayer', 'RegenerateAudioPlayerToken', 'DeleteAudioPlayer', 'SaveAudioSettings', 'UploadGong', 'ResetGong', 'SaveRentalAudioSettings', 'UploadRentalAudioLogo', 'DeleteRentalAudioLogo'] as $eaCommand) {
    $commandBus->register('App\\Application\\EventAudio\\Command\\' . $eaCommand, $audioAdminHandler);
}
$organizerLoginHandler = new \App\Application\EventAudio\Command\OrganizerLoginHandler($organizerLoginRepository);
foreach (['CreateOrganizerLogin', 'UpdateOrganizerLogin', 'DeleteOrganizerLogin', 'AuthenticateOrganizer'] as $eaCommand) {
    $commandBus->register('App\\Application\\EventAudio\\Command\\' . $eaCommand, $organizerLoginHandler);
}
// Kopplung per 6-stelligem Code (Migration 141)
$audioPairingCodeRepository = new \App\Infrastructure\Persistence\Pdo\MariadbAudioPairingCodeRepository($pdo);
$audioPairingHandler = new \App\Application\EventAudio\Command\AudioPairingHandler($audioPairingCodeRepository, $audioPlayerRepository, $rentalAudioSettingsRepository);
foreach (['CreateAudioPairingCode', 'PairAudioPlayer'] as $eaCommand) {
    $commandBus->register('App\\Application\\EventAudio\\Command\\' . $eaCommand, $audioPairingHandler);
}
$playbackHandler = new \App\Application\EventAudio\Command\PlaybackHandler($playbackRequestRepository, $rentalAudioFileRepository, $rentalAudioSettingsRepository, $audioSettingsRepository, $fileStorage);
foreach (['RequestPlayback', 'CancelPlayback', 'ReportPlaybackStatus', 'ReplayPlayback'] as $eaCommand) {
    $commandBus->register('App\\Application\\EventAudio\\Command\\' . $eaCommand, $playbackHandler);
}
// Geplante Einspieler (Migration 136)
$scheduledPlaybackRepository = new \App\Infrastructure\Persistence\Pdo\MariadbScheduledPlaybackRepository($pdo);
$scheduledPlaybackHandler = new \App\Application\EventAudio\Command\ScheduledPlaybackHandler($scheduledPlaybackRepository, $rentalAudioFileRepository, $rentalAudioFileHandler, $rentalRepository);
$commandBus->register(\App\Application\EventAudio\Command\SchedulePlayback::class, $scheduledPlaybackHandler);
$commandBus->register(\App\Application\EventAudio\Command\CancelScheduledPlayback::class, $scheduledPlaybackHandler);
// Messages from the organizer to the stage display / FOH (migration 169).
$eventMessageRepository = new \App\Infrastructure\Persistence\Pdo\MariadbEventMessageRepository($pdo);
$eventMessageHandler = new \App\Application\EventMessage\Command\EventMessageHandler($eventMessageRepository, $minuteProgramRepository);
foreach (['SendEventMessage', 'AcknowledgeEventMessage', 'CloseEventMessage'] as $emCommand) {
    $commandBus->register('App\\Application\\EventMessage\\Command\\' . $emCommand, $eventMessageHandler);
}
$scheduledPlaybackDispatcher = new \App\Application\EventAudio\ScheduledPlaybackDispatcher($scheduledPlaybackRepository, $playbackHandler);

// Stage & FOH displays (migration 168)
$displayClientRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDisplayClientRepository($pdo);
$displaySettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDisplaySettingsRepository($pdo);
$displayAdminHandler = new \App\Application\Display\Command\DisplayAdminHandler($displayClientRepository, $displaySettingsRepository, $rentalRepository, $minuteProgramRepository);
foreach (['SaveDisplayClient', 'RegenerateDisplayClientToken', 'DeleteDisplayClient', 'SaveDisplaySettings'] as $displayCommand) {
    $commandBus->register('App\\Application\\Display\\Command\\' . $displayCommand, $displayAdminHandler);
}
$displayProgramResolver = new \App\Application\Display\DisplayProgramResolver($minuteProgramRepository, $rentalRepository, $minuteProgramDetailBuilder);
// Kontoführung (Migration 131)
$commandBus->register(\App\Application\Banking\Command\SaveOpeningBalance::class, new \App\Application\Banking\Command\SaveOpeningBalanceHandler($accountLedgerRepository, $bankAccountRepository));
$commandBus->register(\App\Application\Banking\Command\AddAccountTransaction::class, new \App\Application\Banking\Command\AddAccountTransactionHandler($accountLedgerRepository, $bankAccountRepository));
$commandBus->register(\App\Application\Banking\Command\BookReceiptPayment::class, new \App\Application\Banking\Command\BookReceiptPaymentHandler($accountLedgerRepository, $bankAccountRepository, $receiptRepository, $supplierRepository));
$commandBus->register(\App\Application\Banking\Command\BookInvoicePayment::class, new \App\Application\Banking\Command\BookInvoicePaymentHandler($accountLedgerRepository, $bankAccountRepository, $invoiceRepository, $customerRepository));
$commandBus->register(\App\Application\Banking\Command\DeleteAccountTransaction::class, new \App\Application\Banking\Command\DeleteAccountTransactionHandler($accountLedgerRepository, $receiptRepository, $invoiceRepository));
$queryBus->register(\App\Application\Banking\Query\GetAccountLedger::class, new \App\Application\Banking\Query\GetAccountLedgerHandler($accountLedgerRepository, $bankAccountRepository));
// Betriebsurlaub (Migration 130)
$commandBus->register(\App\Application\CompanyHoliday\Command\SaveCompanyHoliday::class, new \App\Application\CompanyHoliday\Command\SaveCompanyHolidayHandler($companyHolidayRepository));
$commandBus->register(\App\Application\CompanyHoliday\Command\DeleteCompanyHoliday::class, new \App\Application\CompanyHoliday\Command\DeleteCompanyHolidayHandler($companyHolidayRepository));
$queryBus->register(\App\Application\CompanyHoliday\Query\ListCompanyHolidays::class, new \App\Application\CompanyHoliday\Query\ListCompanyHolidaysHandler($companyHolidayRepository));
foreach ([\App\Application\Cable\Command\SaveCableType::class, \App\Application\Cable\Command\DeleteCableType::class, \App\Application\Cable\Command\SaveConnectorType::class, \App\Application\Cable\Command\DeleteConnectorType::class] as $cableCommand) {
    $commandBus->register($cableCommand, $cableSettingsHandler);
}
// Digitale Protokolle (Migration 152)
$digitalProtocolSettingsHandler = new \App\Application\DigitalStagebox\Command\DigitalProtocolSettingsHandler($digitalStageboxRepository, $mixingConsoleRepository);
$commandBus->register(\App\Application\DigitalStagebox\Command\SaveDigitalProtocol::class, $digitalProtocolSettingsHandler);
$commandBus->register(\App\Application\DigitalStagebox\Command\DeleteDigitalProtocol::class, $digitalProtocolSettingsHandler);
$commandBus->register(\App\Application\Article\Command\DeleteArticle::class, new DeleteArticleHandler($articleRepository, $fileStorage, $caseContentItemRepository, $rentalItemRepository, $articleChannelListingRepository, $articleChannelPublisherRegistry, $articleBundleComponentRepository, $articleSetRepository, $subrentalRepository));
$commandBus->register(\App\Application\Article\Command\SetArticleActive::class, new \App\Application\Article\Command\SetArticleActiveHandler($articleRepository));
$commandBus->register(\App\Application\Article\Command\AddArticleImage::class, new AddArticleImageHandler($articleRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\Article\Command\DeleteArticleImage::class, new DeleteArticleImageHandler($articleRepository, $fileStorage));
$commandBus->register(\App\Application\Article\Command\SetArticleDocumentImage::class, new \App\Application\Article\Command\SetArticleDocumentImageHandler($articleRepository));
$commandBus->register(\App\Application\Article\Command\AddInventoryNumber::class, new AddInventoryNumberHandler($inventoryNumberRepository, $articleRepository, $manufacturerRepository, $supplierRepository, $receiptRepository, $firmwareVersionRepository, $inventoryNumberNetworkService, $warehouseRepository));
$commandBus->register(\App\Application\Article\Command\UpdateInventoryNumber::class, new UpdateInventoryNumberHandler($inventoryNumberRepository, $supplierRepository, $receiptRepository, $articleRepository, $firmwareVersionRepository, $inventoryNumberNetworkService, $warehouseRepository));
// Networks (migration 155)
$networkSettingsHandler = new \App\Application\Network\Command\NetworkSettingsHandler($networkRepository, $categoryRepository);
foreach ([\App\Application\Network\Command\SaveNetwork::class, \App\Application\Network\Command\DeleteNetwork::class, \App\Application\Network\Command\SaveNetworkCategoryRange::class, \App\Application\Network\Command\DeleteNetworkCategoryRange::class] as $networkCommand) {
    $commandBus->register($networkCommand, $networkSettingsHandler);
}
// Power planning of events (migration 159)
$rentalPowerPlanRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalPowerPlanRepository($pdo);
$rentalPowerSetupLoader = new \App\Application\PowerPlan\RentalPowerSetupLoader($rentalRepository, $rentalItemRepository, $articleRepository, $manufacturerRepository, $categoryRepository, $powerDistributorRepository, $venuePowerConnectionRepository, $rentalPowerPlanRepository);
$commandBus->register(\App\Application\PowerPlan\Command\SaveRentalPowerPlan::class, new \App\Application\PowerPlan\Command\SaveRentalPowerPlanHandler($rentalPowerSetupLoader, $rentalPowerPlanRepository));
$commandBus->register(\App\Application\PowerPlan\Command\ApplyRentalPowerSuggestions::class, new \App\Application\PowerPlan\Command\ApplyRentalPowerSuggestionsHandler($rentalPowerSetupLoader, $rentalPowerPlanRepository));
$commandBus->register(\App\Application\PowerPlan\Command\SetArticleInputPower::class, new \App\Application\PowerPlan\Command\SetArticleInputPowerHandler($rentalPowerPlanRepository, $articleRepository, $categoryRepository));
$queryBus->register(\App\Application\PowerPlan\Query\GetArticleInputPower::class, new \App\Application\PowerPlan\Query\GetArticleInputPowerHandler($rentalPowerPlanRepository));
$queryBus->register(\App\Application\PowerPlan\Query\GetRentalPowerPlan::class, new \App\Application\PowerPlan\Query\GetRentalPowerPlanHandler($rentalPowerSetupLoader));
$commandBus->register(\App\Application\Network\Command\SaveArticleNetworkSettings::class, new \App\Application\Network\Command\SaveArticleNetworkSettingsHandler($networkRepository, $articleRepository, $networkInterfaceResolver));
$networkQueryHandler = new \App\Application\Network\Query\NetworkQueryHandler($networkRepository, $categoryRepository, $articleRepository, $inventoryNumberRepository, $inventoryNumberNetworkService);
foreach ([\App\Application\Network\Query\GetNetworkSettings::class, \App\Application\Network\Query\GetNetworkDetail::class, \App\Application\Network\Query\GetInventoryNumberNetworkForm::class, \App\Application\Network\Query\GetArticleNetworkOverview::class] as $networkQuery) {
    $queryBus->register($networkQuery, $networkQueryHandler);
}
// Partner instances / federation (migration 160)
$federationClient = new \App\Infrastructure\Federation\HttpFederationClient();
$localInstance = new \App\Infrastructure\Federation\LocalInstance($companySettingsRepository, $integrationBaseSettingsRepository);
// Inspection services (migration 190)
$inspectionAccess = new \App\Application\Inspection\InspectionAccess($inspectionRightRepository);
$inspectionNotifier = new \App\Application\Inspection\InspectionNotifier($userRepository, $inspectionRightRepository, $mailer, $pushSettingsRepository, $pushSubscriptionRepository);
$inspectionFailureHandler = new \App\Application\Inspection\InspectionFailureHandler($rmaRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository, $inspectionProviderRepository, $inspectionNotifier, $localInstance);
$inspectionService = new \App\Application\Inspection\InspectionService($inspectionRepository, $inspectionTypeRepository, $inspectionAssignmentRepository, $inspectionProviderRepository, $inventoryNumberRepository, $articleRepository, $inspectionAccess, $inspectionFailureHandler, $fileStorage, $uploadedImageOptimizer);
$inspectionStatusService = new \App\Application\Inspection\InspectionStatusService($inspectionTypeRepository, $inspectionAssignmentRepository, $inspectionRepository, $inspectionReleaseRepository, $rentalInspectionConfirmationRepository);
$rentalInspectionGate = new \App\Application\Inspection\RentalInspectionGate($inspectionStatusService, $rentalInspectionConfirmationRepository, $inspectionReleaseRepository, $inspectionAccess);
$inspectionConfigService = new \App\Application\Inspection\InspectionConfigService($inspectionTypeRepository, $inspectionRegulationRepository, $inspectionRightRepository, $inspectionProviderRepository, $inspectionSettingsRepository);
$inspectionDigestSender = new \App\Application\Inspection\InspectionDigestSender($inspectionStatusService, $inspectionSettingsRepository, $userRepository, $inspectionNotifier, $localInstance);
// Routine maintenance (migration 208): daily check and digest, see bin/check-routine-maintenance.php.
$routineMaintenanceDigestSender = new \App\Application\RoutineMaintenance\RoutineMaintenanceDigestSender($routineMaintenanceService, $routineMaintenanceSettingsRepository, $userRepository, $inspectionNotifier, $localInstance);
$partnerRentalGateway = new \App\Application\Federation\DefaultPartnerRentalGateway($commandBus, $queryBus, $articleRepository, $manufacturerRepository, $categoryRepository, $inventoryNumberRepository, $rentalRepository, $customerRepository, $userRepository, $tradeRepository, $rentalTechnicianRepository);
$incomingPartnerRequestAcceptor = new \App\Application\Federation\IncomingRequestAcceptor($partnerRequestRepository, $partnerInstanceRepository, $partnerRentalGateway);
$inboundFederationService = new \App\Application\Federation\InboundFederationService($partnerInstanceRepository, $partnerInvitationRepository, $partnerRequestRepository, $partnerRentalGateway, $incomingPartnerRequestAcceptor, $localInstance);
$partnerCommandHandler = new \App\Application\Federation\Command\PartnerCommandHandler($partnerInstanceRepository, $partnerInvitationRepository, $partnerRequestRepository, $federationClient, $localInstance, $partnerRentalGateway, $incomingPartnerRequestAcceptor, $partnerRequestItemLinkRepository, $articleRepository);
$partnerCommands = [
    \App\Application\Federation\Command\CreatePartnerInvitation::class,
    \App\Application\Federation\Command\DeletePartnerInvitation::class,
    \App\Application\Federation\Command\AcceptPartnerInvitation::class,
    \App\Application\Federation\Command\ConfirmPartner::class,
    \App\Application\Federation\Command\DeclinePartner::class,
    \App\Application\Federation\Command\UpdatePartnerSettings::class,
    \App\Application\Federation\Command\ProposePartnerDiscount::class,
    \App\Application\Federation\Command\AcceptPartnerDiscount::class,
    \App\Application\Federation\Command\RejectPartnerDiscount::class,
    \App\Application\Federation\Command\EndPartnership::class,
    \App\Application\Federation\Command\DeletePartner::class,
    \App\Application\Federation\Command\TestPartnerConnection::class,
    \App\Application\Federation\Command\SendPartnerMaterialRequest::class,
    \App\Application\Federation\Command\SendPartnerTechnicianRequest::class,
    \App\Application\Federation\Command\AcceptIncomingPartnerRequest::class,
    \App\Application\Federation\Command\DeclineIncomingPartnerRequest::class,
    \App\Application\Federation\Command\CancelOutgoingPartnerRequest::class,
    \App\Application\Federation\Command\RefreshOutgoingPartnerRequest::class,
    \App\Application\Federation\Command\ResendPartnerRequestStatus::class,
    \App\Application\Federation\Command\LinkPartnerRequestItems::class,
];
foreach ($partnerCommands as $partnerCommand) {
    $commandBus->register($partnerCommand, $partnerCommandHandler);
}
$partnerQueryHandler = new \App\Application\Federation\Query\PartnerQueryHandler($partnerInstanceRepository, $partnerInvitationRepository, $partnerRequestRepository, $federationClient, $localInstance, $partnerRentalGateway, $incomingPartnerRequestAcceptor, $customerRepository, $partnerRequestItemLinkRepository, $articleRepository, $manufacturerRepository);
// Overbooking overview: live search in the partner pools with a short timeout.
$partnerPoolSearch = new \App\Application\Federation\PartnerPoolSearch($partnerInstanceRepository, new \App\Infrastructure\Federation\HttpFederationClient(5));
$partnerQueries = [
    \App\Application\Federation\Query\GetPartnerOverview::class,
    \App\Application\Federation\Query\GetPartner::class,
    \App\Application\Federation\Query\PreviewPartnerInvitation::class,
    \App\Application\Federation\Query\ListPartnerRequests::class,
    \App\Application\Federation\Query\GetPartnerRequest::class,
    \App\Application\Federation\Query\BrowsePartnerPool::class,
    \App\Application\Federation\Query\GetPartnerTechnicianOptions::class,
    \App\Application\Federation\Query\ListPartnerRequestsForRental::class,
];
foreach ($partnerQueries as $partnerQuery) {
    $queryBus->register($partnerQuery, $partnerQueryHandler);
}
$commandBus->register(\App\Application\Article\Command\AddFirmwareVersion::class, new \App\Application\Article\Command\AddFirmwareVersionHandler($firmwareVersionRepository, $articleRepository));
$commandBus->register(\App\Application\Article\Command\DeleteFirmwareVersion::class, new \App\Application\Article\Command\DeleteFirmwareVersionHandler($firmwareVersionRepository, $inventoryNumberRepository));
$commandBus->register(\App\Application\Article\Command\DeleteInventoryNumber::class, new DeleteInventoryNumberHandler($inventoryNumberRepository, $rmaRepository, $saleRepository));
$commandBus->register(\App\Application\Article\Command\AddArticleAccessory::class, new AddArticleAccessoryHandler($articleAccessoryRepository, $articleRepository));
$commandBus->register(\App\Application\Article\Command\UpdateArticleAccessory::class, new UpdateArticleAccessoryHandler($articleAccessoryRepository));
$commandBus->register(\App\Application\Article\Command\DeleteArticleAccessory::class, new DeleteArticleAccessoryHandler($articleAccessoryRepository));
$commandBus->register(\App\Application\Article\Command\AddArticlePreIssueCheck::class, new \App\Application\Article\Command\AddArticlePreIssueCheckHandler($articlePreIssueCheckRepository, $articleRepository));
$commandBus->register(\App\Application\Article\Command\UpdateArticlePreIssueCheck::class, new \App\Application\Article\Command\UpdateArticlePreIssueCheckHandler($articlePreIssueCheckRepository));
$commandBus->register(\App\Application\Article\Command\DeleteArticlePreIssueCheck::class, new \App\Application\Article\Command\DeleteArticlePreIssueCheckHandler($articlePreIssueCheckRepository));
$openAiImageClient = new \App\Infrastructure\Integration\OpenAi\OpenAiImageClient();
$commandBus->register(\App\Application\Article\Command\GenerateArticleAdImage::class, new \App\Application\Article\Command\GenerateArticleAdImageHandler(
    $articleRepository,
    $manufacturerRepository,
    $categoryRepository,
    $articleAdImageRepository,
    $fileStorage,
    $aiAdImageSettingsRepository,
    $openAiImageClient,
));
$commandBus->register(\App\Application\Article\Command\RefineArticleAdImage::class, new \App\Application\Article\Command\RefineArticleAdImageHandler(
    $articleAdImageRepository,
    $fileStorage,
    $aiAdImageSettingsRepository,
    $openAiImageClient,
));
$commandBus->register(\App\Application\Article\Command\AddArticleAdImageToGallery::class, new \App\Application\Article\Command\AddArticleAdImageToGalleryHandler($articleAdImageRepository, $articleRepository, $fileStorage));
$commandBus->register(\App\Application\Article\Command\DeleteArticleAdImage::class, new \App\Application\Article\Command\DeleteArticleAdImageHandler($articleAdImageRepository, $fileStorage));
$commandBus->register(\App\Application\Article\Command\SetArticleChannelEnabled::class, new \App\Application\Article\Command\SetArticleChannelEnabledHandler($articleRepository, $articleChannelListingRepository, $articleChannelPublisherRegistry, $articleChannelUrlBuilder));
$commandBus->register(\App\Application\Article\Command\SyncArticleChannel::class, new \App\Application\Article\Command\SyncArticleChannelHandler($articleRepository, $articleChannelListingRepository, $articleChannelPublisherRegistry, $articleChannelUrlBuilder));

$commandBus->register(\App\Application\Rma\Command\CreateRma::class, new CreateRmaHandler($rmaRepository, $inventoryNumberRepository, $rmaReceiptRepository));
$commandBus->register(\App\Application\Rma\Command\UpdateRma::class, new UpdateRmaHandler($rmaRepository, $rmaReceiptRepository));
$commandBus->register(\App\Application\Rma\Command\DeleteRma::class, new DeleteRmaHandler($rmaRepository, $rmaDocumentRepository, $rmaPackagePhotoRepository, $fileStorage));
$commandBus->register(\App\Application\Rma\Command\AttachRmaDocument::class, new AttachRmaDocumentHandler($rmaRepository, $rmaDocumentRepository, $fileStorage));
$commandBus->register(\App\Application\Rma\Command\DeleteRmaDocument::class, new DeleteRmaDocumentHandler($rmaDocumentRepository, $fileStorage));
$commandBus->register(\App\Application\Rma\Command\AttachRmaPackagePhoto::class, new AttachRmaPackagePhotoHandler($rmaRepository, $rmaPackagePhotoRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\Rma\Command\DeleteRmaPackagePhoto::class, new DeleteRmaPackagePhotoHandler($rmaPackagePhotoRepository, $fileStorage));

$commandBus->register(\App\Application\ElectricalInspection\Command\CreateElectricalInspection::class, new CreateElectricalInspectionHandler($inspectionService, $inspectionTypeRepository));

$commandBus->register(\App\Application\Customer\Command\CreateCustomer::class, new CreateCustomerHandler($customerRepository, $documentNumberSequence, $pdo, $customerContactRepository));
$commandBus->register(\App\Application\Customer\Command\ImportCustomersFromCsv::class, new \App\Application\Customer\Command\ImportCustomersFromCsvHandler($customerRepository, $documentNumberSequence, $pdo));
$commandBus->register(\App\Application\Customer\Command\UpdateCustomer::class, new UpdateCustomerHandler($customerRepository, $customerContactRepository));
$commandBus->register(\App\Application\Customer\Command\DeleteCustomer::class, new DeleteCustomerHandler($customerRepository, new \App\Infrastructure\Persistence\Pdo\PdoCustomerDocumentCheck($pdo), $auditRedactor, $customerContactRepository));

$commandBus->register(\App\Application\CaseItem\Command\CreateCaseItem::class, new CreateCaseItemHandler($caseItemRepository, $manufacturerRepository));
$commandBus->register(\App\Application\CaseItem\Command\UpdateCaseItem::class, new UpdateCaseItemHandler($caseItemRepository, $manufacturerRepository));
$commandBus->register(\App\Application\CaseItem\Command\DeleteCaseItem::class, new DeleteCaseItemHandler($caseItemRepository));
$commandBus->register(\App\Application\CaseItem\Command\AddCaseInventoryNumber::class, new AddCaseInventoryNumberHandler($caseInventoryNumberRepository, $caseItemRepository, $pdo, $documentNumberSequence, $manufacturerRepository));
$commandBus->register(\App\Application\CaseItem\Command\UpdateCaseInventoryNumber::class, new UpdateCaseInventoryNumberHandler($caseInventoryNumberRepository));
$commandBus->register(\App\Application\CaseItem\Command\DeleteCaseInventoryNumber::class, new DeleteCaseInventoryNumberHandler($caseInventoryNumberRepository, $caseInventoryNumberImageRepository, $fileStorage));
$commandBus->register(\App\Application\CaseItem\Command\AddCaseInventoryNumberImage::class, new \App\Application\CaseItem\Command\AddCaseInventoryNumberImageHandler($caseInventoryNumberRepository, $caseInventoryNumberImageRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\CaseItem\Command\DeleteCaseInventoryNumberImage::class, new \App\Application\CaseItem\Command\DeleteCaseInventoryNumberImageHandler($caseInventoryNumberImageRepository, $fileStorage));
$commandBus->register(\App\Application\CaseItem\Command\AddCaseContentItem::class, new AddCaseContentItemHandler($caseContentItemRepository, $caseInventoryNumberRepository, $articleRepository));
$commandBus->register(\App\Application\CaseItem\Command\UpdateCaseContentItem::class, new UpdateCaseContentItemHandler($caseContentItemRepository));
$commandBus->register(\App\Application\CaseItem\Command\DeleteCaseContentItem::class, new DeleteCaseContentItemHandler($caseContentItemRepository));

$commandBus->register(\App\Application\Supplier\Command\CreateSupplier::class, new CreateSupplierHandler($supplierRepository));
$commandBus->register(\App\Application\Supplier\Command\UpdateSupplier::class, new UpdateSupplierHandler($supplierRepository));
$commandBus->register(\App\Application\Supplier\Command\DeleteSupplier::class, new DeleteSupplierHandler($supplierRepository, $subrentalRepository));

$commandBus->register(\App\Application\Vehicle\Command\CreateVehicle::class, new \App\Application\Vehicle\Command\CreateVehicleHandler($vehicleRepository, $userRepository));
$commandBus->register(\App\Application\Vehicle\Command\UpdateVehicle::class, new \App\Application\Vehicle\Command\UpdateVehicleHandler($vehicleRepository, $userRepository));
$commandBus->register(\App\Application\Vehicle\Command\DeleteVehicle::class, new \App\Application\Vehicle\Command\DeleteVehicleHandler($vehicleRepository, $logbookEntryRepository = new \App\Infrastructure\Persistence\Pdo\MariadbLogbookEntryRepository($pdo, $auditLogger, $auditLogRepository)));
$commandBus->register(\App\Application\Vehicle\Command\SaveVehicleLogbookSettings::class, new \App\Application\Vehicle\Command\SaveVehicleLogbookSettingsHandler($vehicleRepository));
$commandBus->register(\App\Application\Vehicle\Command\SaveVehicleSettings::class, new \App\Application\Vehicle\Command\SaveVehicleSettingsHandler($vehicleSettingsRepository));
$commandBus->register(\App\Application\Vehicle\Command\AssignRentalVehicleLoad::class, new \App\Application\Vehicle\Command\AssignRentalVehicleLoadHandler($rentalIssuedItemRepository, $vehicleRepository, $rentalVehicleLoadRepository));
$commandBus->register(\App\Application\Vehicle\Command\RemoveRentalVehicleLoad::class, new \App\Application\Vehicle\Command\RemoveRentalVehicleLoadHandler($rentalIssuedItemRepository, $rentalVehicleLoadRepository));
$commandBus->register(\App\Application\Vehicle\Command\SetRentalVehicleTow::class, new \App\Application\Vehicle\Command\SetRentalVehicleTowHandler($rentalRepository, $vehicleRepository, $rentalVehicleTowRepository));
$commandBus->register(\App\Application\Vehicle\Command\RemoveRentalVehicleTow::class, new \App\Application\Vehicle\Command\RemoveRentalVehicleTowHandler($rentalVehicleTowRepository));

$commandBus->register(\App\Application\Voucher\Command\CreateVoucher::class, new \App\Application\Voucher\Command\CreateVoucherHandler($voucherRepository, $voucherSettingsRepository, $customerRepository));
$commandBus->register(\App\Application\Voucher\Command\UpdateVoucher::class, new \App\Application\Voucher\Command\UpdateVoucherHandler($voucherRepository, $customerRepository));
$commandBus->register(\App\Application\Voucher\Command\DeleteVoucher::class, new \App\Application\Voucher\Command\DeleteVoucherHandler($voucherRepository, $voucherRedemptionRepository));
$commandBus->register(\App\Application\Voucher\Command\RedeemVoucherForRental::class, new \App\Application\Voucher\Command\RedeemVoucherForRentalHandler($voucherRepository, $voucherRedemptionRepository, $rentalRepository));
$commandBus->register(\App\Application\Voucher\Command\RemoveVoucherRedemption::class, new \App\Application\Voucher\Command\RemoveVoucherRedemptionHandler($voucherRedemptionRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateVoucherSettings::class, new \App\Application\Settings\Command\UpdateVoucherSettingsHandler($voucherSettingsRepository));

$commandBus->register(\App\Application\Rental\Command\CreateRental::class, new CreateRentalHandler($rentalRepository, $customerRepository, $venueRepository, $rentalScheduleRules, $vehicleSettingsRepository));
$commandBus->register(\App\Application\Rental\Command\UpdateRental::class, new UpdateRentalHandler($rentalRepository, $customerRepository, $venueRepository, $rentalScheduleRules));

$commandBus->register(\App\Application\Venue\Command\CreateVenue::class, new CreateVenueHandler($venueRepository, $geocoder));
$commandBus->register(\App\Application\Venue\Command\UpdateVenue::class, new UpdateVenueHandler($venueRepository, $geocoder));
$commandBus->register(\App\Application\Venue\Command\DeleteVenue::class, new DeleteVenueHandler($venueRepository, $venueImageRepository, $fileStorage));
$commandBus->register(\App\Application\Venue\Command\AddVenueImage::class, new \App\Application\Venue\Command\AddVenueImageHandler($venueRepository, $venueImageRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\Venue\Command\UpdateVenueImage::class, new \App\Application\Venue\Command\UpdateVenueImageHandler($venueImageRepository));
$commandBus->register(\App\Application\Venue\Command\DeleteVenueImage::class, new \App\Application\Venue\Command\DeleteVenueImageHandler($venueImageRepository, $fileStorage));
$commandBus->register(\App\Application\Venue\Command\AddVenuePowerConnection::class, new AddVenuePowerConnectionHandler($venuePowerConnectionRepository, $venueRepository));
$commandBus->register(\App\Application\Venue\Command\UpdateVenuePowerConnection::class, new UpdateVenuePowerConnectionHandler($venuePowerConnectionRepository));
$commandBus->register(\App\Application\Venue\Command\DeleteVenuePowerConnection::class, new DeleteVenuePowerConnectionHandler($venuePowerConnectionRepository));
$commandBus->register(\App\Application\Venue\Command\AddVenueStage::class, new AddVenueStageHandler($venueStageRepository, $venueRepository, $venuePowerConnectionRepository));
$commandBus->register(\App\Application\Venue\Command\UpdateVenueStage::class, new UpdateVenueStageHandler($venueStageRepository, $venuePowerConnectionRepository));
$commandBus->register(\App\Application\Venue\Command\DeleteVenueStage::class, new DeleteVenueStageHandler($venueStageRepository));
$commandBus->register(\App\Application\Venue\Command\AddStageRiser::class, new AddStageRiserHandler($venueStageRiserRepository, $venueStageRepository));
$commandBus->register(\App\Application\Venue\Command\UpdateStageRiser::class, new UpdateStageRiserHandler($venueStageRiserRepository, $venueStageRepository));
$commandBus->register(\App\Application\Venue\Command\MoveStageRiser::class, new MoveStageRiserHandler($venueStageRiserRepository, $venueStageRepository));
$commandBus->register(\App\Application\Venue\Command\DeleteStageRiser::class, new DeleteStageRiserHandler($venueStageRiserRepository, $venueStageRepository));
$commandBus->register(\App\Application\Warehouse\Command\CreateWarehouse::class, new CreateWarehouseHandler($warehouseRepository, $geocoder));
$commandBus->register(\App\Application\Warehouse\Command\UpdateWarehouse::class, new UpdateWarehouseHandler($warehouseRepository, $geocoder));
$commandBus->register(\App\Application\Warehouse\Command\DeleteWarehouse::class, new DeleteWarehouseHandler($warehouseRepository));
$commandBus->register(\App\Application\Rental\Command\UpdateRentalLogistics::class, new UpdateRentalLogisticsHandler($rentalRepository, $warehouseRepository, $rentalScheduleRules));
$commandBus->register(\App\Application\Rental\Command\DeleteRental::class, new DeleteRentalHandler($rentalRepository));
$commandBus->register(\App\Application\Rental\Command\AddRentalItem::class, new AddRentalItemHandler($rentalItemRepository, $rentalRepository, $articleRepository, $inventoryNumberRepository, $rentalBundlePlanner));
$commandBus->register(\App\Application\Rental\Command\UpdateRentalItem::class, new UpdateRentalItemHandler($rentalItemRepository, $rentalIssuedItemRepository, $inventoryNumberRepository, $rentalBundlePlanner));
$commandBus->register(\App\Application\Rental\Command\DeleteRentalItem::class, new DeleteRentalItemHandler($rentalItemRepository, $rentalIssuedItemRepository, $rentalBundlePlanner));
$commandBus->register(\App\Application\Rental\Command\RemoveRentalSetBooking::class, new \App\Application\Rental\Command\RemoveRentalSetBookingHandler($rentalSetBookingRepository, $rentalSetPlanner));
$commandBus->register(\App\Application\Rental\Command\RemoveRentalBundle::class, new \App\Application\Rental\Command\RemoveRentalBundleHandler($rentalBundleRepository, $rentalBundlePlanner));
$commandBus->register(\App\Application\Rental\Command\IssueRentalItem::class, new IssueRentalItemHandler($rentalIssuedItemRepository, $rentalItemRepository, $rentalRepository, $inventoryNumberRepository, $articleAccessoryRepository, $articlePreIssueCheckRepository, $saleRepository, $customerRepository, $rentalInspectionGate, $damageIssueGate, $depositIssueGate, $routineMaintenanceIssueGate));
$commandBus->register(\App\Application\Rental\Command\SignRentalTerms::class, new \App\Application\Rental\Command\SignRentalTermsHandler($rentalRepository, $fileStorage, $legalSettingsRepository, $rentalTermsVersioning));
$commandBus->register(\App\Application\Rental\Command\ConfirmCustomerIdChecked::class, new \App\Application\Rental\Command\ConfirmCustomerIdCheckedHandler($customerRepository));

// Route planning (migration 178)
$routingSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingRoutingSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbRoutingSettingsRepository($pdo), $pdo, $auditLogger);
$plannedVehicleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbPlannedVehicleRepository($pdo);
$tourStopLocator = new \App\Application\Routing\TourStopLocator($venueRepository, $geocoder);
$companyLocator = new \App\Application\Routing\CompanyLocator($companySettingsRepository, new \App\Infrastructure\Persistence\Pdo\MariadbCompanyCoordinatesRepository($pdo), $geocoder);
$tourRepository = new \App\Infrastructure\Persistence\Pdo\MariadbTourRepository($pdo);
$routingCommandHandler = new \App\Application\Routing\Command\RoutingCommandHandler($routingSettingsRepository, $rentalRepository, $plannedVehicleRepository, $vehicleRepository, $tourRepository);
foreach (['SaveRoutingSettings', 'SetRouteProfile', 'AddPlannedVehicle', 'RemovePlannedVehicle', 'SetLegBilling', 'SetLegKilometers', 'SetTourTravelCosts'] as $routingCommand) {
    $commandBus->register('App\\Application\\Routing\\Command\\' . $routingCommand, $routingCommandHandler);
}

// Tours (migration 177)
$tourSync = new \App\Application\Tour\TourSync($tourRepository, $rentalRepository, $rentalItemRepository);
$tourCommandHandler = new \App\Application\Tour\Command\TourCommandHandler(
    $tourRepository, $rentalRepository, $tourSync, $venueRepository, $articleRepository, $inventoryNumberRepository,
    $warehouseRepository, $companySettingsRepository, $geocoder, $rentalTechnicianRepository, $userRepository, $commandBus,
    new \App\Application\Tour\MailTourCrewNotifier($mailer, $userRepository),
    null,
    $companyLocator,
    $tourStopLocator,
);
foreach (['MakeTour', 'RevertTour', 'SaveTourStop', 'SaveTourWaypoint', 'DeleteTourStop', 'ApplyTourMaterialChange', 'DeleteTourStopItem', 'ApplyTourCrewChange', 'DeleteTourCrewDeviation', 'CreateTourStopMinuteProgram'] as $tourCommand) {
    $commandBus->register('App\\Application\\Tour\\Command\\' . $tourCommand, $tourCommandHandler);
}

// Recurring events / rental series (migration 176)
$rentalSeriesRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalSeriesRepository($pdo);
$plannedMaterialReadModel = new \App\Infrastructure\Persistence\Pdo\PdoPlannedMaterialReadModel($pdo);
$materialConflictFinder = new \App\Application\RentalSeries\MaterialConflictFinder($plannedMaterialReadModel, $inventoryNumberRepository, $articleRepository, $manufacturerRepository);
$rentalSeriesSupport = new \App\Application\RentalSeries\SeriesSupport($rentalSeriesRepository, $rentalRepository);
$rentalCopier = new \App\Application\RentalSeries\RentalCopier($rentalRepository, $rentalIssuedItemRepository, new \App\Infrastructure\Persistence\Pdo\PdoRentalChildDataCopier($pdo), $rentalTechnicianRepository, $venueRepository, $commandBus, $tourSync);
$occurrenceChecker = new \App\Application\RentalSeries\OccurrenceChecker($materialConflictFinder, $rentalScheduleRules);
$recurrenceCalculator = new \App\Domain\RentalSeries\RecurrenceCalculator();
$commandBus->register(\App\Application\RentalSeries\Command\CreateRentalSeries::class, new \App\Application\RentalSeries\Command\CreateRentalSeriesHandler($rentalSeriesSupport, $rentalSeriesRepository, $rentalRepository, $rentalCopier, $occurrenceChecker));
$commandBus->register(\App\Application\RentalSeries\Command\ExtendRentalSeries::class, new \App\Application\RentalSeries\Command\ExtendRentalSeriesHandler($rentalSeriesSupport, $rentalSeriesRepository, $recurrenceCalculator, $rentalCopier, $occurrenceChecker));
$commandBus->register(\App\Application\RentalSeries\Command\ChangeRentalSeriesRule::class, new \App\Application\RentalSeries\Command\ChangeRentalSeriesRuleHandler($rentalSeriesSupport, $rentalSeriesRepository, $rentalRepository, $recurrenceCalculator, $rentalCopier));
$commandBus->register(\App\Application\RentalSeries\Command\DetachRentalFromSeries::class, new \App\Application\RentalSeries\Command\DetachRentalFromSeriesHandler($rentalSeriesSupport, $rentalRepository, $rentalCopier));
$commandBus->register(\App\Application\RentalSeries\Command\EndRentalSeries::class, new \App\Application\RentalSeries\Command\EndRentalSeriesHandler($rentalSeriesSupport, $rentalSeriesRepository, $rentalRepository, $rentalCopier));
$commandBus->register(\App\Application\RentalSeries\Command\CopyRentalData::class, new \App\Application\RentalSeries\Command\CopyRentalDataHandler($rentalSeriesSupport, $rentalCopier));
$queryBus->register(\App\Application\RentalSeries\Query\PreviewRentalSeries::class, new \App\Application\RentalSeries\Query\PreviewRentalSeriesHandler($rentalSeriesSupport, $recurrenceCalculator, $occurrenceChecker, $plannedMaterialReadModel));
$queryBus->register(\App\Application\RentalSeries\Query\PreviewRentalCopy::class, new \App\Application\RentalSeries\Query\PreviewRentalCopyHandler($rentalSeriesSupport, $rentalCopier, $plannedMaterialReadModel, $articleRepository, $manufacturerRepository, $rentalTechnicianRepository, $userRepository, $warehouseRepository));
$queryBus->register(\App\Application\RentalSeries\Query\GetRentalSeries::class, new \App\Application\RentalSeries\Query\GetRentalSeriesHandler($rentalSeriesSupport, $rentalCopier, $materialConflictFinder, $customerRepository));
$queryBus->register(\App\Application\RentalSeries\Query\GetRentalSeriesContext::class, new \App\Application\RentalSeries\Query\GetRentalSeriesContextHandler($rentalRepository, $rentalSeriesRepository));
$queryBus->register(\App\Application\Tour\Query\GetTourOverview::class, new \App\Application\Tour\Query\GetTourOverviewHandler($rentalRepository, $tourRepository, $tourSync, $materialConflictFinder, $rentalTechnicianRepository, $userRepository, $articleRepository, $manufacturerRepository, $warehouseRepository));
$tourRouteService = new \App\Application\Routing\TourRouteService(
    $rentalRepository, $tourRepository, $venueRepository, $warehouseRepository, $plannedVehicleRepository, $vehicleRepository,
    $routingSettingsRepository, new \App\Infrastructure\Persistence\Pdo\MariadbRouteCacheRepository($pdo), $openRouteServiceClient = new \App\Infrastructure\Routing\OpenRouteServiceClient(),
    $tourStopLocator, $geocoder,
);
$queryBus->register(\App\Application\Routing\Query\GetTourRoute::class, new \App\Application\Routing\Query\GetTourRouteHandler($tourRouteService));
// Driver's logbook (migrations 183/184).
$logbookSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingLogbookSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbLogbookSettingsRepository($pdo), $pdo, $auditLogger);
$logbookLocationResolver = new \App\Application\Logbook\LogbookLocationResolver($warehouseRepository, $venueRepository, $rentalRepository, $tourRepository, $companyLocator, $geocoder, $tourStopLocator);
$logbookDistanceService = new \App\Application\Logbook\LogbookDistanceService($routingSettingsRepository, $openRouteServiceClient);
$logbookExternalEvents = new \App\Application\Logbook\LogbookExternalEvents($rentalRepository, $plannedVehicleRepository, $rentalVehicleLoadRepository);
$logbookThrottle = new \App\Application\Logbook\LogbookThrottle(new \App\Infrastructure\Persistence\Pdo\MariadbLogbookThrottleRepository($pdo));
$commandBus->register(\App\Application\Logbook\Command\SaveLogbookEntry::class, new \App\Application\Logbook\Command\SaveLogbookEntryHandler($logbookEntryRepository, $logbookSettingsRepository, $userRepository, $vehicleRepository, $rentalRepository, $tourRepository, $logbookLocationResolver, $logbookExternalEvents));
$logbookReviewHandler = new \App\Application\Logbook\Command\LogbookReviewHandler($logbookEntryRepository, $userRepository, $vehicleRepository);
$commandBus->register(\App\Application\Logbook\Command\ReportOdometerGap::class, $logbookReviewHandler);
$commandBus->register(\App\Application\Logbook\Command\ReviewLogbookEntry::class, $logbookReviewHandler);
$commandBus->register(\App\Application\Logbook\Command\RegenerateVehicleQrToken::class, new \App\Application\Logbook\Command\RegenerateVehicleQrTokenHandler($vehicleRepository));
$logbookLifecycleHandler = new \App\Application\Logbook\Command\LogbookEntryLifecycleHandler($logbookEntryRepository, $logbookSettingsRepository, $userRepository);
$commandBus->register(\App\Application\Logbook\Command\DeleteLogbookEntry::class, $logbookLifecycleHandler);
$commandBus->register(\App\Application\Logbook\Command\RestoreLogbookEntry::class, $logbookLifecycleHandler);
$commandBus->register(\App\Application\Logbook\Command\SaveLogbookSettings::class, new \App\Application\Logbook\Command\SaveLogbookSettingsHandler($logbookSettingsRepository));
// Planned trips of events that are not tours (migration 186).
$plannedTripService = new \App\Application\PlannedTrip\PlannedTripService(
    new \App\Infrastructure\Persistence\Pdo\MariadbPlannedTripRepository($pdo), $rentalRepository, $logbookLocationResolver, $logbookDistanceService,
    new \App\Application\TravelCost\TravelCostRate($plannedVehicleRepository, $vehicleRepository, $vehicleSettingsRepository),
);
$plannedTripCommandHandler = new \App\Application\PlannedTrip\Command\PlannedTripCommandHandler($plannedTripService);
foreach (['SavePlannedTrip', 'DeletePlannedTrip', 'RestoreDefaultPlannedTrips', 'RecalculatePlannedTrips'] as $plannedTripCommand) {
    $commandBus->register('App\\Application\\PlannedTrip\\Command\\' . $plannedTripCommand, $plannedTripCommandHandler);
}
// Travel costs of tours on documents (migration 182).
$tourTravelCostCalculator = new \App\Application\TravelCost\TourTravelCostCalculator($tourRepository, $plannedVehicleRepository, $vehicleRepository, $vehicleSettingsRepository, $tourRouteService);
$travelCostSectionRepository = new \App\Infrastructure\Persistence\Pdo\MariadbTravelCostSectionRepository($pdo);
$commandBus->register(\App\Application\Sale\Command\SellInventoryNumber::class, new \App\Application\Sale\Command\SellInventoryNumberHandler($inventoryNumberRepository, $articleRepository, $customerRepository, $invoiceRepository, $saleRepository));
$commandBus->register(\App\Application\Sale\Command\SellArticleFromStock::class, new \App\Application\Sale\Command\SellArticleFromStockHandler($articleRepository, $customerRepository, $invoiceRepository, $saleRepository, $saleStockLotRepository, $saleStockConsumptionRepository));
$commandBus->register(\App\Application\Purchase\Command\CreatePurchaseOrder::class, new \App\Application\Purchase\Command\CreatePurchaseOrderHandler($purchaseOrderRepository, $supplierRepository, $articleRepository));
$commandBus->register(\App\Application\Purchase\Command\UpdatePurchaseOrder::class, new \App\Application\Purchase\Command\UpdatePurchaseOrderHandler($purchaseOrderRepository, $supplierRepository, $articleRepository));
$commandBus->register(\App\Application\Purchase\Command\DeletePurchaseOrder::class, new \App\Application\Purchase\Command\DeletePurchaseOrderHandler($purchaseOrderRepository));
$commandBus->register(\App\Application\Purchase\Command\MarkPurchaseOrderOrdered::class, new \App\Application\Purchase\Command\MarkPurchaseOrderOrderedHandler($purchaseOrderRepository));
$commandBus->register(\App\Application\Purchase\Command\MarkPurchaseOrderCancelled::class, new \App\Application\Purchase\Command\MarkPurchaseOrderCancelledHandler($purchaseOrderRepository));
$commandBus->register(\App\Application\Purchase\Command\ReceivePurchaseOrderItem::class, new \App\Application\Purchase\Command\ReceivePurchaseOrderItemHandler($purchaseOrderRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository, $saleStockLotRepository));
$commandBus->register(\App\Application\Rental\Command\UnissueRentalItem::class, new UnissueRentalItemHandler($rentalIssuedItemRepository));
$commandBus->register(\App\Application\Rental\Command\ConfirmRentalItemAccessories::class, new ConfirmRentalItemAccessoriesHandler($rentalItemRepository));
$commandBus->register(\App\Application\Rental\Command\ConfirmRentalItemPreIssueChecks::class, new \App\Application\Rental\Command\ConfirmRentalItemPreIssueChecksHandler($rentalItemRepository));
$commandBus->register(\App\Application\Rental\Command\ReturnRentalItem::class, new ReturnRentalItemHandler($rentalIssuedItemRepository, $rentalRepository, $rmaRepository, $damageRepository, $damageSettingsRepository, $routineMaintenanceService, $accessoryDamages));
// Damages (migration 192)
$commandBus->register(\App\Application\Damage\Command\ReportDamage::class, new \App\Application\Damage\Command\ReportDamageHandler($damageRepository, $damageSettingsRepository, $rentalRepository, $rentalIssuedItemRepository, $inventoryNumberRepository, $totalLossValue));
$commandBus->register(\App\Application\Damage\Command\UpdateDamage::class, new \App\Application\Damage\Command\UpdateDamageHandler($damageRepository));
$commandBus->register(\App\Application\Damage\Command\ChangeDamageStatus::class, new \App\Application\Damage\Command\ChangeDamageStatusHandler($damageRepository, $invoiceRepository, $damageSettingsRepository));
$commandBus->register(\App\Application\Damage\Command\EmailMissingAccessories::class, new \App\Application\Damage\Command\EmailMissingAccessoriesHandler($rentalRepository, $damageRepository, $damageLabels, $mailer, $emailTemplateRenderer));
$commandBus->register(\App\Application\Damage\Command\RecordAccessoryReturn::class, new \App\Application\Damage\Command\RecordAccessoryReturnHandler($damageRepository, $accessoryDamages));
$commandBus->register(\App\Application\Damage\Command\ReleaseDamageBlock::class, new \App\Application\Damage\Command\ReleaseDamageBlockHandler($damageRepository));
$commandBus->register(\App\Application\Damage\Command\CreateRmaForDamage::class, new \App\Application\Damage\Command\CreateRmaForDamageHandler($damageRepository, $rmaRepository));
$commandBus->register(\App\Application\Damage\Command\AttachDamageFile::class, new \App\Application\Damage\Command\AttachDamageFileHandler($damageRepository, $damageFileRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\Damage\Command\DeleteDamageFile::class, new \App\Application\Damage\Command\DeleteDamageFileHandler($damageFileRepository, $fileStorage));
$commandBus->register(\App\Application\Damage\Command\DeleteDamage::class, new \App\Application\Damage\Command\DeleteDamageHandler($damageRepository, $damageFileRepository, $fileStorage));
$commandBus->register(\App\Application\Damage\Command\CreateDamageInvoice::class, new \App\Application\Damage\Command\CreateDamageInvoiceHandler($damageRepository, $rentalRepository, $invoiceRepository, $damageSettingsRepository, $damageLabels));
$retireInventoryNumberHandler = new \App\Application\Damage\Command\RetireInventoryNumberHandler($inventoryNumberRepository, $rentalIssuedItemRepository, $auditLogger);
$unretireInventoryNumberHandler = new \App\Application\Damage\Command\UnretireInventoryNumberHandler($inventoryNumberRepository, $auditLogger);
$commandBus->register(\App\Application\Damage\Command\RetireInventoryNumber::class, $retireInventoryNumberHandler);
$commandBus->register(\App\Application\Damage\Command\UnretireInventoryNumber::class, $unretireInventoryNumberHandler);

// Inventory counts (migration 202)
$inventoryCountRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInventoryCountRepository($pdo);
$inventoryCountReadModel = new \App\Infrastructure\Persistence\Pdo\MariadbInventoryCountReadModel($pdo);
$inventoryCountReconciler = new \App\Application\InventoryCount\InventoryCountReconciler($inventoryCountRepository, $inventoryCountReadModel);
$commandBus->register(\App\Application\InventoryCount\Command\StartInventoryCount::class, new \App\Application\InventoryCount\Command\StartInventoryCountHandler($inventoryCountRepository, $warehouseRepository, $auditLogger));
$commandBus->register(\App\Application\InventoryCount\Command\RecordInventoryScans::class, new \App\Application\InventoryCount\Command\RecordInventoryScansHandler($inventoryCountRepository, $inventoryCountReadModel));
$finishInventoryCountHandler = new \App\Application\InventoryCount\Command\FinishInventoryCountHandler($inventoryCountRepository, $inventoryCountReconciler, $auditLogger);
$commandBus->register(\App\Application\InventoryCount\Command\CloseInventoryCount::class, $finishInventoryCountHandler);
$commandBus->register(\App\Application\InventoryCount\Command\CancelInventoryCount::class, $finishInventoryCountHandler);
$commandBus->register(\App\Application\InventoryCount\Command\ResolveInventoryCountItems::class, new \App\Application\InventoryCount\Command\ResolveInventoryCountItemsHandler($inventoryCountRepository, $inventoryNumberRepository, $retireInventoryNumberHandler, $unretireInventoryNumberHandler, $auditLogger));
$commandBus->register(\App\Application\InventoryCount\Command\UpdateInventoryCountSettings::class, new \App\Application\InventoryCount\Command\UpdateInventoryCountSettingsHandler($inventoryCountRepository));
$inventoryCountQueryHandler = new \App\Application\InventoryCount\Query\InventoryCountQueryHandler($inventoryCountRepository, $inventoryCountReadModel, $inventoryCountReconciler);
foreach ([\App\Application\InventoryCount\Query\ListInventoryCounts::class, \App\Application\InventoryCount\Query\GetInventoryCount::class, \App\Application\InventoryCount\Query\GetInventoryScanSheet::class, \App\Application\InventoryCount\Query\GetNotSeenUnits::class] as $inventoryCountQuery) {
    $queryBus->register($inventoryCountQuery, $inventoryCountQueryHandler);
}
$commandBus->register(\App\Application\Damage\Command\SetArticleReplacementValue::class, new \App\Application\Damage\Command\SetArticleReplacementValueHandler($articleRepository, $replacementValueRepository));
$commandBus->register(\App\Application\Damage\Command\UpdateDamageSettings::class, new \App\Application\Damage\Command\UpdateDamageSettingsHandler($damageSettingsRepository));
$queryBus->register(\App\Application\Damage\Query\ListDamages::class, new \App\Application\Damage\Query\ListDamagesHandler($damageRepository, $damageLabels));
$queryBus->register(\App\Application\Damage\Query\GetDamage::class, new \App\Application\Damage\Query\GetDamageHandler($damageRepository, $damageFileRepository, $damageLabels, $inventoryNumberRepository, $rentalRepository, $rmaRepository, $invoiceRepository, $totalLossValue));
$commandBus->register(\App\Application\Rental\Command\UndoReturnRentalItem::class, new UndoReturnRentalItemHandler($rentalIssuedItemRepository, $routineMaintenanceService, $accessoryDamages));

// Minutenprogramme (Ablaufpläne), siehe App\Domain\MinuteProgram\MinuteProgram.
$commandBus->register(\App\Application\MinuteProgram\Command\CreateMinuteProgram::class, new \App\Application\MinuteProgram\Command\CreateMinuteProgramHandler($minuteProgramRepository, $rentalRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\UpdateMinuteProgram::class, new \App\Application\MinuteProgram\Command\UpdateMinuteProgramHandler($minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\DeleteMinuteProgram::class, new \App\Application\MinuteProgram\Command\DeleteMinuteProgramHandler($minuteProgramRepository, $minuteProgramItemRepository, $minuteProgramShareLinkRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\SetMinuteProgramDelay::class, new \App\Application\MinuteProgram\Command\SetMinuteProgramDelayHandler($minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\StartMinuteProgramItem::class, new \App\Application\MinuteProgram\Command\StartMinuteProgramItemHandler($minuteProgramRepository, $minuteProgramItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\FinishMinuteProgram::class, new \App\Application\MinuteProgram\Command\FinishMinuteProgramHandler($minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\ResetMinuteProgramLive::class, new \App\Application\MinuteProgram\Command\ResetMinuteProgramLiveHandler($minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\AddMinuteProgramItem::class, new \App\Application\MinuteProgram\Command\AddMinuteProgramItemHandler($minuteProgramItemRepository, $minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\UpdateMinuteProgramItem::class, new \App\Application\MinuteProgram\Command\UpdateMinuteProgramItemHandler($minuteProgramItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\DeleteMinuteProgramItem::class, new \App\Application\MinuteProgram\Command\DeleteMinuteProgramItemHandler($minuteProgramItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\MoveMinuteProgramItem::class, new \App\Application\MinuteProgram\Command\MoveMinuteProgramItemHandler($minuteProgramItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\CreateMinuteProgramFromTemplate::class, new \App\Application\MinuteProgram\Command\CreateMinuteProgramFromTemplateHandler($minuteProgramTemplateRepository, $minuteProgramTemplateItemRepository, $minuteProgramRepository, $minuteProgramItemRepository, $rentalRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\CreateMinuteProgramTemplate::class, new \App\Application\MinuteProgram\Command\CreateMinuteProgramTemplateHandler($minuteProgramTemplateRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\CreateMinuteProgramTemplateFromProgram::class, new \App\Application\MinuteProgram\Command\CreateMinuteProgramTemplateFromProgramHandler($minuteProgramRepository, $minuteProgramItemRepository, $minuteProgramTemplateRepository, $minuteProgramTemplateItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\UpdateMinuteProgramTemplate::class, new \App\Application\MinuteProgram\Command\UpdateMinuteProgramTemplateHandler($minuteProgramTemplateRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\DeleteMinuteProgramTemplate::class, new \App\Application\MinuteProgram\Command\DeleteMinuteProgramTemplateHandler($minuteProgramTemplateRepository, $minuteProgramTemplateItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\AddMinuteProgramTemplateItem::class, new \App\Application\MinuteProgram\Command\AddMinuteProgramTemplateItemHandler($minuteProgramTemplateItemRepository, $minuteProgramTemplateRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\UpdateMinuteProgramTemplateItem::class, new \App\Application\MinuteProgram\Command\UpdateMinuteProgramTemplateItemHandler($minuteProgramTemplateItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\DeleteMinuteProgramTemplateItem::class, new \App\Application\MinuteProgram\Command\DeleteMinuteProgramTemplateItemHandler($minuteProgramTemplateItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\MoveMinuteProgramTemplateItem::class, new \App\Application\MinuteProgram\Command\MoveMinuteProgramTemplateItemHandler($minuteProgramTemplateItemRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\CreateMinuteProgramShareLink::class, new \App\Application\MinuteProgram\Command\CreateMinuteProgramShareLinkHandler($minuteProgramShareLinkRepository, $minuteProgramRepository));
$commandBus->register(\App\Application\MinuteProgram\Command\RevokeMinuteProgramShareLink::class, new \App\Application\MinuteProgram\Command\RevokeMinuteProgramShareLinkHandler($minuteProgramShareLinkRepository));

// Hinweisdokumente, siehe App\Domain\NoticeDocument\NoticeDocument.
$commandBus->register(\App\Application\NoticeDocument\Command\UploadNoticeDocument::class, new \App\Application\NoticeDocument\Command\UploadNoticeDocumentHandler($noticeDocumentRepository, $noticeDocumentArticleRepository, $fileStorage));
$commandBus->register(\App\Application\NoticeDocument\Command\RemoveNoticeDocumentFromArticle::class, new \App\Application\NoticeDocument\Command\RemoveNoticeDocumentFromArticleHandler($noticeDocumentRepository, $noticeDocumentArticleRepository));
$commandBus->register(\App\Application\NoticeDocument\Command\UpdateNoticeDocumentAssignment::class, new \App\Application\NoticeDocument\Command\UpdateNoticeDocumentAssignmentHandler($noticeDocumentRepository, $noticeDocumentArticleRepository));
$commandBus->register(\App\Application\NoticeDocument\Command\DeleteNoticeDocument::class, new \App\Application\NoticeDocument\Command\DeleteNoticeDocumentHandler($noticeDocumentRepository, $noticeDocumentArticleRepository, $fileStorage));

$commandBus->register(\App\Application\User\Command\CreateUser::class, new CreateUserHandler($userRepository, $passwordSetupTokenIssuer));
$commandBus->register(\App\Application\User\Command\UpdateUser::class, new UpdateUserHandler($userRepository));
$commandBus->register(\App\Application\User\Command\DeleteUser::class, new DeleteUserHandler($userRepository));
$commandBus->register(\App\Application\User\Command\ChangePassword::class, new ChangePasswordHandler($userRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\User\Command\ChangeOwnPassword::class, new ChangeOwnPasswordHandler($userRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\User\Command\EnableTotp::class, new EnableTotpHandler($userRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\User\Command\EnableEmailOtp::class, new EnableEmailOtpHandler($userRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\User\Command\DisableTwoFactor::class, new DisableTwoFactorHandler($userRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\User\Command\UpdateDefaultPageSize::class, new UpdateDefaultPageSizeHandler($userRepository));
// Anordnung der Startseite je Benutzer und Vorlagen dafür (Migration 147)
$dashboardTemplateRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDashboardTemplateRepository($pdo);
$dashboardLayoutCommandHandler = new \App\Application\Dashboard\DashboardLayoutCommandHandler($userRepository, $dashboardTemplateRepository);
$commandBus->register(\App\Application\Dashboard\UpdateDashboardLayout::class, $dashboardLayoutCommandHandler);
$commandBus->register(\App\Application\Dashboard\ApplyDashboardTemplate::class, $dashboardLayoutCommandHandler);
$commandBus->register(\App\Application\Dashboard\ResetDashboardLayout::class, $dashboardLayoutCommandHandler);
$dashboardTemplateCommandHandler = new \App\Application\Dashboard\DashboardTemplateCommandHandler($dashboardTemplateRepository);
$commandBus->register(\App\Application\Dashboard\SaveDashboardTemplate::class, $dashboardTemplateCommandHandler);
$commandBus->register(\App\Application\Dashboard\DeleteDashboardTemplate::class, $dashboardTemplateCommandHandler);
$dashboardSettingsController = new \App\Infrastructure\Http\Controllers\DashboardSettingsController($commandBus, $dashboardTemplateRepository);
$dashboardTemplateController = new \App\Infrastructure\Http\Controllers\DashboardTemplateController($commandBus, $dashboardTemplateRepository);
$commandBus->register(\App\Application\User\Command\UpdateLocale::class, new UpdateLocaleHandler($userRepository));
$commandBus->register(\App\Application\User\Command\CompleteOnboardingTour::class, new \App\Application\User\Command\CompleteOnboardingTourHandler($userRepository));

$commandBus->register(\App\Application\Auth\Command\AuthenticatePassword::class, new AuthenticatePasswordHandler($userRepository));
// Login through LDAP or OAuth 2.0 / OpenID Connect (migration 171).
$externalLoginSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingExternalLoginSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbExternalLoginSettingsRepository($pdo), $pdo, $auditLogger);
$ldapDirectory = new \App\Infrastructure\Ldap\ExtLdapDirectory();
$oauthClient = new \App\Infrastructure\OAuth\CurlOAuthClient();
$externalUserProvisioner = new \App\Application\Auth\ExternalUserProvisioner($userRepository);
$commandBus->register(\App\Application\Auth\Command\AuthenticateLdap::class, new \App\Application\Auth\Command\AuthenticateLdapHandler($externalLoginSettingsRepository, $ldapDirectory, $externalUserProvisioner));
$commandBus->register(\App\Application\Auth\Command\CompleteOAuthLogin::class, new \App\Application\Auth\Command\CompleteOAuthLoginHandler($externalLoginSettingsRepository, $oauthClient, $externalUserProvisioner));
$commandBus->register(\App\Application\Settings\Command\UpdateExternalLoginSettings::class, new \App\Application\Settings\Command\UpdateExternalLoginSettingsHandler($externalLoginSettingsRepository, $ldapDirectory, $oauthClient));
$commandBus->register(\App\Application\Settings\Command\TestLdapConnection::class, new \App\Application\Settings\Command\TestLdapConnectionHandler($externalLoginSettingsRepository, $ldapDirectory));
$queryBus->register(\App\Application\Settings\Query\GetExternalLoginSettings::class, new \App\Application\Settings\Query\GetExternalLoginSettingsHandler($externalLoginSettingsRepository));
$commandBus->register(\App\Application\Auth\Command\RequestEmailOtp::class, new RequestEmailOtpHandler($userRepository, $loginChallengeRepository, $mailer, $emailTemplateRenderer));
$commandBus->register(\App\Application\Auth\Command\VerifyTwoFactorCode::class, new VerifyTwoFactorCodeHandler($userRepository, $loginChallengeRepository));

$commandBus->register(\App\Application\Auth\Command\BeginPasskeyRegistration::class, new BeginPasskeyRegistrationHandler($userRepository, $webauthnCredentialRepository, $webauthnChallengeRepository, $webAuthnService));
$commandBus->register(\App\Application\Auth\Command\CompletePasskeyRegistration::class, new CompletePasskeyRegistrationHandler($webauthnCredentialRepository, $webauthnChallengeRepository, $webAuthnService));
$commandBus->register(\App\Application\Auth\Command\BeginPasskeyLogin::class, new BeginPasskeyLoginHandler($webauthnChallengeRepository, $webAuthnService));
$commandBus->register(\App\Application\Auth\Command\CompletePasskeyLogin::class, new CompletePasskeyLoginHandler($userRepository, $webauthnCredentialRepository, $webauthnChallengeRepository, $webAuthnService));
$commandBus->register(\App\Application\Auth\Command\DeletePasskey::class, new DeletePasskeyHandler($webauthnCredentialRepository));

$commandBus->register(\App\Application\Auth\Command\RequestPasswordSetup::class, new RequestPasswordSetupHandler($userRepository, $passwordSetupTokenIssuer));
$commandBus->register(\App\Application\Auth\Command\CompletePasswordSetup::class, new CompletePasswordSetupHandler($passwordSetupTokenRepository, $userRepository, $trustedDeviceRepository));

$commandBus->register(\App\Application\Auth\Command\RevokeSession::class, new \App\Application\Auth\Command\RevokeSessionHandler($userSessionRepository));
$commandBus->register(\App\Application\Auth\Command\RevokeOtherSessions::class, new \App\Application\Auth\Command\RevokeOtherSessionsHandler($userSessionRepository));
$commandBus->register(\App\Application\Auth\Command\AdminRevokeSession::class, new \App\Application\Auth\Command\AdminRevokeSessionHandler($userSessionRepository));
$commandBus->register(\App\Application\Auth\Command\AdminRevokeAllSessions::class, new \App\Application\Auth\Command\AdminRevokeAllSessionsHandler($userSessionRepository, $trustedDeviceRepository));
$commandBus->register(\App\Application\Auth\Command\StartImpersonation::class, new \App\Application\Auth\Command\StartImpersonationHandler($userRepository, $impersonationRepository, $auditLogger));
$commandBus->register(\App\Application\Auth\Command\StopImpersonation::class, new \App\Application\Auth\Command\StopImpersonationHandler($impersonationRepository, $auditLogger));

$commandBus->register(\App\Application\Settings\Command\UpdateSmtpSettings::class, new UpdateSmtpSettingsHandler($smtpSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\SendTestMail::class, new SendTestMailHandler($mailer));
$commandBus->register(\App\Application\Settings\Command\UpdatePriceTiers::class, new UpdatePriceTiersHandler($priceTierRepository));
// Dry-Hire (Migration 142)
$dryHireHandler = new \App\Application\DryHire\Command\DryHireHandler($dryHireRepository);
foreach (['SetArticleDryHirePrice', 'SetCustomerDryHire', 'SaveDryHireTiers', 'SetDocumentDryHire'] as $dhCommand) {
    $commandBus->register('App\\Application\\DryHire\\Command\\' . $dhCommand, $dryHireHandler);
}
$commandBus->register(\App\Application\Settings\Command\UpdateCompanySettings::class, new UpdateCompanySettingsHandler($companySettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateLegalSettings::class, new UpdateLegalSettingsHandler($legalSettingsRepository, $rentalTermsVersioning));
$htmlSanitizer = new HtmlSanitizer();
$commandBus->register(\App\Application\CaseItem\Command\UpdateCaseInventoryNotice::class, new \App\Application\CaseItem\Command\UpdateCaseInventoryNoticeHandler($caseInventoryNumberRepository, $htmlSanitizer));
$commandBus->register(\App\Application\ClosingTextTemplate\Command\CreateClosingTextTemplate::class, new \App\Application\ClosingTextTemplate\Command\CreateClosingTextTemplateHandler($closingTextTemplateRepository, $closingTextTemplateFolderRepository, $htmlSanitizer));
$commandBus->register(\App\Application\ClosingTextTemplate\Command\UpdateClosingTextTemplate::class, new \App\Application\ClosingTextTemplate\Command\UpdateClosingTextTemplateHandler($closingTextTemplateRepository, $closingTextTemplateFolderRepository, $htmlSanitizer));
$richTextPdfRenderer = new RichTextPdfRenderer(new HtmlToRichTextParser());
$commandBus->register(\App\Application\Settings\Command\UpdateOfferPdfSettings::class, new UpdateOfferPdfSettingsHandler($offerPdfSettingsRepository, $htmlSanitizer));
$commandBus->register(\App\Application\Mail\Command\SaveEmailTemplate::class, new \App\Application\Mail\Command\SaveEmailTemplateHandler($emailTemplateRepository));
$commandBus->register(\App\Application\Mail\Command\ResetEmailTemplate::class, new \App\Application\Mail\Command\ResetEmailTemplateHandler($emailTemplateRepository));
$commandBus->register(\App\Application\Settings\Command\UploadCompanyLogo::class, new UploadCompanyLogoHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\DeleteCompanyLogo::class, new DeleteCompanyLogoHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\UploadCompanyDarkLogo::class, new UploadCompanyDarkLogoHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\DeleteCompanyDarkLogo::class, new DeleteCompanyDarkLogoHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\UploadCompanyFavicon::class, new \App\Application\Settings\Command\UploadCompanyFaviconHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\DeleteCompanyFavicon::class, new \App\Application\Settings\Command\DeleteCompanyFaviconHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\UploadCompanyBackgroundImage::class, new UploadCompanyBackgroundImageHandler($companySettingsRepository, $fileStorage, $uploadedImageOptimizer));
$commandBus->register(\App\Application\Settings\Command\DeleteCompanyBackgroundImage::class, new DeleteCompanyBackgroundImageHandler($companySettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\UpdateCompanyBackgroundStyle::class, new \App\Application\Settings\Command\UpdateCompanyBackgroundStyleHandler($companySettingsRepository));

$commandBus->register(\App\Application\Printing\Command\CreateLabelPrinter::class, new CreateLabelPrinterHandler($labelPrinterRepository));
$commandBus->register(\App\Application\Printing\Command\UpdateLabelPrinter::class, new UpdateLabelPrinterHandler($labelPrinterRepository));
$commandBus->register(\App\Application\Printing\Command\DeleteLabelPrinter::class, new DeleteLabelPrinterHandler($labelPrinterRepository));
$commandBus->register(\App\Application\Printing\Command\SendTestPrint::class, new SendTestPrintHandler($labelPrinterRepository, $labelPrinterDrivers));
$commandBus->register(\App\Application\Printing\Command\PrintInventoryNumberLabel::class, new PrintInventoryNumberLabelHandler($inventoryNumberRepository, $labelPrinterRepository, $labelPrinterDrivers, $printerTransport));

$commandBus->register(\App\Application\Offer\Command\CreateOffer::class, new CreateOfferHandler($offerRepository, $customerRepository, $venueRepository, $articleRepository, $pricingSettingsRepository, $laborTimeArticleRepository, $inventoryNumberRepository, $saleRepository, $userRepository, $documentNumberSequence, $pdo, $htmlSanitizer, $rentalRepository, $customerContactRepository, $paymentMethodRepository, setPositions: $setPositionValidator, acceptanceSettings: $offerAcceptanceSettingsRepository));
$commandBus->register(\App\Application\Offer\Command\UpdateOffer::class, new UpdateOfferHandler($offerRepository, $customerRepository, $venueRepository, $articleRepository, $pricingSettingsRepository, $laborTimeArticleRepository, $inventoryNumberRepository, $saleRepository, $userRepository, $htmlSanitizer, $rentalRepository, $customerContactRepository, $paymentMethodRepository, setPositions: $setPositionValidator));
$commandBus->register(\App\Application\Offer\Command\MarkOfferSent::class, new MarkOfferSentHandler($offerRepository));
$commandBus->register(\App\Application\Offer\Command\MarkOfferAccepted::class, new MarkOfferAcceptedHandler($offerRepository));
$commandBus->register(\App\Application\Offer\Command\MarkOfferDeclined::class, new MarkOfferDeclinedHandler($offerRepository));
$commandBus->register(\App\Application\Offer\Command\DeleteOffer::class, new DeleteOfferHandler($offerRepository));
$convertOfferToRentalHandler = new ConvertOfferToRentalHandler($offerRepository, $rentalRepository, $rentalItemRepository, $inventoryNumberRepository, $articleRepository, $rentalBundlePlanner, setPlanner: $rentalSetPlanner, articleSets: $articleSetRepository, schedule: $rentalScheduleRules, vehicleSettings: $vehicleSettingsRepository);
$commandBus->register(\App\Application\Offer\Command\ConvertOfferToRental::class, $convertOfferToRentalHandler);
$offerPdfGenerator = new OfferPdfGenerator($fileStorage, $richTextPdfRenderer, $documentFooter, $pdfAmountFormatter, introTexts: $documentIntroTextRenderer, acceptanceQrLink: new \App\Application\Offer\OnlineAcceptance\OfferAcceptanceQrLink($offerAcceptanceSettingsRepository, $offerAcceptanceTokenIssuer, $offerAcceptanceUrlBuilder));
$orderConfirmationRepository = new \App\Infrastructure\Persistence\Audit\AuditingOrderConfirmationRepository(new \App\Infrastructure\Persistence\Pdo\MariadbOrderConfirmationRepository($pdo), $pdo, $auditLogger);
$documentTravelCostService = new \App\Application\TravelCost\DocumentTravelCostService($travelCostSectionRepository, $tourTravelCostCalculator, $offerRepository, $orderConfirmationRepository, $invoiceRepository, $rentalRepository, $plannedTripService, new \App\Application\TravelCost\ActualTravelCostCalculator($logbookEntryRepository, $vehicleRepository, $vehicleSettingsRepository), $vehicleSettingsRepository);
$orderConfirmationPdfGenerator = new OrderConfirmationPdfGenerator($fileStorage, $richTextPdfRenderer, $documentFooter, $pdfAmountFormatter, introTexts: $documentIntroTextRenderer);
$getOfferHandler = new GetOfferHandler($offerRepository, $customerRepository, $articleRepository, $laborTimeArticleRepository, $inventoryNumberRepository, $manufacturerRepository, $userRepository, $customerContactRepository, $paymentMethodRepository, $bundleComponentResolver, $invoiceSettingsRepository, setContents: $setContentsResolver, travelCosts: $travelCostSectionRepository);
$commandBus->register(\App\Application\Offer\Command\EmailOfferPdf::class, new EmailOfferPdfHandler(
    $getOfferHandler,
    $companySettingsRepository,
    $legalSettingsRepository,
    $offerPdfSettingsRepository,
    $pdfDesignSettingsRepository,
    $pdfLayoutSettingsRepository,
    $offerPdfGenerator,
    $mailer,
    $emailTemplateRenderer,
    $documentStoragePusher,
    $offerAcceptanceTokenIssuer,
    $offerAcceptanceUrlBuilder,
    $customerPortalUrls,
));

// --- Auftragsbestätigungen (Order Confirmations) -----------------------
$commandBus->register(\App\Application\OrderConfirmation\Command\CreateOrderConfirmation::class, new \App\Application\OrderConfirmation\Command\CreateOrderConfirmationHandler(
    $orderConfirmationRepository,
    $customerRepository,
    $venueRepository,
    $articleRepository,
    $pricingSettingsRepository,
    $documentNumberSequence,
    $pdo,
    $htmlSanitizer,
    $rentalRepository,
    $customerContactRepository,
    $paymentMethodRepository,
    setPositions: $setPositionValidator,
));
$createOrderConfirmationFromOfferHandler = new \App\Application\OrderConfirmation\Command\CreateOrderConfirmationFromOfferHandler(
    $offerRepository,
    $orderConfirmationRepository,
    $documentNumberSequence,
    $pdo,
    $documentTravelCostService,
);
$commandBus->register(\App\Application\OrderConfirmation\Command\CreateOrderConfirmationFromOffer::class, $createOrderConfirmationFromOfferHandler);
$commandBus->register(\App\Application\OrderConfirmation\Command\UpdateOrderConfirmation::class, new \App\Application\OrderConfirmation\Command\UpdateOrderConfirmationHandler(
    $orderConfirmationRepository,
    $customerRepository,
    $venueRepository,
    $articleRepository,
    $pricingSettingsRepository,
    $htmlSanitizer,
    $rentalRepository,
    $customerContactRepository,
    $paymentMethodRepository,
    setPositions: $setPositionValidator,
));
$commandBus->register(\App\Application\OrderConfirmation\Command\DeleteOrderConfirmation::class, new \App\Application\OrderConfirmation\Command\DeleteOrderConfirmationHandler($orderConfirmationRepository));
$commandBus->register(\App\Application\OrderConfirmation\Command\MarkOrderConfirmationSent::class, new \App\Application\OrderConfirmation\Command\MarkOrderConfirmationSentHandler($orderConfirmationRepository));
$commandBus->register(\App\Application\OrderConfirmation\Command\MarkOrderConfirmationConfirmed::class, new \App\Application\OrderConfirmation\Command\MarkOrderConfirmationConfirmedHandler($orderConfirmationRepository));
$commandBus->register(\App\Application\OrderConfirmation\Command\MarkOrderConfirmationCancelled::class, new \App\Application\OrderConfirmation\Command\MarkOrderConfirmationCancelledHandler($orderConfirmationRepository));
$getOrderConfirmationHandler = new \App\Application\OrderConfirmation\Query\GetOrderConfirmationHandler($orderConfirmationRepository, $customerRepository, $articleRepository, $manufacturerRepository, $customerContactRepository, $paymentMethodRepository, $bundleComponentResolver, $invoiceSettingsRepository, setContents: $setContentsResolver, travelCosts: $travelCostSectionRepository, laborTimeArticles: $laborTimeArticleRepository, users: $userRepository, inventoryNumbers: $inventoryNumberRepository);
$queryBus->register(\App\Application\OrderConfirmation\Query\GetOrderConfirmation::class, $getOrderConfirmationHandler);
$queryBus->register(\App\Application\OrderConfirmation\Query\ListOrderConfirmations::class, new \App\Application\OrderConfirmation\Query\ListOrderConfirmationsHandler($orderConfirmationRepository, $customerRepository));

// --- Customer portal and inquiries (Migration 206) ----------------------
$customerPortalLogin = new \App\Application\CustomerPortal\CustomerPortalLogin(
    $customerPortalAccessRepository,
    $customerPortalSettingsRepository,
    $customerRepository,
    $publicFormThrottle,
    $mailer,
    $emailTemplateRenderer,
    $companySettingsRepository,
    $customerPortalUrls,
);
\App\Infrastructure\Http\CustomerPortalPanels::configure($customerPortalSettingsRepository, $customerPortalAccessRepository, $customerPortalCatalogRepository);
$commandBus->register(\App\Application\Inquiry\SubmitInquiry::class, new \App\Application\Inquiry\SubmitInquiryHandler(
    $inquiryRepository,
    $customerPortalCatalogRepository,
    new \App\Application\Inquiry\InquiryNotifier($offerAcceptanceSettingsRepository, $mailer, $emailTemplateRenderer, $integrationBaseSettingsRepository),
));
$commandBus->register(\App\Application\Inquiry\ChangeInquiryStatus::class, new \App\Application\Inquiry\ChangeInquiryStatusHandler($inquiryRepository));
$commandBus->register(\App\Application\Inquiry\AssignInquiryCustomer::class, new \App\Application\Inquiry\AssignInquiryCustomerHandler($inquiryRepository, $customerRepository, $commandBus));
$commandBus->register(\App\Application\Inquiry\CreateOfferFromInquiry::class, new \App\Application\Inquiry\CreateOfferFromInquiryHandler($inquiryRepository, $articleRepository, $commandBus));

// --- Online offer acceptance (Migration 205) ----------------------------
$offerResponseNotifier = new \App\Application\Offer\OnlineAcceptance\OfferResponseNotifier(
    $getOfferHandler,
    $getOrderConfirmationHandler,
    $offerAcceptanceSettingsRepository,
    $companySettingsRepository,
    $pdfDesignSettingsRepository,
    $pdfLayoutSettingsRepository,
    $orderConfirmationPdfGenerator,
    $mailer,
    $emailTemplateRenderer,
    $integrationBaseSettingsRepository,
    $offerAcceptanceUrlBuilder,
    $customerPortalUrls,
);
$commandBus->register(\App\Application\Offer\OnlineAcceptance\AcceptOfferOnline::class, new \App\Application\Offer\OnlineAcceptance\AcceptOfferOnlineHandler(
    $offerAcceptanceTokenRepository,
    $offerRepository,
    $getOfferHandler,
    $offerCustomerResponseRepository,
    $legalSettingsRepository,
    $rentalTermsVersioning,
    $orderConfirmationRepository,
    $createOrderConfirmationFromOfferHandler,
    $convertOfferToRentalHandler,
    $pdo,
    $offerResponseNotifier,
));
$commandBus->register(\App\Application\Offer\OnlineAcceptance\RespondToOfferOnline::class, new \App\Application\Offer\OnlineAcceptance\RespondToOfferOnlineHandler($offerAcceptanceTokenRepository, $offerRepository, $offerCustomerResponseRepository, $offerResponseNotifier));
$commandBus->register(\App\Application\Offer\OnlineAcceptance\SetOfferOnlineAcceptance::class, new \App\Application\Offer\OnlineAcceptance\SetOfferOnlineAcceptanceHandler($offerRepository));
$commandBus->register(\App\Application\Offer\OnlineAcceptance\UpdateOfferAcceptanceSettings::class, new \App\Application\Offer\OnlineAcceptance\UpdateOfferAcceptanceSettingsHandler($offerAcceptanceSettingsRepository));
$queryBus->register(\App\Application\Offer\OnlineAcceptance\GetOfferAcceptancePage::class, new \App\Application\Offer\OnlineAcceptance\GetOfferAcceptancePageHandler($offerAcceptanceTokenRepository, $getOfferHandler, $offerCustomerResponseRepository, $rentalTermsVersionRepository, $orderConfirmationRepository, $companySettingsRepository));
$queryBus->register(\App\Application\Offer\OnlineAcceptance\GetOfferOnlineAcceptanceStatus::class, new \App\Application\Offer\OnlineAcceptance\GetOfferOnlineAcceptanceStatusHandler($offerRepository, $offerAcceptanceTokenIssuer, $offerAcceptanceUrlBuilder, $offerCustomerResponseRepository, $rentalTermsVersionRepository));

// --- Rechnungen (Invoices) --------------------------------------------
$commandBus->register(\App\Application\Invoice\Command\CreateInvoice::class, new CreateInvoiceHandler($invoiceRepository, $customerRepository, $venueRepository, $articleRepository, $pricingSettingsRepository, $laborTimeArticleRepository, $userRepository, $htmlSanitizer, $rentalRepository, $customerContactRepository, $paymentMethodRepository, $bankAccountRepository, setPositions: $setPositionValidator));
$commandBus->register(\App\Application\Invoice\Command\UpdateInvoice::class, new UpdateInvoiceHandler($invoiceRepository, $customerRepository, $venueRepository, $articleRepository, $pricingSettingsRepository, $laborTimeArticleRepository, $userRepository, $htmlSanitizer, $rentalRepository, $customerContactRepository, $paymentMethodRepository, $bankAccountRepository, setPositions: $setPositionValidator));
$commandBus->register(\App\Application\Invoice\Command\DeleteInvoice::class, new DeleteInvoiceHandler($invoiceRepository));
$commandBus->register(\App\Application\Invoice\Command\MarkInvoiceSent::class, new MarkInvoiceSentHandler($invoiceRepository, $invoiceSettingsRepository, $documentNumberSequence, $pdo, $paymentMethodRepository, $bankAccountRepository));
$commandBus->register(\App\Application\Invoice\Command\MarkInvoicePaid::class, new MarkInvoicePaidHandler($invoiceRepository));
// --- Onlinebanking-Import / Zahlungsabgleich (MT940/CAMT.053) ----------
$commandBus->register(\App\Application\BankImport\Command\ImportBankStatement::class, new ImportBankStatementHandler($invoiceRepository, $bankImportStaging));
$commandBus->register(\App\Application\BankImport\Command\ConfirmBankImport::class, new ConfirmBankImportHandler($invoiceRepository, $bankImportStaging, $accountLedgerRepository, $bankAccountRepository));
$commandBus->register(\App\Application\BankImport\Command\CancelBankImport::class, new CancelBankImportHandler($bankImportStaging));
$commandBus->register(\App\Application\Invoice\Command\MarkInvoiceCancelled::class, new MarkInvoiceCancelledHandler($invoiceRepository));
$commandBus->register(\App\Application\Invoice\Command\CreateInvoiceFromOffer::class, new CreateInvoiceFromOfferHandler($offerRepository, $invoiceRepository, $saleRepository, $saleStockLotRepository, $saleStockConsumptionRepository, $inventoryNumberRepository, $articleRepository, $documentTravelCostService));
$commandBus->register(\App\Application\Invoice\Command\CreateInvoiceFromRental::class, new CreateInvoiceFromRentalHandler($rentalRepository, $rentalItemRepository, $articleRepository, $priceTierRepository, $invoiceRepository, $pricingSettingsRepository, $rentalBundleRepository, $articleBundleComponentRepository, setBookings: $rentalSetBookingRepository, articleSets: $articleSetRepository, dryHire: $dryHireRepository, partnerDiscounts: $partnerRequestRepository, travelCosts: $documentTravelCostService));
$zugferdXmlGenerator = new \App\Infrastructure\EInvoice\ZugferdXmlGenerator();
$invoicePdfGenerator = new InvoicePdfGenerator($fileStorage, $richTextPdfRenderer, $documentFooter, $pdfAmountFormatter, introTexts: $documentIntroTextRenderer, zugferd: $zugferdXmlGenerator);
$xRechnungGenerator = new XRechnungGenerator();
$getInvoiceHandler = new GetInvoiceHandler($invoiceRepository, $customerRepository, $articleRepository, $laborTimeArticleRepository, $manufacturerRepository, $userRepository, $customerContactRepository, $paymentMethodRepository, $bankAccountRepository, $bundleComponentResolver, setContents: $setContentsResolver, travelCosts: $travelCostSectionRepository, depositTransactions: $depositTransactionRepository);
// --- Online payment via PayPal / SumUp (migration 163) -------------------
$onlinePaymentSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingOnlinePaymentSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbOnlinePaymentSettingsRepository($pdo), $pdo, $auditLogger);
$invoicePaymentLinkRepository = new \App\Infrastructure\Persistence\Pdo\MariadbInvoicePaymentLinkRepository($pdo);
$onlinePaymentRepository = new \App\Infrastructure\Persistence\Audit\AuditingOnlinePaymentRepository(new \App\Infrastructure\Persistence\Pdo\MariadbOnlinePaymentRepository($pdo), $pdo, $auditLogger);
$paymentGatewayRegistry = new \App\Application\OnlinePayment\PaymentGatewayRegistry(
    new \App\Infrastructure\Integration\Payment\PayPalGateway(),
    new \App\Infrastructure\Integration\Payment\SumUpGateway(),
);
$payableInvoiceLookup = new \App\Application\OnlinePayment\InvoicePayableInvoiceLookup($getInvoiceHandler, $invoiceSettingsRepository, $invoiceCorrectionRepository);
$invoicePaymentUrlBuilder = new \App\Application\OnlinePayment\InvoicePaymentUrlBuilder($integrationBaseSettingsRepository);
$invoicePaymentLinkProvider = new \App\Application\OnlinePayment\InvoicePaymentLinkProvider($invoicePaymentLinkRepository, $onlinePaymentSettingsRepository, $invoicePaymentUrlBuilder);
$commandBus->register(\App\Application\OnlinePayment\Command\StartInvoiceOnlinePayment::class, new \App\Application\OnlinePayment\Command\StartInvoiceOnlinePaymentHandler($invoicePaymentLinkRepository, $payableInvoiceLookup, $onlinePaymentSettingsRepository, $onlinePaymentRepository, $paymentGatewayRegistry, $invoicePaymentUrlBuilder, $companySettingsRepository));
$commandBus->register(\App\Application\OnlinePayment\Command\ConfirmInvoiceOnlinePayment::class, new \App\Application\OnlinePayment\Command\ConfirmInvoiceOnlinePaymentHandler($onlinePaymentRepository, $onlinePaymentSettingsRepository, $paymentGatewayRegistry, $invoiceRepository));
$commandBus->register(\App\Application\OnlinePayment\Command\CancelInvoiceOnlinePayment::class, new \App\Application\OnlinePayment\Command\CancelInvoiceOnlinePaymentHandler($invoicePaymentLinkRepository, $onlinePaymentRepository));
$commandBus->register(\App\Application\OnlinePayment\Command\UpdateOnlinePaymentSettings::class, new \App\Application\OnlinePayment\Command\UpdateOnlinePaymentSettingsHandler($onlinePaymentSettingsRepository));
$commandBus->register(\App\Application\OnlinePayment\Command\RemoveOnlinePaymentSecret::class, new \App\Application\OnlinePayment\Command\RemoveOnlinePaymentSecretHandler($onlinePaymentSettingsRepository));
// Deposits (migration 194): bookings, offset, online deposits via PayPal (pre-authorization) / SumUp.
$depositGatewayRegistry = new \App\Application\Deposit\DepositPaymentGatewayRegistry(
    new \App\Infrastructure\Integration\Payment\PayPalGateway(),
    new \App\Infrastructure\Integration\Payment\SumUpGateway(),
);
$depositUrlBuilder = new \App\Application\Deposit\DepositUrlBuilder($integrationBaseSettingsRepository);
$commandBus->register(\App\Application\Deposit\Command\SetDepositAmount::class, new \App\Application\Deposit\Command\SetDepositAmountHandler($rentalRepository, $depositRepository, $depositService));
$commandBus->register(\App\Application\Deposit\Command\RecordDepositTransaction::class, new \App\Application\Deposit\Command\RecordDepositTransactionHandler($rentalRepository, $depositService, $depositTransactionRepository));
$commandBus->register(\App\Application\Deposit\Command\ReverseDepositTransaction::class, new \App\Application\Deposit\Command\ReverseDepositTransactionHandler($depositTransactionRepository, $invoiceRepository));
$commandBus->register(\App\Application\Deposit\Command\OffsetDeposit::class, new \App\Application\Deposit\Command\OffsetDepositHandler($rentalRepository, $depositService, $depositTransactionRepository, $depositOnlinePaymentRepository, $invoiceRepository, $payableInvoiceLookup, $onlinePaymentSettingsRepository, $depositGatewayRegistry));
$commandBus->register(\App\Application\Deposit\Command\CreateDepositPaymentLink::class, new \App\Application\Deposit\Command\CreateDepositPaymentLinkHandler($rentalRepository, $depositService, $depositRepository, $onlinePaymentSettingsRepository));
$commandBus->register(\App\Application\Deposit\Command\StartDepositOnlinePayment::class, new \App\Application\Deposit\Command\StartDepositOnlinePaymentHandler($depositRepository, $rentalRepository, $depositService, $onlinePaymentSettingsRepository, $depositOnlinePaymentRepository, $depositGatewayRegistry, $depositUrlBuilder, $companySettingsRepository));
$commandBus->register(\App\Application\Deposit\Command\ConfirmDepositOnlinePayment::class, new \App\Application\Deposit\Command\ConfirmDepositOnlinePaymentHandler($depositOnlinePaymentRepository, $onlinePaymentSettingsRepository, $depositGatewayRegistry, $depositTransactionRepository));
$commandBus->register(\App\Application\Deposit\Command\CancelDepositOnlinePayment::class, new \App\Application\Deposit\Command\CancelDepositOnlinePaymentHandler($depositRepository, $depositOnlinePaymentRepository));
$commandBus->register(\App\Application\Deposit\Command\ReleaseDepositAuthorization::class, new \App\Application\Deposit\Command\ReleaseDepositAuthorizationHandler($depositOnlinePaymentRepository, $depositTransactionRepository, $onlinePaymentSettingsRepository, $depositGatewayRegistry));
$commandBus->register(\App\Application\Deposit\Command\RefundDepositOnlinePayment::class, new \App\Application\Deposit\Command\RefundDepositOnlinePaymentHandler($depositOnlinePaymentRepository, $depositTransactionRepository, $onlinePaymentSettingsRepository, $depositGatewayRegistry));
$commandBus->register(\App\Application\Deposit\Command\UpdateDepositSettings::class, new \App\Application\Deposit\Command\UpdateDepositSettingsHandler($depositSettingsRepository));
$commandBus->register(\App\Application\Deposit\Command\SetArticleDeposit::class, new \App\Application\Deposit\Command\SetArticleDepositHandler($articleDepositRepository));
$commandBus->register(\App\Application\Deposit\Command\SetCustomerDeposit::class, new \App\Application\Deposit\Command\SetCustomerDepositHandler($customerDepositRepository));
$queryBus->register(\App\Application\Deposit\Query\GetDeposit::class, new \App\Application\Deposit\Query\GetDepositHandler($rentalRepository, $depositService, $depositRepository, $invoiceRepository, $payableInvoiceLookup, $depositSettingsRepository, $onlinePaymentSettingsRepository));
$queryBus->register(\App\Application\Deposit\Query\ListDeposits::class, new \App\Application\Deposit\Query\ListDepositsHandler($rentalRepository, $depositRepository, $depositService));
$queryBus->register(\App\Application\OnlinePayment\Query\GetOnlinePaymentSettings::class, new \App\Application\OnlinePayment\Query\GetOnlinePaymentSettingsHandler($onlinePaymentSettingsRepository));
$queryBus->register(\App\Application\OnlinePayment\Query\GetInvoicePaymentPage::class, new \App\Application\OnlinePayment\Query\GetInvoicePaymentPageHandler($invoicePaymentLinkRepository, $payableInvoiceLookup, $onlinePaymentSettingsRepository, $onlinePaymentRepository, $companySettingsRepository));
$queryBus->register(\App\Application\OnlinePayment\Query\GetInvoiceOnlinePayments::class, new \App\Application\OnlinePayment\Query\GetInvoiceOnlinePaymentsHandler($onlinePaymentRepository));

$commandBus->register(\App\Application\Invoice\Command\EmailInvoicePdf::class, new EmailInvoicePdfHandler(
    $getInvoiceHandler,
    $companySettingsRepository,
    $invoiceSettingsRepository,
    $legalSettingsRepository,
    $invoicePdfSettingsRepository,
    $pdfDesignSettingsRepository,
    $pdfLayoutSettingsRepository,
    $invoicePdfGenerator,
    $xRechnungGenerator,
    $mailer,
    $emailTemplateRenderer,
    $documentStoragePusher,
    $invoicePaymentLinkProvider,
    audit: $auditLogger,
    portalUrls: $customerPortalUrls,
));

$commandBus->register(\App\Application\Invoice\Command\SendInvoiceSentViaMessaging::class, new \App\Application\Invoice\Command\SendInvoiceSentViaMessagingHandler(
    $getInvoiceHandler,
    $invoiceSettingsRepository,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
    $auditLogger,
));
$commandBus->register(\App\Application\Invoice\Command\SendInvoiceDueReminderViaMessaging::class, new \App\Application\Invoice\Command\SendInvoiceDueReminderViaMessagingHandler(
    $getInvoiceHandler,
    $invoiceSettingsRepository,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
));
$commandBus->register(\App\Application\Invoice\Command\CreateInvoiceDueReminder::class, new \App\Application\Invoice\Command\CreateInvoiceDueReminderHandler($invoiceDueReminderRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateInvoiceDueReminderSettings::class, new \App\Application\Settings\Command\UpdateInvoiceDueReminderSettingsHandler($invoiceDueReminderSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetInvoiceDueReminderSettings::class, new \App\Application\Settings\Query\GetInvoiceDueReminderSettingsHandler($invoiceDueReminderSettingsRepository));

$commandBus->register(\App\Application\Settings\Command\UpdateInvoiceSettings::class, new UpdateInvoiceSettingsHandler($invoiceSettingsRepository));
\App\Infrastructure\Pdf\TaxNote::useRepository($invoiceSettingsRepository); // Befreiungshinweis auf Dokumenten (Migration 133)
$commandBus->register(\App\Application\Numbering\Command\UpdateDocumentNumberingSettings::class, new \App\Application\Numbering\Command\UpdateDocumentNumberingSettingsHandler($documentNumberingSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePricingSettings::class, new UpdatePricingSettingsHandler($pricingSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePriceRounding::class, new \App\Application\Settings\Command\UpdatePriceRoundingHandler($pricingSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateOverageSettings::class, new \App\Application\Settings\Command\UpdateOverageSettingsHandler($overageSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetOverageSettings::class, new \App\Application\Settings\Query\GetOverageSettingsHandler($overageSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateSecuritySettings::class, new \App\Application\Settings\Command\UpdateSecuritySettingsHandler($securitySettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateConfirmSettings::class, new \App\Application\Settings\Command\UpdateConfirmSettingsHandler($securitySettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetSecuritySettings::class, new \App\Application\Settings\Query\GetSecuritySettingsHandler($securitySettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateInvoicePdfSettings::class, new UpdateInvoicePdfSettingsHandler($invoicePdfSettingsRepository, $htmlSanitizer));
$commandBus->register(\App\Application\Settings\Command\UpdatePdfDesignSettings::class, new \App\Application\Settings\Command\UpdatePdfDesignSettingsHandler($pdfDesignSettingsRepository));

// --- Mahnwesen (Dunning) -----------------------------------------------
$commandBus->register(\App\Application\Dunning\Command\CreateDunningLevel::class, new \App\Application\Dunning\Command\CreateDunningLevelHandler($dunningLevelRepository));
// Bankverbindungen / Zahlungsarten (Migrationen 105/106)
$commandBus->register(\App\Application\Settings\Command\CreateBankAccount::class, new \App\Application\Settings\Command\CreateBankAccountHandler($bankAccountRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateBankAccount::class, new \App\Application\Settings\Command\UpdateBankAccountHandler($bankAccountRepository));
$commandBus->register(\App\Application\Settings\Command\DeleteBankAccount::class, new \App\Application\Settings\Command\DeleteBankAccountHandler($bankAccountRepository));
$commandBus->register(\App\Application\Settings\Command\CreatePaymentMethod::class, new \App\Application\Settings\Command\CreatePaymentMethodHandler($paymentMethodRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePaymentMethod::class, new \App\Application\Settings\Command\UpdatePaymentMethodHandler($paymentMethodRepository));
$commandBus->register(\App\Application\Settings\Command\DeletePaymentMethod::class, new \App\Application\Settings\Command\DeletePaymentMethodHandler($paymentMethodRepository));
$commandBus->register(\App\Application\Dunning\Command\UpdateDunningLevel::class, new \App\Application\Dunning\Command\UpdateDunningLevelHandler($dunningLevelRepository));
$commandBus->register(\App\Application\Dunning\Command\DeleteDunningLevel::class, new \App\Application\Dunning\Command\DeleteDunningLevelHandler($dunningLevelRepository));
$commandBus->register(\App\Application\Dunning\Command\UpdateDunningSettings::class, new \App\Application\Dunning\Command\UpdateDunningSettingsHandler($dunningSettingsRepository));
$commandBus->register(\App\Application\Dunning\Command\CreateDunningNotice::class, new \App\Application\Dunning\Command\CreateDunningNoticeHandler(
    $getInvoiceHandler,
    $invoiceSettingsRepository,
    $dunningLevelRepository,
    $dunningNoticeRepository,
    $documentNumberSequence,
    $pdo,
    corrections: $invoiceCorrectionRepository,
));
$getDunningNoticeHandler = new \App\Application\Dunning\Query\GetDunningNoticeHandler($dunningNoticeRepository, $invoiceRepository, $customerRepository);

// --- Rechnungskorrekturen (Migration 121) ---------------------------------
$invoiceCorrectionLineSource = new \App\Application\InvoiceCorrection\InvoiceCorrectionLineSource($getInvoiceHandler, $invoiceSettingsRepository, $invoiceCorrectionRepository);
$commandBus->register(\App\Application\InvoiceCorrection\Command\CreateInvoiceCorrection::class, new \App\Application\InvoiceCorrection\Command\CreateInvoiceCorrectionHandler($invoiceCorrectionRepository, $invoiceRepository, $invoiceCorrectionLineSource, $invoiceSettingsRepository));
$commandBus->register(\App\Application\InvoiceCorrection\Command\UpdateInvoiceCorrection::class, new \App\Application\InvoiceCorrection\Command\UpdateInvoiceCorrectionHandler($invoiceCorrectionRepository));
$commandBus->register(\App\Application\InvoiceCorrection\Command\DeleteInvoiceCorrection::class, new \App\Application\InvoiceCorrection\Command\DeleteInvoiceCorrectionHandler($invoiceCorrectionRepository));
$commandBus->register(\App\Application\InvoiceCorrection\Command\MarkInvoiceCorrectionSettled::class, new \App\Application\InvoiceCorrection\Command\MarkInvoiceCorrectionSettledHandler($invoiceCorrectionRepository));
$getInvoiceCorrectionHandler = new \App\Application\InvoiceCorrection\Query\GetInvoiceCorrectionHandler($invoiceCorrectionRepository, $invoiceCorrectionLineSource, $invoiceSettingsRepository);
$invoiceCorrectionPdfGenerator = new \App\Infrastructure\Pdf\InvoiceCorrectionPdfGenerator($fileStorage, $documentFooter, $pdfAmountFormatter, $zugferdXmlGenerator);
$invoiceCorrectionDocuments = new \App\Infrastructure\InvoiceCorrection\InvoiceCorrectionDocuments($invoiceCorrectionPdfGenerator, new \App\Infrastructure\EInvoice\XRechnungGenerator(), $companySettingsRepository, $invoiceSettingsRepository);
$commandBus->register(\App\Application\InvoiceCorrection\Command\IssueInvoiceCorrection::class, new \App\Application\InvoiceCorrection\Command\IssueInvoiceCorrectionHandler($invoiceCorrectionRepository, $invoiceRepository, $invoiceCorrectionLineSource, $pdo, $documentNumberSequence, $documentStoragePusher, $getInvoiceCorrectionHandler, $invoiceCorrectionDocuments));
$commandBus->register(\App\Application\InvoiceCorrection\Command\EmailInvoiceCorrection::class, new \App\Application\InvoiceCorrection\Command\EmailInvoiceCorrectionHandler($getInvoiceCorrectionHandler, $invoiceCorrectionDocuments, $mailer, $emailTemplateRenderer, $invoiceCorrectionRepository));
$queryBus->register(\App\Application\InvoiceCorrection\Query\GetInvoiceCorrection::class, $getInvoiceCorrectionHandler);
$queryBus->register(\App\Application\InvoiceCorrection\Query\GetNewInvoiceCorrection::class, $getInvoiceCorrectionHandler);
$queryBus->register(\App\Application\InvoiceCorrection\Query\ListInvoiceCorrections::class, new \App\Application\InvoiceCorrection\Query\ListInvoiceCorrectionsHandler($invoiceCorrectionRepository, $invoiceRepository, $customerRepository));

// --- DATEV-Export für den Steuerberater (Migration 143) --------------------
$datevSettingsRepository = new \App\Infrastructure\Persistence\Audit\AuditingDatevSettingsRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDatevSettingsRepository($pdo), $pdo, $auditLogger);
$datevExportRepository = new \App\Infrastructure\Persistence\Audit\AuditingDatevExportRepository(new \App\Infrastructure\Persistence\Pdo\MariadbDatevExportRepository($pdo), $pdo, $auditLogger);
$datevExportBuilder = new \App\Application\Datev\DatevExportBuilder(
    $datevSettingsRepository,
    $invoiceRepository,
    $getInvoiceHandler,
    $invoiceSettingsRepository,
    $invoiceCorrectionRepository,
    $getInvoiceCorrectionHandler,
    $receiptRepository,
    $supplierRepository,
    new \App\Infrastructure\Datev\DatevDocumentSource(
        $invoicePdfGenerator,
        $invoiceCorrectionDocuments,
        $companySettingsRepository,
        $invoiceSettingsRepository,
        $legalSettingsRepository,
        $invoicePdfSettingsRepository,
        $pdfDesignSettingsRepository,
        $pdfLayoutSettingsRepository,
        $fileStorage,
    ),
);
$queryBus->register(\App\Application\Datev\Query\GetDatevSettings::class, new \App\Application\Datev\Query\GetDatevSettingsHandler($datevSettingsRepository));
$queryBus->register(\App\Application\Datev\Query\ListDatevExports::class, new \App\Application\Datev\Query\ListDatevExportsHandler($datevExportRepository));
$commandBus->register(\App\Application\Datev\Command\UpdateDatevSettings::class, new \App\Application\Datev\Command\UpdateDatevSettingsHandler($datevSettingsRepository));
$commandBus->register(\App\Application\Datev\Command\CreateDatevExport::class, new \App\Application\Datev\Command\CreateDatevExportHandler($datevExportBuilder, $datevSettingsRepository, $datevExportRepository, $mailer, $companySettingsRepository));

$commandBus->register(\App\Application\Dunning\Command\EmailDunningNotice::class, new \App\Application\Dunning\Command\EmailDunningNoticeHandler(
    $getDunningNoticeHandler,
    $companySettingsRepository,
    $pdfLayoutSettingsRepository,
    $dunningPdfGenerator,
    $mailer,
    $emailTemplateRenderer,
    $dunningNoticeRepository,
    $documentStoragePusher,
));
$commandBus->register(\App\Application\Dunning\Command\SendDunningNoticeViaMessaging::class, new \App\Application\Dunning\Command\SendDunningNoticeViaMessagingHandler(
    $getDunningNoticeHandler,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
));

// --- Belege (Receipts) -----------------------------------------------------
$commandBus->register(\App\Application\Receipt\Command\CreateReceipt::class, new CreateReceiptHandler($receiptRepository, $supplierRepository, $fileStorage, $documentStoragePusher));
$commandBus->register(\App\Application\Receipt\Command\UpdateReceipt::class, new UpdateReceiptHandler($receiptRepository, $supplierRepository, $fileStorage));
$commandBus->register(\App\Application\Receipt\Command\DeleteReceipt::class, new DeleteReceiptHandler($receiptRepository, $fileStorage, $inventoryNumberRepository));
$commandBus->register(\App\Application\Receipt\Command\MarkReceiptPaid::class, new MarkReceiptPaidHandler($receiptRepository));
$commandBus->register(\App\Application\Receipt\Command\MarkReceiptOpen::class, new MarkReceiptOpenHandler($receiptRepository));

// --- Beleg-Posteingang (E-Mail-Abruf) --------------------------------------
$commandBus->register(\App\Application\Settings\Command\UpdateMailboxSettings::class, new UpdateMailboxSettingsHandler($mailboxSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\TestMailboxConnection::class, new TestMailboxConnectionHandler($mailboxSettingsRepository));
$commandBus->register(\App\Application\ReceiptInbox\Command\AddAllowedSender::class, new AddAllowedSenderHandler($receiptInboxAllowedSenderRepository));
$commandBus->register(\App\Application\ReceiptInbox\Command\DeleteAllowedSender::class, new DeleteAllowedSenderHandler($receiptInboxAllowedSenderRepository));
$commandBus->register(\App\Application\ReceiptInbox\Command\ImportReceiptEmails::class, new ImportReceiptEmailsHandler(
    $mailboxSettingsRepository,
    $receiptInboxAllowedSenderRepository,
    $receiptInboxMessageRepository,
    $receiptInboxAttachmentRepository,
    $fileStorage,
    $userRepository,
    $mailer,
    $pushSettingsRepository,
    $pushSubscriptionRepository,
));

// --- Browser-Push-Benachrichtigungen (Web Push, zusätzlich zur obigen E-Mail) ---
$commandBus->register(\App\Application\Settings\Command\EnsureVapidKeysGenerated::class, new EnsureVapidKeysGeneratedHandler($pushSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePushSettings::class, new UpdatePushSettingsHandler($pushSettingsRepository));
$commandBus->register(\App\Application\Push\Command\SubscribeToPush::class, new SubscribeToPushHandler($pushSubscriptionRepository));
$commandBus->register(\App\Application\Push\Command\UnsubscribeFromPush::class, new UnsubscribeFromPushHandler($pushSubscriptionRepository));
$commandBus->register(\App\Application\ReceiptInbox\Command\ConvertReceiptInboxAttachmentToReceipt::class, new ConvertReceiptInboxAttachmentToReceiptHandler(
    $receiptInboxAttachmentRepository,
    $receiptRepository,
    $supplierRepository,
    $fileStorage,
    $documentStoragePusher,
));
$commandBus->register(\App\Application\User\Command\UpdateNotifyOnNewReceiptEmail::class, new UpdateNotifyOnNewReceiptEmailHandler($userRepository));
$commandBus->register(\App\Application\User\Command\UpdateConfirmBypass::class, new \App\Application\User\Command\UpdateConfirmBypassHandler($userRepository));

// --- Ziellaufwerke (externe Speicherziele für automatischen Dokument-Push) ---
$commandBus->register(\App\Application\DocumentStorage\Command\CreateStorageTarget::class, new \App\Application\DocumentStorage\Command\CreateStorageTargetHandler($documentStorageTargetRepository));
$commandBus->register(\App\Application\DocumentStorage\Command\UpdateStorageTarget::class, new \App\Application\DocumentStorage\Command\UpdateStorageTargetHandler($documentStorageTargetRepository));
$commandBus->register(\App\Application\DocumentStorage\Command\DeleteStorageTarget::class, new \App\Application\DocumentStorage\Command\DeleteStorageTargetHandler($documentStorageTargetRepository));
$commandBus->register(\App\Application\DocumentStorage\Command\CompleteStorageTargetOAuth::class, new \App\Application\DocumentStorage\Command\CompleteStorageTargetOAuthHandler($documentStorageTargetRepository, $documentStorageOAuthClient));
$commandBus->register(\App\Application\DocumentStorage\Command\DisconnectStorageTargetOAuth::class, new \App\Application\DocumentStorage\Command\DisconnectStorageTargetOAuthHandler($documentStorageTargetRepository));
$commandBus->register(\App\Application\DocumentStorage\Command\TestStorageConnection::class, new \App\Application\DocumentStorage\Command\TestStorageConnectionHandler($documentStorageTargetRepository, $documentStorageClientFactory));
$commandBus->register(\App\Application\DocumentStorage\Command\CreateStorageAssignment::class, new \App\Application\DocumentStorage\Command\CreateStorageAssignmentHandler($documentStorageAssignmentRepository, $documentStorageTargetRepository));
$commandBus->register(\App\Application\DocumentStorage\Command\DeleteStorageAssignment::class, new \App\Application\DocumentStorage\Command\DeleteStorageAssignmentHandler($documentStorageAssignmentRepository));
// Ordner für Veranstaltungen/Kunden samt Freigabe (Migration 148)
$storageFolderPaths = new \App\Application\DocumentStorage\StorageFolderPaths($rentalRepository, $customerRepository);
$storageFolderShareNotifier = new \App\Application\DocumentStorage\EmailStorageFolderShareNotifier($mailer, $emailTemplateRenderer, $messagingSettingsRepository, $messageSender);
$commandBus->register(\App\Application\DocumentStorage\Command\SyncStorageFolder::class, new \App\Application\DocumentStorage\Command\SyncStorageFolderHandler(
    $storageFolderRepository,
    $documentStorageTargetRepository,
    $storageFolderPaths,
    $documentStorageClientFactory,
    $storageFolderShareNotifier,
));
$commandBus->register(\App\Application\DocumentStorage\Command\RenameStorageFolder::class, new \App\Application\DocumentStorage\Command\RenameStorageFolderHandler($storageFolderRepository, $documentStorageTargetRepository, $storageFolderPaths, $documentStorageClientFactory));
$commandBus->register(\App\Application\DocumentStorage\Command\DeleteStorageFolder::class, new \App\Application\DocumentStorage\Command\DeleteStorageFolderHandler($storageFolderRepository, $documentStorageTargetRepository, $documentStorageClientFactory));
\App\Infrastructure\Http\StorageFolderForm::configure($commandBus, $storageFolderRepository, $documentStorageTargetRepository, $storageFolderPaths, $storageFolderShareNotifier);

$commandBus->register(\App\Application\Settings\Command\UpdateIntegrationBaseSettings::class, new \App\Application\Settings\Command\UpdateIntegrationBaseSettingsHandler($integrationBaseSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateGoogleMerchantSettings::class, new \App\Application\Settings\Command\UpdateGoogleMerchantSettingsHandler($googleMerchantSettingsRepository));
$commandBus->register(\App\Application\Image\Command\UpdateImageOptimizationSettings::class, new \App\Application\Image\Command\UpdateImageOptimizationSettingsHandler($imageOptimizationSettingsRepository));
$commandBus->register(\App\Application\Image\Command\OptimizeStoredImages::class, new \App\Application\Image\Command\OptimizeStoredImagesHandler(new \App\Infrastructure\Persistence\Pdo\MariadbStoredImageCatalog($pdo), $optimizedImageRegistry, $imageOptimizationSettingsRepository, $imageOptimizer, $fileStorage, $articleAdImageRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateAiAdImageSettings::class, new \App\Application\Settings\Command\UpdateAiAdImageSettingsHandler($aiAdImageSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UploadGoogleMerchantServiceAccount::class, new \App\Application\Settings\Command\UploadGoogleMerchantServiceAccountHandler($googleMerchantSettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\DeleteGoogleMerchantServiceAccount::class, new \App\Application\Settings\Command\DeleteGoogleMerchantServiceAccountHandler($googleMerchantSettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\UpdateGoogleBusinessClientCredentials::class, new \App\Application\Settings\Command\UpdateGoogleBusinessClientCredentialsHandler($googleBusinessSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\CompleteGoogleBusinessOAuth::class, new \App\Application\Settings\Command\CompleteGoogleBusinessOAuthHandler($googleBusinessSettingsRepository, $googleBusinessApiClient));
$commandBus->register(\App\Application\Settings\Command\DisconnectGoogleBusiness::class, new \App\Application\Settings\Command\DisconnectGoogleBusinessHandler($googleBusinessSettingsRepository));
$commandBus->register(\App\Application\Settings\Command\UpdateWhatsappBusinessSettings::class, new \App\Application\Settings\Command\UpdateWhatsappBusinessSettingsHandler($whatsappBusinessSettingsRepository));

$commandBus->register(\App\Application\Settings\Command\UpdateApiSettings::class, new \App\Application\Settings\Command\UpdateApiSettingsHandler($apiSettingsRepository));
$commandBus->register(\App\Application\Api\Command\CreateApiToken::class, new \App\Application\Api\Command\CreateApiTokenHandler($apiTokenRepository));
$commandBus->register(\App\Application\Api\Command\UpdateApiToken::class, new \App\Application\Api\Command\UpdateApiTokenHandler($apiTokenRepository));
$commandBus->register(\App\Application\Api\Command\SetApiTokenEnabled::class, new \App\Application\Api\Command\SetApiTokenEnabledHandler($apiTokenRepository));
$commandBus->register(\App\Application\Api\Command\DeleteApiToken::class, new \App\Application\Api\Command\DeleteApiTokenHandler($apiTokenRepository));

$commandBus->register(\App\Application\Calendar\Command\CreateCalendar::class, new \App\Application\Calendar\Command\CreateCalendarHandler($calendarRepository));
$commandBus->register(\App\Application\Calendar\Command\UpdateCalendar::class, new \App\Application\Calendar\Command\UpdateCalendarHandler($calendarRepository));
$commandBus->register(\App\Application\Calendar\Command\SetCalendarEnabled::class, new \App\Application\Calendar\Command\SetCalendarEnabledHandler($calendarRepository));
$commandBus->register(\App\Application\Calendar\Command\DeleteCalendar::class, new \App\Application\Calendar\Command\DeleteCalendarHandler($calendarRepository));
$commandBus->register(\App\Application\Calendar\Command\SetCalendarAccess::class, new \App\Application\Calendar\Command\SetCalendarAccessHandler($calendarRepository, $calendarAccessRepository));
$commandBus->register(\App\Application\Calendar\Command\CreateCalDavCredential::class, new \App\Application\Calendar\Command\CreateCalDavCredentialHandler($calDavCredentialRepository));
$commandBus->register(\App\Application\Calendar\Command\DeleteCalDavCredential::class, new \App\Application\Calendar\Command\DeleteCalDavCredentialHandler($calDavCredentialRepository));
$commandBus->register(\App\Application\Settings\Command\UploadCalDavSigningCertificate::class, new \App\Application\Settings\Command\UploadCalDavSigningCertificateHandler($calDavSigningSettingsRepository, $fileStorage));
$commandBus->register(\App\Application\Settings\Command\DeleteCalDavSigningCertificate::class, new \App\Application\Settings\Command\DeleteCalDavSigningCertificateHandler($calDavSigningSettingsRepository, $fileStorage));
$commandBus->register(\App\Application\AddressBook\Command\CreateCardDavCredential::class, new \App\Application\AddressBook\Command\CreateCardDavCredentialHandler($cardDavCredentialRepository));
$commandBus->register(\App\Application\AddressBook\Command\DeleteCardDavCredential::class, new \App\Application\AddressBook\Command\DeleteCardDavCredentialHandler($cardDavCredentialRepository));

// --- Weitere Query-Registrierungen ($queryBus wurde bereits weiter oben, neben
// dem Command-Bus, instanziiert) ---------------------------------------------
$queryBus->register(\App\Application\Category\Query\ListCategories::class, new ListCategoriesHandler($categoryRepository));
$queryBus->register(\App\Application\Category\Query\GetPowerDistributorCategoryId::class, new \App\Application\Category\Query\GetPowerDistributorCategoryIdHandler($categoryRepository));
$queryBus->register(\App\Application\Category\Query\GetCableCategoryId::class, new \App\Application\Category\Query\GetCableCategoryIdHandler($categoryRepository));
$cableQueryHandler = new \App\Application\Cable\Query\CableQueryHandler($cableRepository);
$queryBus->register(\App\Application\Cable\Query\GetCableSettings::class, $cableQueryHandler);
$queryBus->register(\App\Application\Cable\Query\GetArticleCable::class, $cableQueryHandler);
// Digitale Stageboxen (Migration 152)
$queryBus->register(\App\Application\Category\Query\GetDigitalStageboxCategoryId::class, new \App\Application\Category\Query\GetDigitalStageboxCategoryIdHandler($categoryRepository));
$digitalStageboxQueryHandler = new \App\Application\DigitalStagebox\Query\DigitalStageboxQueryHandler($digitalStageboxRepository, $mixingConsoleRepository);
$queryBus->register(\App\Application\DigitalStagebox\Query\GetDigitalStageboxSettings::class, $digitalStageboxQueryHandler);
$queryBus->register(\App\Application\DigitalStagebox\Query\GetArticleDigitalStagebox::class, $digitalStageboxQueryHandler);
// Tonmischpulte (Migration 154)
$queryBus->register(\App\Application\Category\Query\GetMixingConsoleCategoryId::class, new \App\Application\Category\Query\GetMixingConsoleCategoryIdHandler($categoryRepository));
$mixingConsoleQueryHandler = new \App\Application\MixingConsole\Query\MixingConsoleQueryHandler($mixingConsoleRepository, $digitalStageboxRepository);
$queryBus->register(\App\Application\MixingConsole\Query\GetArticleMixingConsole::class, $mixingConsoleQueryHandler);
$queryBus->register(\App\Application\MixingConsole\Query\GetMixingConsoleFormData::class, $mixingConsoleQueryHandler);
$queryBus->register(\App\Application\MixingConsole\Query\GetCompatibleConsoles::class, $mixingConsoleQueryHandler);
$queryBus->register(\App\Application\ClosingTextTemplate\Query\ListClosingTextTemplateFolders::class, new \App\Application\ClosingTextTemplate\Query\ListClosingTextTemplateFoldersHandler($closingTextTemplateFolderRepository));
$queryBus->register(\App\Application\ClosingTextTemplate\Query\ListClosingTextTemplates::class, new \App\Application\ClosingTextTemplate\Query\ListClosingTextTemplatesHandler($closingTextTemplateRepository));
$queryBus->register(\App\Application\Manufacturer\Query\ListManufacturers::class, new ListManufacturersHandler($manufacturerRepository));
$queryBus->register(\App\Application\LaborTime\Query\ListLaborTimeArticles::class, new ListLaborTimeArticlesHandler($laborTimeArticleRepository));

$listArticlesHandler = new ListArticlesHandler($articleRepository, $categoryRepository);
$queryBus->register(\App\Application\Article\Query\ListArticles::class, $listArticlesHandler);
// Zentraler Use Case "Artikelliste mit aufgelöstem Hersteller/Kategorie" —
// genutzt von ArticleController (Frontend) und ArticleApiController (REST-API).
$queryBus->register(\App\Application\Article\Query\ListArticlesForDisplay::class, new \App\Application\Article\Query\ListArticlesForDisplayHandler(
    $listArticlesHandler,
    $manufacturerRepository,
    $categoryRepository,
    $inventoryNumberRepository,
));
$queryBus->register(\App\Application\Article\Query\GetArticle::class, new GetArticleHandler(
    $articleRepository,
    $manufacturerRepository,
    $categoryRepository,
    $inventoryNumberRepository,
    $rmaRepository,
    $articleAccessoryRepository,
    $articlePreIssueCheckRepository,
    $articleAdImageRepository,
    $noticeDocumentArticleRepository,
    $noticeDocumentRepository,
    $articleChannelListingRepository,
    $saleRepository,
    $firmwareVersionRepository,
    $articleBundleComponentRepository,
));
$queryBus->register(\App\Application\Article\Query\GetInventoryNumberContext::class, new GetInventoryNumberContextHandler(
    $inventoryNumberRepository,
    $articleRepository,
    $manufacturerRepository,
    $firmwareVersionRepository,
));
$queryBus->register(\App\Application\Firmware\Query\ListFirmwareUpdatesAvailable::class, new \App\Application\Firmware\Query\ListFirmwareUpdatesAvailableHandler(
    $inventoryNumberRepository,
    $articleRepository,
    $manufacturerRepository,
    $firmwareVersionRepository,
));

$queryBus->register(\App\Application\ElectricalInspection\Query\ListElectricalInspectionsForInventoryNumber::class, new ListElectricalInspectionsForInventoryNumberHandler($electricalInspectionRepository));
$queryBus->register(\App\Application\ElectricalInspection\Query\ListRecentElectricalInspections::class, new \App\Application\ElectricalInspection\Query\ListRecentElectricalInspectionsHandler($electricalInspectionRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository));
$queryBus->register(\App\Application\ElectricalInspection\Query\GetElectricalInspection::class, new GetElectricalInspectionHandler($electricalInspectionRepository));

$queryBus->register(\App\Application\Rma\Query\ListRmasForInventoryNumber::class, new ListRmasForInventoryNumberHandler($rmaRepository, $rmaDocumentRepository, $rmaPackagePhotoRepository, $receiptRepository, $rmaReceiptRepository));
$queryBus->register(\App\Application\Rma\Query\GetRma::class, new GetRmaHandler($rmaRepository, $rmaDocumentRepository, $rmaPackagePhotoRepository, $receiptRepository, $rmaReceiptRepository));
$queryBus->register(\App\Application\Rma\Query\ListRmas::class, new ListRmasHandler(
    $rmaRepository,
    $rmaDocumentRepository,
    $inventoryNumberRepository,
    $articleRepository,
    $manufacturerRepository,
));

$queryBus->register(\App\Application\Customer\Query\ListCustomers::class, new ListCustomersHandler($customerRepository));
$queryBus->register(\App\Application\Customer\Query\GetCustomer::class, new GetCustomerHandler($customerRepository));

// Stromverteiler (Migration 117)
$queryBus->register(\App\Application\PowerDistributor\Query\GetPowerDistributor::class, new \App\Application\PowerDistributor\Query\GetPowerDistributorHandler($powerDistributorRepository));

// Schriftarten (Migration 116)
$pdfFontStorage = new \App\Application\Settings\Command\PdfFontStorage($pdfFontRepository, $fileStorage);
$commandBus->register(\App\Application\Settings\Command\AddGoogleFont::class, new \App\Application\Settings\Command\AddGoogleFontHandler($pdfFontRepository, new \App\Infrastructure\Fonts\GoogleFontsDownloader(), $pdfFontStorage));
$commandBus->register(\App\Application\Settings\Command\UploadPdfFont::class, new \App\Application\Settings\Command\UploadPdfFontHandler($pdfFontStorage));
$commandBus->register(\App\Application\Settings\Command\DeletePdfFont::class, new \App\Application\Settings\Command\DeletePdfFontHandler($pdfFontRepository, $pdfFontStorage));
$commandBus->register(\App\Application\Settings\Command\UpdateUiFontAssignments::class, new \App\Application\Settings\Command\UpdateUiFontAssignmentsHandler($pdfFontRepository));
$commandBus->register(\App\Application\Settings\Command\UpdatePdfFontAssignments::class, new \App\Application\Settings\Command\UpdatePdfFontAssignmentsHandler($pdfFontRepository));
$queryBus->register(\App\Application\Settings\Query\GetPdfFontSettings::class, new \App\Application\Settings\Query\GetPdfFontSettingsHandler($pdfFontRepository));

// Racks (Migration 115)
$rackValidator = new \App\Application\Rack\Command\RackValidator($rackRepository, $manufacturerRepository, $inventoryNumberRepository, $articleRepository);
$rackDetailBuilder = new \App\Application\Rack\Query\RackDetailBuilder($rackRepository, $manufacturerRepository, $inventoryNumberRepository, $articleRepository, $rentalIssuedItemRepository, $rentalRepository, $documentNumberingSettingsRepository);
$commandBus->register(\App\Application\Rack\Command\CreateRack::class, new \App\Application\Rack\Command\CreateRackHandler($rackRepository, $rackValidator));
$commandBus->register(\App\Application\Rack\Command\AddRackExemplar::class, new \App\Application\Rack\Command\AddRackExemplarHandler($rackRepository, $manufacturerRepository, $rackValidator, $pdo, $documentNumberSequence));
$commandBus->register(\App\Application\Rack\Command\UpdateRackExemplar::class, new \App\Application\Rack\Command\UpdateRackExemplarHandler($rackRepository, $rackValidator));
$commandBus->register(\App\Application\Rack\Command\DeleteRackExemplar::class, new \App\Application\Rack\Command\DeleteRackExemplarHandler($rackRepository));
$commandBus->register(\App\Application\Rack\Command\UpdateRack::class, new \App\Application\Rack\Command\UpdateRackHandler($rackRepository, $rackValidator));
$commandBus->register(\App\Application\Rack\Command\DeleteRack::class, new \App\Application\Rack\Command\DeleteRackHandler($rackRepository));
$commandBus->register(\App\Application\Rack\Command\AddRackSlot::class, new \App\Application\Rack\Command\AddRackSlotHandler($rackRepository, $rackValidator));
$commandBus->register(\App\Application\Rack\Command\RemoveRackSlot::class, new \App\Application\Rack\Command\RemoveRackSlotHandler($rackRepository));
$queryBus->register(\App\Application\Rack\Query\ListRacks::class, new \App\Application\Rack\Query\ListRacksHandler($rackRepository, $rackDetailBuilder));
$getRackHandler = new \App\Application\Rack\Query\GetRackHandler($rackRepository, $rackDetailBuilder);
$queryBus->register(\App\Application\Rack\Query\GetRack::class, $getRackHandler);
$queryBus->register(\App\Application\Rack\Query\GetRackByExemplar::class, $getRackHandler);
$queryBus->register(\App\Application\Rack\Query\ListRackDeviceOptions::class, new \App\Application\Rack\Query\ListRackDeviceOptionsHandler($articleRepository, $inventoryNumberRepository, $manufacturerRepository, $rackRepository));

$queryBus->register(\App\Application\CaseItem\Query\ListCaseItems::class, new ListCaseItemsHandler($caseItemRepository));
$queryBus->register(\App\Application\CaseItem\Query\GetCaseItem::class, new GetCaseItemHandler(
    $caseItemRepository,
    $manufacturerRepository,
    $caseInventoryNumberRepository,
    $caseContentItemRepository,
    $articleRepository,
    images: $caseInventoryNumberImageRepository,
    numbering: $documentNumberingSettingsRepository,
));

$queryBus->register(\App\Application\Supplier\Query\ListSuppliers::class, new ListSuppliersHandler($supplierRepository));
$queryBus->register(\App\Application\Supplier\Query\GetSupplier::class, new GetSupplierHandler($supplierRepository));

$queryBus->register(\App\Application\Vehicle\Query\ListVehicles::class, new \App\Application\Vehicle\Query\ListVehiclesHandler($vehicleRepository));
$queryBus->register(\App\Application\Vehicle\Query\GetVehicle::class, new \App\Application\Vehicle\Query\GetVehicleHandler($vehicleRepository));
$queryBus->register(\App\Application\Vehicle\Query\GetRentalLoadingList::class, new \App\Application\Vehicle\Query\GetRentalLoadingListHandler(
    $rentalRepository,
    $rentalIssuedItemRepository,
    $articleRepository,
    $inventoryNumberRepository,
    $vehicleRepository,
    $rentalVehicleLoadRepository,
    $rentalVehicleTowRepository,
    $manufacturerRepository,
));

$queryBus->register(\App\Application\Voucher\Query\ListVouchers::class, new \App\Application\Voucher\Query\ListVouchersHandler($voucherRepository));
$queryBus->register(\App\Application\Voucher\Query\GetVoucher::class, new \App\Application\Voucher\Query\GetVoucherHandler($voucherRepository));
$queryBus->register(\App\Application\Settings\Query\GetVoucherSettings::class, new \App\Application\Settings\Query\GetVoucherSettingsHandler($voucherSettingsRepository));

$queryBus->register(\App\Application\Venue\Query\ListVenues::class, new ListVenuesHandler($venueRepository));
$queryBus->register(\App\Application\Venue\Query\GetVenue::class, new GetVenueHandler($venueRepository));
$queryBus->register(\App\Application\Venue\Query\ListVenuePowerConnections::class, new ListVenuePowerConnectionsHandler($venuePowerConnectionRepository));
$queryBus->register(\App\Application\Venue\Query\ListVenueStages::class, new ListVenueStagesHandler($venueStageRepository));
$queryBus->register(\App\Application\Venue\Query\ListVenueImages::class, new \App\Application\Venue\Query\ListVenueImagesHandler($venueImageRepository));
$queryBus->register(\App\Application\Venue\Query\ListVenueStageRisers::class, new ListVenueStageRisersHandler($venueStageRiserRepository));
$queryBus->register(\App\Application\Venue\Query\GetVenuesNeedDistributorFlags::class, new GetVenuesNeedDistributorFlagsHandler($venuePowerConnectionRepository));
$queryBus->register(\App\Application\Warehouse\Query\ListWarehouses::class, new ListWarehousesHandler($warehouseRepository));
$queryBus->register(\App\Application\Warehouse\Query\GetWarehouse::class, new GetWarehouseHandler($warehouseRepository));

$queryBus->register(\App\Application\Rental\Query\ListRentals::class, new ListRentalsHandler($rentalRepository, $customerRepository, new \App\Infrastructure\Persistence\Pdo\MariadbTourRepository($pdo)));
$getRentalHandler = new GetRentalHandler(
    $rentalRepository,
    $customerRepository,
    $rentalItemRepository,
    $rentalIssuedItemRepository,
    $articleRepository,
    $inventoryNumberRepository,
    $articleAccessoryRepository,
    $articlePreIssueCheckRepository,
    $manufacturerRepository,
);
$queryBus->register(\App\Application\Rental\Query\GetRental::class, $getRentalHandler);

// Versicherungsliste: Zeitwerte je Inventarnummer/Artikel, KI-Schätzung, CSV-/PDF-Export (Migration 144).
$currentValueRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCurrentValueRepository($pdo);
$currentValueEstimator = new \App\Infrastructure\Integration\Insurance\OpenAiCurrentValueEstimator($aiAdImageSettingsRepository);
\App\Infrastructure\Http\CurrentValueLookup::set($currentValueRepository, [$currentValueEstimator, 'isAvailable']);
$rentalInsuranceVehicleRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalInsuranceVehicleRepository($pdo);
$getRentalInsuranceListHandler = new \App\Application\Insurance\Query\GetRentalInsuranceListHandler($getRentalHandler, $categoryRepository, $currentValueRepository, $vehicleRepository, $rentalInsuranceVehicleRepository);
$queryBus->register(\App\Application\Insurance\Query\GetRentalInsuranceList::class, $getRentalInsuranceListHandler);
$insuranceHandler = new \App\Application\Insurance\Command\InsuranceHandler($currentValueRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository, $categoryRepository, $currentValueEstimator, $getRentalInsuranceListHandler);
$rentalInsuranceVehicleHandler = new \App\Application\Insurance\Command\RentalInsuranceVehicleHandler($rentalRepository, $vehicleRepository, $rentalInsuranceVehicleRepository);
$commandBus->register(\App\Application\Insurance\Command\AddRentalInsuranceVehicle::class, $rentalInsuranceVehicleHandler);
$commandBus->register(\App\Application\Insurance\Command\RemoveRentalInsuranceVehicle::class, $rentalInsuranceVehicleHandler);
foreach (['SetArticleFixedCurrentValue', 'SaveInsuranceExportFields', 'EstimateCurrentValue', 'EstimateMissingCurrentValues'] as $insuranceCommand) {
    $commandBus->register('App\\Application\\Insurance\\Command\\' . $insuranceCommand, $insuranceHandler);
}

$queryBus->register(\App\Application\MinuteProgram\Query\GetMinuteProgramDetail::class, new \App\Application\MinuteProgram\Query\GetMinuteProgramDetailHandler($minuteProgramRepository, $minuteProgramDetailBuilder));
$queryBus->register(\App\Application\MinuteProgram\Query\ListMinuteProgramsForRental::class, new \App\Application\MinuteProgram\Query\ListMinuteProgramsForRentalHandler($minuteProgramRepository));
$queryBus->register(\App\Application\MinuteProgram\Query\ListMinuteProgramTemplates::class, new \App\Application\MinuteProgram\Query\ListMinuteProgramTemplatesHandler($minuteProgramTemplateRepository));
$queryBus->register(\App\Application\MinuteProgram\Query\GetMinuteProgramTemplateDetail::class, new \App\Application\MinuteProgram\Query\GetMinuteProgramTemplateDetailHandler($minuteProgramTemplateRepository, $minuteProgramTemplateItemRepository, $minuteProgramTradeResolver));
$queryBus->register(\App\Application\MinuteProgram\Query\ResolveMinuteProgramShareLink::class, new \App\Application\MinuteProgram\Query\ResolveMinuteProgramShareLinkHandler($minuteProgramShareLinkRepository, $minuteProgramRepository, $minuteProgramDetailBuilder));

$getNoticeDocumentsForArticleIdsHandler = new \App\Application\NoticeDocument\Query\GetNoticeDocumentsForArticleIdsHandler($noticeDocumentArticleRepository, $noticeDocumentRepository);
$queryBus->register(\App\Application\NoticeDocument\Query\GetNoticeDocumentsForArticleIds::class, $getNoticeDocumentsForArticleIdsHandler);
$queryBus->register(\App\Application\NoticeDocument\Query\ListNoticeDocuments::class, new \App\Application\NoticeDocument\Query\ListNoticeDocumentsHandler($noticeDocumentRepository));
$queryBus->register(\App\Application\NoticeDocument\Query\GetNoticeDocumentDetail::class, new \App\Application\NoticeDocument\Query\GetNoticeDocumentDetailHandler($noticeDocumentRepository, $noticeDocumentArticleRepository));
$commandBus->register(\App\Application\Rental\Command\SendNoticeDocumentsToCustomer::class, new \App\Application\Rental\Command\SendNoticeDocumentsToCustomerHandler($getRentalHandler, $getNoticeDocumentsForArticleIdsHandler, $fileStorage, $mailer, $rentalBundleRepository));
$queryBus->register(\App\Application\Rental\Query\ListRentalsInRange::class, new ListRentalsInRangeHandler(
    $rentalRepository,
    $customerRepository,
    $rentalItemRepository,
    $rentalIssuedItemRepository,
    $articleRepository,
    $inventoryNumberRepository,
    $manufacturerRepository,
    new \App\Infrastructure\Persistence\Pdo\MariadbTourRepository($pdo),
));
$queryBus->register(\App\Application\Rental\Query\ListRentalHistoryForInventoryNumber::class, new ListRentalHistoryForInventoryNumberHandler(
    $rentalIssuedItemRepository,
    $rentalRepository,
    $customerRepository,
));
$queryBus->register(\App\Application\Rental\Query\ListRentalsForArticle::class, new ListRentalsForArticleHandler(
    $rentalItemRepository,
    $rentalRepository,
    $customerRepository,
    $rentalIssuedItemRepository,
));
// Subrentals (migration 199): commands and queries.
$getSubrentalHandler = new \App\Application\Subrental\Query\GetSubrentalHandler($subrentalRepository, $subrentalIssueRepository, $subrentalReadModel, $receiptRepository);
$commandBus->register(\App\Application\Subrental\Command\CreateSubrental::class, new \App\Application\Subrental\Command\CreateSubrentalHandler(
    $subrentalRepository,
    $supplierRepository,
    $rentalRepository,
    $articleRepository,
    new \App\Infrastructure\Subrental\SequenceSubrentalNumberGenerator($pdo, $documentNumberSequence),
));
$commandBus->register(\App\Application\Subrental\Command\UpdateSubrental::class, new \App\Application\Subrental\Command\UpdateSubrentalHandler($subrentalRepository, $subrentalIssueRepository, $supplierRepository, $rentalRepository, $articleRepository));
$commandBus->register(\App\Application\Subrental\Command\DeleteSubrental::class, new \App\Application\Subrental\Command\DeleteSubrentalHandler($subrentalRepository));
$commandBus->register(\App\Application\Subrental\Command\MarkSubrentalOrdered::class, new \App\Application\Subrental\Command\MarkSubrentalOrderedHandler($subrentalRepository));
$commandBus->register(\App\Application\Subrental\Command\CancelSubrental::class, new \App\Application\Subrental\Command\CancelSubrentalHandler($subrentalRepository, $subrentalIssueRepository));
$commandBus->register(\App\Application\Subrental\Command\ReceiveSubrentalItem::class, new \App\Application\Subrental\Command\ReceiveSubrentalItemHandler($subrentalRepository));
$commandBus->register(\App\Application\Subrental\Command\MarkSubrentalReceived::class, new \App\Application\Subrental\Command\MarkSubrentalReceivedHandler($subrentalRepository));
$commandBus->register(\App\Application\Subrental\Command\ReturnSubrentalItemToSupplier::class, new \App\Application\Subrental\Command\ReturnSubrentalItemToSupplierHandler($subrentalRepository, $subrentalIssueRepository));
$commandBus->register(\App\Application\Subrental\Command\MarkSubrentalReturned::class, new \App\Application\Subrental\Command\MarkSubrentalReturnedHandler($subrentalRepository, $subrentalIssueRepository));
$commandBus->register(\App\Application\Subrental\Command\CompleteSubrental::class, new \App\Application\Subrental\Command\CompleteSubrentalHandler($subrentalRepository));
$commandBus->register(\App\Application\Subrental\Command\LinkSubrentalReceipt::class, new \App\Application\Subrental\Command\LinkSubrentalReceiptHandler($subrentalRepository, $receiptRepository));
$commandBus->register(\App\Application\Subrental\Command\IssueSubrentalMaterial::class, new \App\Application\Subrental\Command\IssueSubrentalMaterialHandler($rentalRepository, $subrentalIssueRepository, $subrentalIssueService));
$commandBus->register(\App\Application\Subrental\Command\ReturnSubrentalMaterial::class, new \App\Application\Subrental\Command\ReturnSubrentalMaterialHandler($rentalRepository, $subrentalIssueRepository, $subrentalIssueService));
$commandBus->register(\App\Application\Subrental\Command\UndoSubrentalIssue::class, new \App\Application\Subrental\Command\UndoSubrentalIssueHandler($subrentalIssueRepository));
$commandBus->register(\App\Application\Subrental\Command\UpdateSubrentalSettings::class, new \App\Application\Subrental\Command\UpdateSubrentalSettingsHandler($subrentalSettingsRepository));
$commandBus->register(\App\Application\Subrental\Command\EmailSubrentalOrder::class, new \App\Application\Subrental\Command\EmailSubrentalOrderHandler($getSubrentalHandler, $customerRepository, $companySettingsRepository, $subrentalOrderPdfGenerator, $mailer));
$queryBus->register(\App\Application\Subrental\Query\ListSubrentals::class, new \App\Application\Subrental\Query\ListSubrentalsHandler($subrentalRepository, $subrentalReadModel));
$queryBus->register(\App\Application\Subrental\Query\GetSubrental::class, $getSubrentalHandler);
$queryBus->register(\App\Application\Subrental\Query\ListSubrentalsForRental::class, new \App\Application\Subrental\Query\ListSubrentalsForRentalHandler($subrentalRepository, $subrentalReadModel));
$queryBus->register(\App\Application\Subrental\Query\ListSubrentalsForSupplier::class, new \App\Application\Subrental\Query\ListSubrentalsForSupplierHandler($subrentalRepository, $subrentalReadModel));
// The calculation of an event (GetRentalCalculation) is registered with the cost sources below (migration 203).
$rentalRevenueReadModel = new \App\Infrastructure\Subrental\PdoRentalRevenueReadModel($pdo, $getInvoiceHandler, $getOfferHandler, $invoiceSettingsRepository, $invoiceCorrectionRepository);
$queryBus->register(\App\Application\Subrental\Query\GetSubrentalReport::class, new \App\Application\Subrental\Query\GetSubrentalReportHandler($subrentalRepository, $subrentalReadModel, $articleRepository, $categoryRepository));
$queryBus->register(\App\Application\Subrental\Query\ListSubrentalReturnsDue::class, new \App\Application\Subrental\Query\ListSubrentalReturnsDueHandler($subrentalRepository, $subrentalSettingsRepository, $subrentalReadModel));
// Used by bin/send-subrental-reminders.php.
$subrentalReminderSender = new \App\Application\Subrental\SubrentalReminderSender(
    $subrentalRepository,
    $subrentalSettingsRepository,
    $supplierRepository,
    $userRepository,
    $mailer,
    $pushSettingsRepository,
    $pushSubscriptionRepository,
    $localInstance,
);

$queryBus->register(\App\Application\Rental\Query\GetArticleAvailability::class, new GetArticleAvailabilityHandler(
    $inventoryNumberRepository,
    $rentalItemRepository,
    $rentalRepository,
    $subrentalCapacity,
));
$queryBus->register(\App\Application\Rental\Query\ListRentalsForVenue::class, new ListRentalsForVenueHandler(
    $rentalRepository,
    $customerRepository,
));

$queryBus->register(\App\Application\Offer\Query\ListOffers::class, new ListOffersHandler($offerRepository, $customerRepository));
$queryBus->register(\App\Application\Offer\Query\GetOffer::class, $getOfferHandler);

$queryBus->register(\App\Application\Purchase\Query\ListPurchaseOrders::class, new \App\Application\Purchase\Query\ListPurchaseOrdersHandler($purchaseOrderRepository, $supplierRepository));
$queryBus->register(\App\Application\Purchase\Query\GetPurchaseOrder::class, new \App\Application\Purchase\Query\GetPurchaseOrderHandler($purchaseOrderRepository, $supplierRepository, $articleRepository, $manufacturerRepository));
$queryBus->register(\App\Application\Sale\Query\ListSales::class, new \App\Application\Sale\Query\ListSalesHandler($saleRepository, $articleRepository, $customerRepository, $manufacturerRepository));

$queryBus->register(\App\Application\Invoice\Query\ListInvoices::class, new ListInvoicesHandler($invoiceRepository, $customerRepository));
$queryBus->register(\App\Application\Invoice\Query\GetInvoice::class, $getInvoiceHandler);
$queryBus->register(\App\Application\Settings\Query\GetInvoiceSettings::class, new GetInvoiceSettingsHandler($invoiceSettingsRepository));
$queryBus->register(\App\Application\Numbering\Query\ListDocumentNumberingSettings::class, new \App\Application\Numbering\Query\ListDocumentNumberingSettingsHandler($documentNumberingSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetPricingSettings::class, new GetPricingSettingsHandler($pricingSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetInvoicePdfSettings::class, new GetInvoicePdfSettingsHandler($invoicePdfSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetPdfDesignSettings::class, new \App\Application\Settings\Query\GetPdfDesignSettingsHandler($pdfDesignSettingsRepository));

$queryBus->register(\App\Application\Dunning\Query\ListDunningLevels::class, new \App\Application\Dunning\Query\ListDunningLevelsHandler($dunningLevelRepository));
$queryBus->register(\App\Application\Settings\Query\ListBankAccounts::class, new \App\Application\Settings\Query\ListBankAccountsHandler($bankAccountRepository));
$queryBus->register(\App\Application\Settings\Query\ListPaymentMethods::class, new \App\Application\Settings\Query\ListPaymentMethodsHandler($paymentMethodRepository));
$queryBus->register(\App\Application\Dunning\Query\GetDunningSettings::class, new \App\Application\Dunning\Query\GetDunningSettingsHandler($dunningSettingsRepository));
$queryBus->register(\App\Application\Dunning\Query\ListDunningNoticesForInvoice::class, new \App\Application\Dunning\Query\ListDunningNoticesForInvoiceHandler($dunningNoticeRepository));
$queryBus->register(\App\Application\Dunning\Query\GetDunningNotice::class, $getDunningNoticeHandler);

$queryBus->register(\App\Application\Receipt\Query\ListReceipts::class, new ListReceiptsHandler($receiptRepository, $supplierRepository));
$queryBus->register(\App\Application\Receipt\Query\GetReceipt::class, new GetReceiptHandler($receiptRepository, $supplierRepository, $inventoryNumberRepository, $articleRepository, $manufacturerRepository));

$queryBus->register(\App\Application\Settings\Query\GetMailboxSettings::class, new GetMailboxSettingsHandler($mailboxSettingsRepository));
$queryBus->register(\App\Application\ReceiptInbox\Query\ListAllowedSenders::class, new ListAllowedSendersHandler($receiptInboxAllowedSenderRepository));
$queryBus->register(\App\Application\ReceiptInbox\Query\ListReceiptInboxMessages::class, new ListReceiptInboxMessagesHandler($receiptInboxMessageRepository, $receiptInboxAttachmentRepository));

$queryBus->register(\App\Application\Settings\Query\GetPushSettings::class, new GetPushSettingsHandler($pushSettingsRepository));
$queryBus->register(\App\Application\Push\Query\ListPushSubscriptionsForUser::class, new ListPushSubscriptionsForUserHandler($pushSubscriptionRepository));

$queryBus->register(\App\Application\User\Query\ListUsers::class, new ListUsersHandler($userRepository));
$queryBus->register(\App\Application\User\Query\GetUser::class, new GetUserHandler($userRepository));

$queryBus->register(\App\Application\Settings\Query\GetSmtpSettings::class, new GetSmtpSettingsHandler($smtpSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetPriceTiers::class, new GetPriceTiersHandler($priceTierRepository));
$queryBus->register(\App\Application\Settings\Query\GetCompanySettings::class, new GetCompanySettingsHandler($companySettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetLegalSettings::class, new GetLegalSettingsHandler($legalSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetOfferPdfSettings::class, new GetOfferPdfSettingsHandler($offerPdfSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetIntegrationBaseSettings::class, new \App\Application\Settings\Query\GetIntegrationBaseSettingsHandler($integrationBaseSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetGoogleMerchantSettings::class, new \App\Application\Settings\Query\GetGoogleMerchantSettingsHandler($googleMerchantSettingsRepository));
$queryBus->register(\App\Application\Image\Query\GetImageOptimizationSettings::class, new \App\Application\Image\Query\GetImageOptimizationSettingsHandler($imageOptimizationSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetAiAdImageSettings::class, new \App\Application\Settings\Query\GetAiAdImageSettingsHandler($aiAdImageSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetGoogleBusinessSettings::class, new \App\Application\Settings\Query\GetGoogleBusinessSettingsHandler($googleBusinessSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetWhatsappBusinessSettings::class, new \App\Application\Settings\Query\GetWhatsappBusinessSettingsHandler($whatsappBusinessSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetApiSettings::class, new \App\Application\Settings\Query\GetApiSettingsHandler($apiSettingsRepository));
$queryBus->register(\App\Application\Api\Query\ListApiTokens::class, new \App\Application\Api\Query\ListApiTokensHandler($apiTokenRepository));

$queryBus->register(\App\Application\Calendar\Query\ListCalendars::class, new \App\Application\Calendar\Query\ListCalendarsHandler($calendarRepository));
$queryBus->register(\App\Application\Calendar\Query\GetCalendar::class, new \App\Application\Calendar\Query\GetCalendarHandler($calendarRepository));
$queryBus->register(\App\Application\Calendar\Query\ListUserIdsForCalendar::class, new \App\Application\Calendar\Query\ListUserIdsForCalendarHandler($calendarAccessRepository));
$queryBus->register(\App\Application\Calendar\Query\ListCalDavCredentialsForUser::class, new \App\Application\Calendar\Query\ListCalDavCredentialsForUserHandler($calDavCredentialRepository));
$queryBus->register(\App\Application\Calendar\Query\ListCalendarsForUser::class, new \App\Application\Calendar\Query\ListCalendarsForUserHandler($calendarRepository, $calendarAccessRepository, $userRepository));
$queryBus->register(\App\Application\Calendar\Query\ListRentalsForCalendar::class, new \App\Application\Calendar\Query\ListRentalsForCalendarHandler($calendarRepository, $rentalRepository, $categoryRepository));
$queryBus->register(\App\Application\Settings\Query\GetCalDavSigningSettings::class, new \App\Application\Settings\Query\GetCalDavSigningSettingsHandler($calDavSigningSettingsRepository));
$queryBus->register(\App\Application\AddressBook\Query\ListCardDavCredentialsForUser::class, new \App\Application\AddressBook\Query\ListCardDavCredentialsForUserHandler($cardDavCredentialRepository));
$incomeExpenseOverviewHandler = new \App\Application\Reporting\Query\GetIncomeExpenseOverviewHandler($invoiceRepository, $receiptRepository, $invoiceSettingsRepository, corrections: $invoiceCorrectionRepository, travelCosts: $travelCostSectionRepository);
$queryBus->register(\App\Application\Reporting\Query\GetIncomeExpenseOverview::class, $incomeExpenseOverviewHandler);
// Dashboard-Statistiken (Chart.js)
$queryBus->register(\App\Application\Statistics\Query\GetStatistic::class, new \App\Application\Statistics\Query\GetStatisticHandler(
    new \App\Infrastructure\Persistence\Pdo\MariadbStatisticsReadModel($pdo),
    $incomeExpenseOverviewHandler,
    $articleRepository,
    $manufacturerRepository,
));
$queryBus->register(\App\Application\Reporting\Query\GetRevenueForecast::class, new \App\Application\Reporting\Query\GetRevenueForecastHandler($offerRepository, $orderConfirmationRepository, $invoiceRepository, $invoiceSettingsRepository, $travelCostSectionRepository));

$queryBus->register(\App\Application\Printing\Query\ListLabelPrinters::class, new ListLabelPrintersHandler($labelPrinterRepository));

$queryBus->register(\App\Application\Auth\Query\ListPasskeysForUser::class, new ListPasskeysForUserHandler($webauthnCredentialRepository));
$queryBus->register(\App\Application\Auth\Query\ListSessionsForUser::class, new \App\Application\Auth\Query\ListSessionsForUserHandler($userSessionRepository));
$queryBus->register(\App\Application\Auth\Query\ListImpersonations::class, new \App\Application\Auth\Query\ListImpersonationsHandler($impersonationRepository, $userRepository));

$queryBus->register(\App\Application\DocumentStorage\Query\ListStorageTargets::class, new \App\Application\DocumentStorage\Query\ListStorageTargetsHandler($documentStorageTargetRepository));
$queryBus->register(\App\Application\DocumentStorage\Query\ListStorageAssignments::class, new \App\Application\DocumentStorage\Query\ListStorageAssignmentsHandler($documentStorageAssignmentRepository));
$queryBus->register(\App\Application\DocumentStorage\Query\ListStorageUploadLog::class, new \App\Application\DocumentStorage\Query\ListStorageUploadLogHandler($documentStorageUploadLogRepository));

// --- Controller --------------------------------------------------------
$dashboardController = new DashboardController($queryBus, $rentalRepository, $invoiceRepository, $customerRepository, $auditLogRepository, $overbookingOverviewService);
// Umsatzziele je Jahr und Abschreibungen (Migration 146)
$revenueGoalRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRevenueGoalRepository($pdo);
$depreciationRepository = new \App\Infrastructure\Persistence\Pdo\MariadbDepreciationRepository($pdo);
$queryBus->register(\App\Application\RevenueGoal\ListRevenueGoals::class, new \App\Application\RevenueGoal\ListRevenueGoalsHandler($revenueGoalRepository));
$revenueGoalCommandHandler = new \App\Application\RevenueGoal\RevenueGoalCommandHandler($revenueGoalRepository);
$commandBus->register(\App\Application\RevenueGoal\SaveRevenueGoals::class, $revenueGoalCommandHandler);
$commandBus->register(\App\Application\RevenueGoal\DeleteRevenueGoal::class, $revenueGoalCommandHandler);
$depreciationQueryHandler = new \App\Application\Depreciation\DepreciationQueryHandler($depreciationRepository, $categoryRepository);
$queryBus->register(\App\Application\Depreciation\GetDepreciationReport::class, $depreciationQueryHandler);
$queryBus->register(\App\Application\Depreciation\GetInventoryNumberDepreciation::class, $depreciationQueryHandler);
$queryBus->register(\App\Application\Depreciation\GetDepreciationSettings::class, $depreciationQueryHandler);
$commandBus->register(\App\Application\Depreciation\UpdateDepreciationSettings::class, new \App\Application\Depreciation\UpdateDepreciationSettingsHandler($depreciationRepository, $categoryRepository));
// Contribution margin per event (migration 203): internal cost rates, work
// times, manual extra costs and the cost sources of the event calculation.
$costingSettingsRepository = new \App\Infrastructure\Persistence\Pdo\MariadbCostingSettingsRepository($pdo);
$userCostRateRepository = new \App\Infrastructure\Persistence\Pdo\MariadbUserCostRateRepository($pdo);
$workTimeEntryRepository = new \App\Infrastructure\Persistence\Pdo\MariadbWorkTimeEntryRepository($pdo);
$rentalExtraCostRepository = new \App\Infrastructure\Persistence\Pdo\MariadbRentalExtraCostRepository($pdo);
$rentalCalculationHandler = new \App\Application\Subrental\Query\GetRentalCalculationHandler(
    $subrentalRepository,
    $subrentalReadModel,
    $rentalRevenueReadModel,
    $rentalRepository,
    [
        new \App\Application\Costing\PersonnelCostSource($rentalTechnicianRepository, $workTimeEntryRepository, $userCostRateRepository, $costingSettingsRepository, $userRepository, $tourRepository),
        new \App\Application\Costing\TravelCostSource(
            $logbookEntryRepository,
            $vehicleRepository,
            $vehicleSettingsRepository,
            new \App\Infrastructure\Persistence\Pdo\MariadbPlannedTripRepository($pdo),
            new \App\Application\TravelCost\TravelCostRate($plannedVehicleRepository, $vehicleRepository, $vehicleSettingsRepository),
            $tourTravelCostCalculator,
        ),
        new \App\Application\Costing\WearCostSource(new \App\Infrastructure\Costing\PdoWearDataReadModel($pdo), $depreciationRepository, $categoryRepository),
        new \App\Application\Costing\DamageCostSource($damageRepository),
        new \App\Application\Costing\ExtraCostSource($rentalExtraCostRepository),
    ],
);
$queryBus->register(\App\Application\Subrental\Query\GetRentalCalculation::class, $rentalCalculationHandler);
$costingCommandHandler = new \App\Application\Costing\Command\CostingCommandHandler(
    $costingSettingsRepository,
    $userCostRateRepository,
    $workTimeEntryRepository,
    $rentalExtraCostRepository,
    $rentalRepository,
    $rentalTechnicianRepository,
    $receiptRepository,
);
foreach (['SaveCostingSettings', 'SaveUserCostRate', 'RecordWorkTime', 'DeleteWorkTime', 'AddRentalExtraCost', 'DeleteRentalExtraCost'] as $costingCommand) {
    $commandBus->register('App\\Application\\Costing\\Command\\' . $costingCommand, $costingCommandHandler);
}
$costingQueryHandler = new \App\Application\Costing\Query\CostingQueryHandler(
    $costingSettingsRepository,
    $userCostRateRepository,
    $workTimeEntryRepository,
    $rentalExtraCostRepository,
    $rentalRepository,
    $rentalTechnicianRepository,
    $userRepository,
    $customerRepository,
    $rentalCalculationHandler,
    $tourRepository,
    $receiptRepository,
    $supplierRepository,
);
foreach (['GetCostingSettings', 'GetUserCostRate', 'GetRentalCostInputs', 'GetContributionMarginOverview'] as $costingQuery) {
    $queryBus->register('App\\Application\\Costing\\Query\\' . $costingQuery, $costingQueryHandler);
}
$queryBus->register(\App\Application\Costing\Query\GetArticleProfitability::class, new \App\Application\Costing\Query\ArticleProfitabilityQueryHandler(
    new \App\Infrastructure\Costing\PdoProfitabilityDataReadModel($pdo),
    $costingSettingsRepository,
));
$articleProfitabilityController = new \App\Infrastructure\Http\Controllers\ArticleProfitabilityController($queryBus);
$costingController = new \App\Infrastructure\Http\Controllers\CostingController($commandBus, $queryBus, $customerRepository, $workTimeEntryRepository, $rentalExtraCostRepository);
$revenueGoalSettingsController = new \App\Infrastructure\Http\Controllers\RevenueGoalSettingsController($commandBus, $queryBus);
$depreciationSettingsController = new \App\Infrastructure\Http\Controllers\DepreciationSettingsController($commandBus, $queryBus, $categoryRepository);
$reportingController = new \App\Infrastructure\Http\Controllers\ReportingController($queryBus);
$statisticsController = new \App\Infrastructure\Http\Controllers\StatisticsController($queryBus);
$categoryController = new CategoryController($commandBus, $queryBus);
$cableSettingsController = new \App\Infrastructure\Http\Controllers\CableSettingsController($commandBus, $queryBus, $inspectionTypeRepository);
$digitalProtocolSettingsController = new \App\Infrastructure\Http\Controllers\DigitalProtocolSettingsController($commandBus, $queryBus);
$networkSettingsController = new \App\Infrastructure\Http\Controllers\NetworkSettingsController($commandBus, $queryBus);
$partnerSettingsController = new \App\Infrastructure\Http\Controllers\PartnerSettingsController($commandBus, $queryBus);
$partnerController = new \App\Infrastructure\Http\Controllers\PartnerController($commandBus, $queryBus);
$federationApiController = new \App\Infrastructure\Http\Controllers\Api\FederationApiController($inboundFederationService);
$companyHolidayController = new \App\Infrastructure\Http\Controllers\CompanyHolidayController($commandBus, $queryBus);
$accountController = new \App\Infrastructure\Http\Controllers\AccountController($commandBus, $queryBus, $bankAccountRepository, $receiptRepository, $invoiceRepository, $supplierRepository);
$closingTextTemplateController = new \App\Infrastructure\Http\Controllers\ClosingTextTemplateController($commandBus, $queryBus);
$manufacturerController = new ManufacturerController($commandBus, $queryBus);
$articleSetController = new \App\Infrastructure\Http\Controllers\ArticleSetController($commandBus, $queryBus);
$documentIntroTextSettingsController = new \App\Infrastructure\Http\Controllers\DocumentIntroTextSettingsController($commandBus, $queryBus);
$laborTimeArticleController = new LaborTimeArticleController($commandBus, $queryBus);
$articleController = new ArticleController($commandBus, $queryBus, $fileStorage, new PriceListPdfGenerator($fileStorage, $pdfAmountFormatter), new PriceListCsvExporter(), $saleStockLotRepository, $customerRepository, $articleBundleComponentRepository, $inspectionTypeRepository, $inspectionAssignmentRepository);
$rmaController = new RmaController($commandBus, $queryBus, $fileStorage, $routineMaintenanceService);
$routineMaintenanceController = new \App\Infrastructure\Http\Controllers\RoutineMaintenanceController($routineMaintenanceService, $routineMaintenanceConfigService, $routineMaintenanceConfigRepository, $routineMaintenanceSettingsRepository, $routineMaintenanceIssueGate, $routineMaintenanceDigestSender, $inventoryNumberRepository, $articleRepository, $rentalRepository, $userRepository);
$inventoryCountController = new \App\Infrastructure\Http\Controllers\InventoryCountController($commandBus, $queryBus, $inventoryCountRepository, new \App\Infrastructure\Csv\InventoryCountCsvExporter());
$damageController = new \App\Infrastructure\Http\Controllers\DamageController($commandBus, $queryBus, $damageRepository, $damageSettingsRepository, $rentalRepository, $rentalIssuedItemRepository, $inventoryNumberRepository, $damageLabels, $fileStorage);
$damageSettingsController = new \App\Infrastructure\Http\Controllers\DamageSettingsController($commandBus, $damageSettingsRepository, $depositSettingsRepository);
$depositController = new \App\Infrastructure\Http\Controllers\DepositController($commandBus, $queryBus, $rentalRepository, $customerRepository, $depositRepository, $depositTransactionRepository, $depositOnlinePaymentRepository, $depositService, $depositUrlBuilder, $companySettingsRepository, new \App\Infrastructure\Pdf\DepositReceiptPdfGenerator());
$depositPaymentController = new \App\Infrastructure\Http\Controllers\DepositPaymentController($commandBus, $depositRepository, $rentalRepository, $customerRepository, $depositService, $onlinePaymentSettingsRepository, $companySettingsRepository);
$firmwareController = new \App\Infrastructure\Http\Controllers\FirmwareController($queryBus);
$inspectionController = new \App\Infrastructure\Http\Controllers\InspectionController($queryBus, $inspectionService, $inspectionStatusService, $inspectionAccess, $inspectionRepository, $inspectionProviderRepository, $inspectionRegulationRepository, $inspectionReleaseRepository, $inventoryNumberRepository, $userRepository, $rentalInspectionGate, $rmaRepository);
$inspectionSettingsController = new \App\Infrastructure\Http\Controllers\InspectionSettingsController($inspectionConfigService, $inspectionTypeRepository, $inspectionRegulationRepository, $inspectionRightRepository, $inspectionProviderRepository, $inspectionSettingsRepository, $userRepository);
$customerController = new CustomerController($commandBus, $queryBus, $customerContactRepository);
$powerDistributorController = new \App\Infrastructure\Http\Controllers\PowerDistributorController();
$pdfFontSettingsController = new \App\Infrastructure\Http\Controllers\PdfFontSettingsController($commandBus, $queryBus, $fileStorage);
$rackController = new \App\Infrastructure\Http\Controllers\RackController($commandBus, $queryBus, new \App\Infrastructure\Pdf\RackLabelPdfGenerator($fileStorage));
$caseController = new CaseController($commandBus, $queryBus, $fileStorage, new \App\Infrastructure\Pdf\CasePackingListPdfGenerator($fileStorage, $richTextPdfRenderer, $articleAccessoryRepository));
$supplierController = new SupplierController($commandBus, $queryBus);
$purchaseOrderController = new \App\Infrastructure\Http\Controllers\PurchaseOrderController($commandBus, $queryBus, $supplierRepository);
$subrentalController = new \App\Infrastructure\Http\Controllers\SubrentalController($commandBus, $queryBus, $supplierRepository, $rentalRepository, $customerRepository, $manufacturerRepository, $categoryRepository, $subrentalSettingsRepository, $subrentalOrderPdfGenerator, $rentalShortageService, $articleRepository, $subrentalRepository);
$overbookingController = new \App\Infrastructure\Http\Controllers\OverbookingController($commandBus, $overbookingOverviewService, $partnerPoolSearch, $articleRepository);
$salesController = new \App\Infrastructure\Http\Controllers\SalesController($queryBus);
$vehicleController = new \App\Infrastructure\Http\Controllers\VehicleController($commandBus, $queryBus, $vehicleSettingsRepository, $userRepository);
$vehicleSettingsController = new \App\Infrastructure\Http\Controllers\VehicleSettingsController($commandBus, $vehicleSettingsRepository);
$venueController = new VenueController($commandBus, $queryBus, $fileStorage);
$warehouseController = new WarehouseController($commandBus, $queryBus);
$packingListPdfGenerator = new PackingListPdfGenerator($fileStorage);
$commandBus->register(\App\Application\Rental\Command\EmailPackingListPdf::class, new EmailPackingListPdfHandler(
    $getRentalHandler,
    $companySettingsRepository,
    $pdfLayoutSettingsRepository,
    $packingListPdfGenerator,
    $mailer,
    $emailTemplateRenderer,
    $documentStoragePusher,
));

// --- Abhol-/Rückgabe-Erinnerungen (siehe bin/send-rental-reminders.php) -
$commandBus->register(\App\Application\Rental\Command\CreateRentalReminder::class, new \App\Application\Rental\Command\CreateRentalReminderHandler($rentalReminderRepository));
$commandBus->register(\App\Application\Rental\Command\EmailRentalPickupReminder::class, new \App\Application\Rental\Command\EmailRentalPickupReminderHandler(
    $getRentalHandler,
    $warehouseRepository,
    $mailer,
    $emailTemplateRenderer,
));
$commandBus->register(\App\Application\Rental\Command\EmailRentalReturnReminder::class, new \App\Application\Rental\Command\EmailRentalReturnReminderHandler(
    $getRentalHandler,
    $warehouseRepository,
    $mailer,
    $emailTemplateRenderer,
));
$commandBus->register(\App\Application\Settings\Command\UpdateRentalReminderSettings::class, new \App\Application\Settings\Command\UpdateRentalReminderSettingsHandler($rentalReminderSettingsRepository));
$queryBus->register(\App\Application\Settings\Query\GetRentalReminderSettings::class, new \App\Application\Settings\Query\GetRentalReminderSettingsHandler($rentalReminderSettingsRepository));
$commandBus->register(\App\Application\Rental\Command\SendRentalReminderViaMessaging::class, new \App\Application\Rental\Command\SendRentalReminderViaMessagingHandler(
    $getRentalHandler,
    $warehouseRepository,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
));

// --- Messenger-Benachrichtigungen (WhatsApp Business/Telegram/Signal, siehe App\Domain\Messaging) -
$commandBus->register(\App\Application\Messaging\Command\UpdateMessagingSettings::class, new \App\Application\Messaging\Command\UpdateMessagingSettingsHandler($messagingSettingsRepository));
$queryBus->register(\App\Application\Messaging\Query\GetMessagingSettings::class, new \App\Application\Messaging\Query\GetMessagingSettingsHandler($messagingSettingsRepository));
$commandBus->register(\App\Application\Messaging\Command\TestMessagingConnection::class, new \App\Application\Messaging\Command\TestMessagingConnectionHandler($messageSender));
$queryBus->register(\App\Application\Messaging\Query\ListMessageTemplates::class, new \App\Application\Messaging\Query\ListMessageTemplatesHandler($messageTemplateRepository));
$queryBus->register(\App\Application\Messaging\Query\GetMessageTemplate::class, new \App\Application\Messaging\Query\GetMessageTemplateHandler($messageTemplateRepository));
$commandBus->register(\App\Application\Messaging\Command\SaveMessageTemplate::class, new \App\Application\Messaging\Command\SaveMessageTemplateHandler($messageTemplateRepository));
$commandBus->register(\App\Application\Messaging\Command\ResetMessageTemplate::class, new \App\Application\Messaging\Command\ResetMessageTemplateHandler($messageTemplateRepository));
$commandBus->register(\App\Application\Messaging\Command\SendAdHocMessageToCustomer::class, new \App\Application\Messaging\Command\SendAdHocMessageToCustomerHandler(
    $customerRepository,
    $messagingSettingsRepository,
    $messagingTemplateRenderer,
    $messageSender,
));

// --- Kunden-Checkliste (siehe App\Domain\Rental\RentalCustomerChecklistToken) -
$commandBus->register(\App\Application\Rental\Command\IssueRentalCustomerChecklistToken::class, new \App\Application\Rental\Command\IssueRentalCustomerChecklistTokenHandler($rentalRepository, $rentalCustomerChecklistTokenIssuer));
$commandBus->register(\App\Application\Rental\Command\ConfirmRentalItemByCustomer::class, new \App\Application\Rental\Command\ConfirmRentalItemByCustomerHandler($rentalCustomerChecklistTokenRepository, $rentalIssuedItemRepository));
$commandBus->register(\App\Application\Rental\Command\EmailRentalCustomerChecklist::class, new \App\Application\Rental\Command\EmailRentalCustomerChecklistHandler(
    $getRentalHandler,
    $rentalCustomerChecklistTokenIssuer,
    $rentalCustomerChecklistUrlBuilder,
    $mailer,
    $emailTemplateRenderer,
));
$queryBus->register(\App\Application\Rental\Query\GetRentalCustomerChecklist::class, new \App\Application\Rental\Query\GetRentalCustomerChecklistHandler(
    $rentalCustomerChecklistTokenRepository,
    $rentalRepository,
    $customerRepository,
    $rentalIssuedItemRepository,
    $articleRepository,
    $inventoryNumberRepository,
    $manufacturerRepository,
));
$customerChecklistController = new \App\Infrastructure\Http\Controllers\CustomerChecklistController($queryBus, $commandBus);
$offerAcceptanceController = new \App\Infrastructure\Http\Controllers\OfferAcceptanceController($queryBus, $commandBus, $offerPdfGenerator, $orderConfirmationPdfGenerator, $customerPortalLogin);
$offerOnlineAcceptanceController = new \App\Infrastructure\Http\Controllers\OfferOnlineAcceptanceController($commandBus, $offerRepository, $offerAcceptanceTokenIssuer, $offerAcceptanceSettingsRepository);

// --- Backup-Export/-Import -----------------------------------------------
$commandBus->register(\App\Application\Backup\Command\ExportBackup::class, new \App\Application\Backup\Command\ExportBackupHandler($backupArchiveBuilder));
// --- Audit log (Änderungsprotokoll, migration 195) -------------------------
$auditLogExporter = new \App\Infrastructure\Audit\AuditLogExporter($auditLogRepository);
$auditChainVerifier = new \App\Application\Audit\AuditChainVerifier($auditLogRepository);
// Daily job: bin/audit-log.php (seal, purge after 10 years, verify, notify).
$auditMaintenance = new \App\Application\Audit\AuditMaintenance(new \App\Application\Audit\AuditPurger($auditLogRepository), $auditChainVerifier, $userRepository, $mailer);
$commandBus->register(\App\Application\Audit\Command\VerifyAuditLog::class, new \App\Application\Audit\Command\VerifyAuditLogHandler($auditChainVerifier));
$commandBus->register(\App\Application\Audit\Command\ExportAuditLog::class, new \App\Application\Audit\Command\ExportAuditLogHandler($auditLogExporter, $auditLogger, $companySettingsRepository, $backupTempDirectory));
$queryBus->register(\App\Application\Audit\Query\GetAuditHistory::class, new \App\Application\Audit\Query\GetAuditHistoryHandler($auditLogRepository));
\App\Infrastructure\Http\AuditHistoryLoader::use(static fn (string $type, string $id): array => $queryBus->ask(new \App\Application\Audit\Query\GetAuditHistory($type, $id)));
$queryBus->register(\App\Application\Audit\Query\ListAuditLog::class, new \App\Application\Audit\Query\ListAuditLogHandler($auditLogRepository));
$auditLogController = new \App\Infrastructure\Http\Controllers\AuditLogController($queryBus, $commandBus);

$commandBus->register(\App\Application\Backup\Command\ImportBackup::class, new \App\Application\Backup\Command\ImportBackupHandler(
    $backupArchiveImporter,
    $auditLogExporter,
    $auditLogger,
    // Archive of the current audit log before a restore; not under storage/uploads, which the import replaces.
    __DIR__ . '/../storage/audit-log-archive',
));
$commandBus->register(\App\Application\Backup\Command\UpdateBackupSettings::class, new \App\Application\Backup\Command\UpdateBackupSettingsHandler($backupSettingsRepository, $documentStorageTargetRepository));
$commandBus->register(\App\Application\Backup\Command\RunAutomaticBackup::class, new \App\Application\Backup\Command\RunAutomaticBackupHandler($backupSettingsRepository, $documentStorageTargetRepository, $documentStorageClientFactory, $backupArchiveBuilder, $backupRunRepository));
$queryBus->register(\App\Application\Backup\Query\GetBackupSettings::class, new \App\Application\Backup\Query\GetBackupSettingsHandler($backupSettingsRepository));
$queryBus->register(\App\Application\Backup\Query\ListBackupRuns::class, new \App\Application\Backup\Query\ListBackupRunsHandler($backupRunRepository));
// Global search (Ctrl+K), see GlobalSearchController.
$queryBus->register(\App\Application\Search\Query\GlobalSearch::class, new \App\Application\Search\Query\GlobalSearchHandler(
    new \App\Infrastructure\Persistence\Pdo\MariadbGlobalSearchReadModel($pdo)
));
$backupSettingsController = new \App\Infrastructure\Http\Controllers\BackupSettingsController($commandBus, $backupTempDirectory, $queryBus);
$cronJobSettingsController = new \App\Infrastructure\Http\Controllers\CronJobSettingsController($queryBus);

$rentalController = new RentalController($commandBus, $queryBus, $inventoryNumberRepository, $rentalIssuedItemRepository, $venueRepository, $warehouseRepository, $packingListPdfGenerator, $rentalCustomerChecklistTokenRepository, $rentalCustomerChecklistUrlBuilder, $voucherRedemptionRepository, $legalSettingsRepository, $rentalRepository, $rentalBundleRepository, $bundleComponentResolver, $rentalBundlePlanner, setBookings: $rentalSetBookingRepository, racks: $rackRepository, powerDistributors: $powerDistributorRepository, venuePowerConnections: $venuePowerConnectionRepository, schedule: $rentalScheduleRules, rentalTechnicians: $rentalTechnicianRepository, plannedTrips: $plannedTripService, logbookEntries: $logbookEntryRepository, inspectionGate: $rentalInspectionGate, shortages: $rentalShortageService, routineMaintenance: $routineMaintenanceService, routineMaintenanceGate: $routineMaintenanceIssueGate);
$minuteProgramController = new \App\Infrastructure\Http\Controllers\MinuteProgramController($commandBus, $queryBus, $minuteProgramShareLinkRepository, audioFiles: $rentalAudioFileRepository, trades: $minuteProgramTradeResolver);
$eventAudioController = new \App\Infrastructure\Http\Controllers\EventAudioController($commandBus, $rentalRepository, $rentalAudioFileRepository, $rentalAudioSettingsRepository, $audioPlayerRepository, $audioSettingsRepository, $organizerLoginRepository, $playbackRequestRepository, $fileStorage, $scheduledPlaybackRepository, $scheduledPlaybackDispatcher, $audioPairingCodeRepository);
$eventAudioLiveController = new \App\Infrastructure\Http\Controllers\EventAudioLiveController($commandBus, $rentalRepository, $rentalAudioFileRepository, $rentalAudioSettingsRepository, $audioPlayerRepository, $audioSettingsRepository, $organizerLoginRepository, $playbackRequestRepository, $rentalTechnicianRepository, $minuteProgramRepository, $scheduledPlaybackRepository, $scheduledPlaybackDispatcher, $fileStorage, new \App\Infrastructure\Integration\Translation\ConfiguredTranslator($audioSettingsRepository, $aiAdImageSettingsRepository), $eventMessageRepository);
$audioSettingsController = new \App\Infrastructure\Http\Controllers\AudioSettingsController($commandBus, $audioSettingsRepository, $audioPlayerRepository, $fileStorage, $aiAdImageSettingsRepository);
$audioPlayerApiController = new \App\Infrastructure\Http\Controllers\AudioPlayerApiController($commandBus, $audioPlayerRepository, $audioSettingsRepository, $rentalAudioSettingsRepository, $rentalAudioFileRepository, $playbackRequestRepository, $rentalRepository, $fileStorage, $minuteProgramRepository, $scheduledPlaybackRepository, $scheduledPlaybackDispatcher);
$minuteProgramTemplateController = new \App\Infrastructure\Http\Controllers\MinuteProgramTemplateController($commandBus, $queryBus);
$minuteProgramShareController = new \App\Infrastructure\Http\Controllers\MinuteProgramShareController($queryBus, $commandBus);
// Ablauf am FOH (Minutenprogramm-Regie) und Stagedisplay-API, siehe Migration 158.
$runSheetActions = new \App\Infrastructure\Http\Controllers\RunSheetActions($commandBus, $rentalRepository, $rentalAudioFileRepository, $eventMessageRepository);
$minuteProgramFohController = new \App\Infrastructure\Http\Controllers\MinuteProgramFohController($queryBus, $runSheetActions, $rentalRepository, $minuteProgramRepository, $minuteProgramShareLinkRepository, $rentalTechnicianRepository);
$runSheetApiController = new \App\Infrastructure\Http\Controllers\RunSheetApiController($queryBus, $runSheetActions);
$displaySettingsController = new \App\Infrastructure\Http\Controllers\DisplaySettingsController($commandBus, $displayClientRepository, $displaySettingsRepository, new \App\Application\Display\DisplayTargets($rentalRepository, $minuteProgramRepository), $displayProgramResolver, $rentalRepository);
$displayApiController = new \App\Infrastructure\Http\Controllers\DisplayApiController($displayClientRepository, $displaySettingsRepository, $displayProgramResolver, $runSheetActions);
$noticeDocumentController = new \App\Infrastructure\Http\Controllers\NoticeDocumentController($commandBus, $queryBus, $fileStorage);
$voucherController = new VoucherController($commandBus, $queryBus, $voucherRedemptionRepository, $voucherRepository);
$voucherSettingsController = new VoucherSettingsController($commandBus, $queryBus);
$offerController = new OfferController($commandBus, $queryBus, $venueRepository, $offerPdfGenerator, $inventoryNumberRepository, $saleStockLotRepository, $userRepository, $rentalRepository, $customerRepository, $travelCostSectionRepository);
$orderConfirmationController = new OrderConfirmationController($commandBus, $queryBus, $venueRepository, $orderConfirmationPdfGenerator, $rentalRepository, $customerRepository, $travelCostSectionRepository);
$invoiceController = new InvoiceController($commandBus, $queryBus, $venueRepository, $invoicePdfGenerator, $xRechnungGenerator, $rentalRepository, $customerRepository, $userRepository, $invoicePaymentLinkProvider, $travelCostSectionRepository);
$invoicePaymentController = new \App\Infrastructure\Http\Controllers\InvoicePaymentController($queryBus, $commandBus);
$onlinePaymentSettingsController = new \App\Infrastructure\Http\Controllers\OnlinePaymentSettingsController($commandBus, $queryBus, $invoicePaymentUrlBuilder);
$bankImportController = new BankImportController($commandBus, $queryBus, $invoiceRepository, $bankAccountRepository);
$invoiceSettingsController = new InvoiceSettingsController($commandBus, $queryBus);
$numberingSettingsController = new DocumentNumberingSettingsController($commandBus, $queryBus);
$dunningLevelController = new \App\Infrastructure\Http\Controllers\DunningLevelController($commandBus, $queryBus);
$bankAccountSettingsController = new \App\Infrastructure\Http\Controllers\BankAccountSettingsController($commandBus, $queryBus);
$paymentMethodSettingsController = new \App\Infrastructure\Http\Controllers\PaymentMethodSettingsController($commandBus, $queryBus);
$dunningController = new \App\Infrastructure\Http\Controllers\DunningController($commandBus, $queryBus, $dunningPdfGenerator);
$invoiceCorrectionController = new \App\Infrastructure\Http\Controllers\InvoiceCorrectionController($commandBus, $queryBus, $invoiceCorrectionDocuments);
$pricingSettingsController = new PricingSettingsController($commandBus, $queryBus);
$invoicePdfTemplateSettingsController = new InvoicePdfTemplateSettingsController($commandBus, $queryBus);
$receiptController = new ReceiptController($commandBus, $queryBus, $fileStorage);
$mailboxSettingsController = new MailboxSettingsController($commandBus, $queryBus);
$pushSettingsController = new PushSettingsController($commandBus, $queryBus);
$messagingSettingsController = new \App\Infrastructure\Http\Controllers\MessagingSettingsController($commandBus, $queryBus);
$imageOptimizationSettingsController = new \App\Infrastructure\Http\Controllers\ImageOptimizationSettingsController($commandBus, $queryBus, $imageOptimizer, $optimizedImageRegistry);
$aiAdImageSettingsController = new \App\Infrastructure\Http\Controllers\AiAdImageSettingsController($commandBus, $queryBus, $openAiImageClient);
$messageTemplateSettingsController = new \App\Infrastructure\Http\Controllers\MessageTemplateSettingsController($commandBus, $queryBus);
$receiptInboxController = new ReceiptInboxController($commandBus, $queryBus, $receiptInboxAttachmentRepository, $fileStorage);
$calendarController = new CalendarController($queryBus);
$insuranceListController = new \App\Infrastructure\Http\Controllers\InsuranceListController($commandBus, $queryBus, $currentValueRepository, $currentValueEstimator, new \App\Infrastructure\Csv\InsuranceListCsvExporter(), new \App\Infrastructure\Pdf\InsuranceListPdfGenerator($fileStorage, $pdfAmountFormatter), $vehicleRepository, $rentalVehicleLoadRepository, $rentalVehicleTowRepository);
$inventoryNumberController = new InventoryNumberController($queryBus, $commandBus, $supplierRepository, $rmaRepository, $inspectionStatusService, $customerRepository, $saleRepository);
$labelPrinterController = new LabelPrinterController($commandBus, $queryBus);
$documentStorageSettingsController = new \App\Infrastructure\Http\Controllers\DocumentStorageSettingsController($commandBus, $queryBus);
$authController = new AuthController($commandBus, $userRepository, $userSessionRepository, $recordUserSession, $trustedDeviceService, $queryBus);
$externalLoginSettingsController = new \App\Infrastructure\Http\Controllers\ExternalLoginSettingsController($commandBus, $queryBus, $ldapDirectory);
$setupPasswordController = new SetupPasswordController($commandBus, $passwordSetupTokenRepository, $recordUserSession, $queryBus, $userRepository);
$passkeyController = new PasskeyController($commandBus, $queryBus, $recordUserSession);
$calDavSigningCertificateProvider = new \App\Infrastructure\Http\CalDav\CalDavSigningCertificateProvider($calDavSigningSettingsRepository, $fileStorage, $companySettingsRepository);
$mobileConfigBuilder = new \App\Infrastructure\Http\CalDav\MobileConfigBuilder($calDavSigningCertificateProvider);
$profileController = new ProfileController($commandBus, $queryBus, $mobileConfigBuilder, $trustedDeviceService);
$userController = new UserController($commandBus, $queryBus, $technicianProfileRepository, $inspectionRightRepository, $inspectionConfigService);
$rentalPowerPlanController = new \App\Infrastructure\Http\Controllers\RentalPowerPlanController($commandBus, $queryBus);
$rentalTechnicianController = new \App\Infrastructure\Http\Controllers\RentalTechnicianController($commandBus, $queryBus, $rentalTechnicianRepository);
$technicianController = new \App\Infrastructure\Http\Controllers\TechnicianController($queryBus, $userRepository, $technicianProfileRepository);
$technicianSettingsController = new \App\Infrastructure\Http\Controllers\TechnicianSettingsController($commandBus, $tradeRepository, $technicianSettingsRepository);
$smtpSettingsController = new SmtpSettingsController($commandBus, $queryBus);
$priceTierSettingsController = new PriceTierSettingsController($commandBus, $queryBus);
$dryHireSettingsController = new \App\Infrastructure\Http\Controllers\DryHireSettingsController($commandBus, $dryHireRepository);
$companySettingsController = new CompanySettingsController($commandBus, $queryBus, $fileStorage);
$integrationSettingsController = new \App\Infrastructure\Http\Controllers\IntegrationSettingsController($commandBus, $queryBus, $googleBusinessApiClient);
$apiRequestLogRepository = new \App\Infrastructure\Persistence\Pdo\MariadbApiRequestLogRepository($pdo);
// OAuth 2.1 authorization server for the MCP server (migration 189): clients
// such as claude.ai connect with the user's normal login, see OAuthService.
$oauthService = new \App\Application\OAuth\OAuthService(
    new \App\Infrastructure\Persistence\Pdo\MariadbOAuthClientRepository($pdo),
    new \App\Infrastructure\Persistence\Pdo\MariadbOAuthGrantRepository($pdo),
    new \App\Infrastructure\Persistence\Pdo\MariadbOAuthAuthorizationCodeRepository($pdo),
    $apiTokenRepository,
    $userRepository,
);
$apiSettingsController = new \App\Infrastructure\Http\Controllers\ApiSettingsController($commandBus, $queryBus, $apiRequestLogRepository, $apiSettingsRepository, $oauthService);
// REST API v1 (migration 175): kernel with token/scope/IP checks, rate limiting
// (database counter, or Redis with automatic fallback to the database) and
// write-request log; see App\Infrastructure\Http\Api\ApiKernel.
$apiDatabaseRateLimiter = new \App\Infrastructure\Http\Api\RateLimit\DatabaseRateLimiter($pdo);
$apiKernel = new \App\Infrastructure\Http\Api\ApiKernel(
    $apiSettingsRepository,
    $apiTokenRepository,
    $apiRequestLogRepository,
    static function (\App\Domain\Settings\ApiSettings $settings) use ($apiDatabaseRateLimiter, $apiSettingsRepository): \App\Infrastructure\Http\Api\RateLimit\RateLimiterInterface {
        if (!$settings->usesRedis()) {
            return $apiDatabaseRateLimiter;
        }

        return new \App\Infrastructure\Http\Api\RateLimit\FallbackRateLimiter(
            static fn () => new \App\Infrastructure\Http\Api\RateLimit\RedisRateLimiter(\App\Infrastructure\Http\Api\RateLimit\RedisClient::fromSettings($settings), $settings->redisKeyPrefix),
            $apiDatabaseRateLimiter,
            static function (?string $error) use ($settings, $apiSettingsRepository): void {
                // Only write when the state changes (no DB write per request while Redis is fine).
                if ($error !== $settings->redisLastError) {
                    $apiSettingsRepository->recordRedisError($error, new DateTimeImmutable());
                }
            },
        );
    },
    tokenGuard: \Closure::fromCallable(new \App\Application\OAuth\OAuthTokenGuard($userRepository)),
);
$apiDocumentRenderer = new \App\Infrastructure\Http\Api\DocumentRenderer($queryBus, $offerPdfGenerator, $orderConfirmationPdfGenerator, $invoicePdfGenerator, $xRechnungGenerator, $invoiceCorrectionDocuments, $dunningPdfGenerator);
// Customer portal (Migration 206)
$depositReceiptPdfGenerator = new \App\Infrastructure\Pdf\DepositReceiptPdfGenerator();
$customerPortalController = new \App\Infrastructure\Http\Controllers\CustomerPortalController(
    $commandBus,
    $queryBus,
    $customerPortalLogin,
    $customerPortalSettingsRepository,
    $customerPortalReadModel,
    $customerPortalCatalogRepository,
    $customerRepository,
    $inquiryRepository,
    $offerRepository,
    $offerAcceptanceTokenIssuer,
    $publicFormThrottle,
    $apiDocumentRenderer,
    static function (string $transactionId) use ($depositTransactionRepository, $depositRepository, $rentalRepository, $depositService, $customerRepository, $companySettingsRepository, $depositReceiptPdfGenerator): array {
        $transaction = $depositTransactionRepository->findById($transactionId);
        $deposit = $transaction !== null ? $depositRepository->findById($transaction->depositId) : null;
        $rental = $deposit !== null ? $rentalRepository->findById($deposit->rentalId) : null;
        if ($transaction === null || $rental === null) {
            throw new \App\Domain\Exception\NotFoundException('Die Buchung wurde nicht gefunden.');
        }
        $pdf = $depositReceiptPdfGenerator->generate($depositService->overview($rental), $transaction, $customerRepository->findById($rental->customerId), $companySettingsRepository->get());

        return ['Kaution-' . $transaction->bookedOn->format('Y-m-d') . '-' . substr($transaction->id, 0, 8) . '.pdf', $pdf];
    },
    $fileStorage,
    $customerContactRepository,
);
$inquiryController = new \App\Infrastructure\Http\Controllers\InquiryController($commandBus, $inquiryRepository, $customerRepository, $customerPortalAccessRepository);
$customerPortalSettingsController = new \App\Infrastructure\Http\Controllers\CustomerPortalSettingsController($customerPortalSettingsRepository, $customerPortalCatalogRepository, $customerPortalAccessRepository, $articleRepository, $customerRepository, $customerPortalUrls);
$simpleApiResource = static fn (string $label, Closure $list, ?Closure $find, ?string $create, ?string $update, ?string $delete, array $exclude = []) => new \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController($queryBus, $commandBus, $label, $list, $find, $create, $update, $delete, $exclude);
$apiControllers = [
    'customers' => new \App\Infrastructure\Http\Controllers\Api\CustomerApiController($queryBus, $commandBus, $customerContactRepository),
    'articles' => new \App\Infrastructure\Http\Controllers\Api\ArticleApiController($queryBus, $commandBus, $fileStorage, $articleBundleComponentRepository),
    'article-sets' => new \App\Infrastructure\Http\Controllers\Api\ArticleSetApiController($queryBus, $commandBus),
    'categories' => $simpleApiResource('Kategorie', static fn () => $queryBus->ask(new \App\Application\Category\Query\ListCategories()), null, \App\Application\Category\Command\CreateCategory::class, \App\Application\Category\Command\UpdateCategory::class, \App\Application\Category\Command\DeleteCategory::class),
    'manufacturers' => $simpleApiResource('Hersteller', static fn () => $queryBus->ask(new \App\Application\Manufacturer\Query\ListManufacturers()), static fn (string $id) => $manufacturerRepository->findById($id), \App\Application\Manufacturer\Command\CreateManufacturer::class, \App\Application\Manufacturer\Command\UpdateManufacturer::class, \App\Application\Manufacturer\Command\DeleteManufacturer::class),
    'labor-time-articles' => $simpleApiResource('Arbeitszeit-Artikel', static fn () => $queryBus->ask(new \App\Application\LaborTime\Query\ListLaborTimeArticles()), null, \App\Application\LaborTime\Command\CreateLaborTimeArticle::class, \App\Application\LaborTime\Command\UpdateLaborTimeArticle::class, \App\Application\LaborTime\Command\DeleteLaborTimeArticle::class),
    'suppliers' => $simpleApiResource('Lieferant', static fn () => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::items($queryBus->ask(new \App\Application\Supplier\Query\ListSuppliers())), static fn (string $id) => $supplierRepository->findById($id), \App\Application\Supplier\Command\CreateSupplier::class, \App\Application\Supplier\Command\UpdateSupplier::class, \App\Application\Supplier\Command\DeleteSupplier::class),
    'venues' => $simpleApiResource('Veranstaltungsort', static fn () => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::items($queryBus->ask(new \App\Application\Venue\Query\ListVenues(null, 1, 1_000_000))), static fn (string $id) => $venueRepository->findById($id), \App\Application\Venue\Command\CreateVenue::class, \App\Application\Venue\Command\UpdateVenue::class, \App\Application\Venue\Command\DeleteVenue::class),
    'warehouses' => $simpleApiResource('Lagerort', static fn () => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::items($queryBus->ask(new \App\Application\Warehouse\Query\ListWarehouses())), static fn (string $id) => $warehouseRepository->findById($id), \App\Application\Warehouse\Command\CreateWarehouse::class, \App\Application\Warehouse\Command\UpdateWarehouse::class, \App\Application\Warehouse\Command\DeleteWarehouse::class),
    'vehicles' => $simpleApiResource('Fahrzeug', static fn () => \App\Infrastructure\Http\Controllers\Api\SimpleResourceApiController::items($queryBus->ask(new \App\Application\Vehicle\Query\ListVehicles())), static fn (string $id) => $vehicleRepository->findById($id), \App\Application\Vehicle\Command\CreateVehicle::class, \App\Application\Vehicle\Command\UpdateVehicle::class, \App\Application\Vehicle\Command\DeleteVehicle::class, ['logbookQrToken']),
    'damages' => new \App\Infrastructure\Http\Controllers\Api\DamageApiController($queryBus, $commandBus, $damageRepository, $inventoryNumberRepository, $rentalRepository),
    'deposits' => new \App\Infrastructure\Http\Controllers\Api\DepositApiController($queryBus, $commandBus, $rentalRepository, $depositService),
    'rentals' => new \App\Infrastructure\Http\Controllers\Api\RentalApiController($queryBus, $commandBus, $packingListPdfGenerator, $inventoryNumberRepository, $rentalIssuedItemRepository, $routineMaintenanceService, $routineMaintenanceIssueGate),
    'offers' => new \App\Infrastructure\Http\Controllers\Api\OfferApiController($queryBus, $commandBus, $apiDocumentRenderer),
    'order-confirmations' => new \App\Infrastructure\Http\Controllers\Api\OrderConfirmationApiController($queryBus, $commandBus, $apiDocumentRenderer),
    'invoices' => new \App\Infrastructure\Http\Controllers\Api\InvoiceApiController($queryBus, $commandBus, $apiDocumentRenderer),
    'finance' => new \App\Infrastructure\Http\Controllers\Api\FinanceApiController($queryBus, $commandBus, $fileStorage, $bankAccountRepository),
    'inventory' => new \App\Infrastructure\Http\Controllers\Api\InventoryApiController($queryBus, $commandBus),
    'inspections' => new \App\Infrastructure\Http\Controllers\Api\InspectionApiController($queryBus, $commandBus, $inspectionService, $inspectionStatusService, $inspectionRepository, $inspectionTypeRepository, $inspectionRegulationRepository, $inspectionProviderRepository),
    'reports' => new \App\Infrastructure\Http\Controllers\Api\ReportApiController($queryBus, $commandBus),
    'routine-maintenance' => new \App\Infrastructure\Http\Controllers\Api\RoutineMaintenanceApiController($queryBus, $commandBus, $routineMaintenanceService, $routineMaintenanceConfigRepository, $inventoryNumberRepository, $userRepository),
];
$calendarSettingsController = new \App\Infrastructure\Http\Controllers\CalendarSettingsController($commandBus, $queryBus);
$calDavAuthGuard = new \App\Infrastructure\Http\Auth\CalDavAuthGuard($userRepository, $calDavCredentialRepository);
$calDavController = new \App\Infrastructure\Http\CalDav\CalDavController($calDavAuthGuard, $queryBus, $calendarAccessRepository);
$cardDavAuthGuard = new \App\Infrastructure\Http\Auth\CardDavAuthGuard($userRepository, $cardDavCredentialRepository);
$cardDavController = new \App\Infrastructure\Http\CardDav\CardDavController($cardDavAuthGuard, $queryBus);
$publicProductController = new \App\Infrastructure\Http\Controllers\PublicProductController($queryBus, $fileStorage);
$emailTemplateSettingsController = new EmailTemplateSettingsController($commandBus, $queryBus, $emailTemplateRepository);
$legalSettingsController = new LegalSettingsController($commandBus, $queryBus, $rentalTermsVersionRepository);
$offerPdfTemplateSettingsController = new OfferPdfTemplateSettingsController($commandBus, $queryBus);
$pdfDesignSettingsController = new \App\Infrastructure\Http\Controllers\PdfDesignSettingsController($commandBus, $queryBus);
$pdfLayoutSettingsController = new \App\Infrastructure\Http\Controllers\PdfLayoutSettingsController($commandBus, $queryBus, $documentFooterSettingsRepository, $documentFooter);
$rentalReminderSettingsController = new \App\Infrastructure\Http\Controllers\RentalReminderSettingsController($commandBus, $queryBus);
$invoiceDueReminderSettingsController = new \App\Infrastructure\Http\Controllers\InvoiceDueReminderSettingsController($commandBus, $queryBus);
$overageSettingsController = new \App\Infrastructure\Http\Controllers\OverageSettingsController($commandBus, $queryBus);
$securitySettingsController = new \App\Infrastructure\Http\Controllers\SecuritySettingsController($commandBus, $queryBus);
$sessionStatusController = new \App\Infrastructure\Http\Controllers\SessionStatusController($userSessionRepository);
$legalPageController = new LegalPageController($queryBus);
$localeController = new LocaleController($commandBus, $userRepository);

// Einmal pro Request geladen, für die Impressum-/Datenschutz-Links im
// Footer (siehe View::page()/layout.php) — analog zum aktuellen Benutzer.
\App\Infrastructure\Http\LegalFooterLinks::set($queryBus->ask(new \App\Application\Settings\Query\GetLegalSettings()));

// Einmal pro Request geladen, damit Header, Login- und Zwei-Faktor-Seite das
// Firmenlogo anzeigen können (fällt auf das "M01"-Kürzel zurück, solange
// keins hinterlegt ist) — siehe CompanyBranding, layout.php, auth/login.php,
// auth/two-factor.php.
\App\Infrastructure\Http\CompanyBranding::set($queryBus->ask(new \App\Application\Settings\Query\GetCompanySettings()));

// Leichtgewichtiger, request-gebundener Helfer für das Benachrichtigungs-
// Badge im Menüband (siehe layout.php) — bewusst NICHT über den
// Query-/Command-Bus, sondern eine einzelne, gecachte COUNT(*)-Abfrage nur
// bei tatsächlichem Zugriff (siehe ReceiptInboxBadge::pendingCount()).
ReceiptInboxBadge::initialize($receiptInboxAttachmentRepository);

// --- Zugriffsschutz --------------------------------------------------------
//
// Jede Route (außer den öffentlichen Auth-Routen) wird über AuthGuard::guard()
// registriert: null verlangt nur eine gültige Anmeldung, ein Permission-Wert
// zusätzlich das jeweilige Recht (Administration schließt automatisch alle
// anderen Rechte ein, siehe App\Domain\User\User::has()). Die Zuordnung
// Programmbereich -> Recht ist eine Annahme (nicht im Detail vom Nutzer
// bestätigt, siehe Projektdokumentation):
//   Artikelverwaltung   = Artikel, Cases, Hersteller, Kategorien, Lieferanten, RMA
//   Kundenverwaltung    = Kunden
//   Ausgabe/Rücknahme   = Vermietungen, Ausgabe-/Rückgabe-Checkliste, Kalender
//   Administration      = zusätzlich Benutzer- und SMTP-Verwaltung
$auth = new AuthGuard($userRepository, $userSessionRepository);

// --- Routen --------------------------------------------------------------
$router = new Router();

// Öffentliche Auth-Routen (bewusst ungeschützt, siehe AuthGuard::PUBLIC_PATHS).
$router->get('/login', [$authController, 'showLogin']);
$router->post('/login', [$authController, 'login']);
$router->get('/login/zwei-faktor', [$authController, 'showTwoFactor']);
$router->post('/login/zwei-faktor', [$authController, 'verifyTwoFactor']);
$router->post('/login/zwei-faktor/code-erneut-senden', [$authController, 'resendEmailCode']);
// Login through an OAuth 2.0 / OpenID Connect identity provider, if it is the active login method (public,
// see AuthGuard::PUBLIC_PATHS; the callback is protected by "state").
// Emergency access for administrators while LDAP or OAuth replaces the local login.
$router->get('/login/lokal', [$authController, 'showLocalLogin']);
$router->post('/login/lokal', [$authController, 'localLogin']);
$router->get('/login/oauth', [$authController, 'startOAuthLogin']);
$router->get('/login/oauth/callback', [$authController, 'oauthCallback']);
$router->post('/logout', [$authController, 'logout']);

// Passwort vergessen (öffentlich, siehe AuthController::forgotPassword()
// für den User-Enumeration-Schutz) und "Passwort festlegen" (Admin-
// Einladung ohne Erstpasswort UND "Passwort vergessen" münden hier, siehe
// SetupPasswordController).
$router->get('/passwort-vergessen', [$authController, 'showForgotPassword']);
$router->post('/passwort-vergessen', [$authController, 'forgotPassword']);
$router->get('/passwort-einrichten/{token}', [$setupPasswordController, 'show']);
$router->post('/passwort-einrichten/{token}', [$setupPasswordController, 'submit']);

// Sprachumschalter (siehe layout.php-Kopfzeile): bewusst ungeschützt/ohne
// Anmeldung erreichbar, da auch die Login-Seite umschaltbar sein soll —
// für angemeldete Benutzer wird zusätzlich die dauerhafte Präferenz in der
// Datenbank aktualisiert (siehe LocaleController::switch()).
$router->post('/sprache', [$localeController, 'switch']);

// Firmenlogo (siehe CompanyBranding): bewusst ungeschützt/ohne Anmeldung
// erreichbar, da es im Header jeder Seite sowie auf der Login-/Zwei-Faktor-
// Seite angezeigt wird — die reine Bild-Auslieferung ist nicht schutzwürdig
// (Bearbeiten bleibt über /einstellungen/firma/logo weiterhin admin-
// geschützt, siehe CompanySettingsController::showLogo()).
$router->get('/firmenlogo', [$companySettingsController, 'showLogo']);
$router->get('/firmenlogo-dark', [$companySettingsController, 'showDarkLogo']);
$router->get('/firmen-favicon', [$companySettingsController, 'showFavicon']);
// Favicon als App-Icon der installierten App (öffentlich wie das Favicon selbst)
$router->get('/app.webmanifest', [$companySettingsController, 'appManifest']);
$router->get('/app-icon/{variant}', [$companySettingsController, 'appIcon']);
$router->get('/firmenhintergrund', [$companySettingsController, 'showBackgroundImage']);
$router->get('/firmenhintergrund-anmeldung', [$companySettingsController, 'showLoginBackground']);

// Passkey-Anmeldung (öffentlich, kein Benutzer angemeldet — siehe
// AuthGuard::PUBLIC_PATHS, das ist der Sinn dieser beiden Routen).
$router->post('/passkeys/login/options', [$passkeyController, 'loginOptions']);
$router->post('/passkeys/login/complete', [$passkeyController, 'loginComplete']);

// Selbstbedienung: nur Anmeldung nötig, kein spezifisches Recht.
$router->get('/profil/passwort', $auth->guard(null, [$profileController, 'showPasswordForm']));
$router->post('/profil/passwort', $auth->guard(null, [$profileController, 'changePassword']));
$router->get('/profil/sicherheit', $auth->guard(null, [$profileController, 'showSecurity']));
$router->post('/profil/sicherheit/totp', $auth->guard(null, [$profileController, 'enableTotp']));
$router->post('/profil/sicherheit/email', $auth->guard(null, [$profileController, 'enableEmailOtp']));
$router->post('/profil/sicherheit/deaktivieren', $auth->guard(null, [$profileController, 'disableTwoFactor']));
$router->post('/profil/sicherheit/vertraute-geraete/widerrufen', $auth->guard(null, [$profileController, 'revokeTrustedDevices']));
$router->get('/profil/darstellung', $auth->guard(null, [$profileController, 'showDisplaySettings']));
$router->post('/profil/darstellung', $auth->guard(null, [$profileController, 'updateDisplaySettings']));
$router->post('/profil/tour/abschliessen', $auth->guard(null, [$profileController, 'completeOnboardingTour']));
$router->get('/profil/dashboard', $auth->guard(null, [$dashboardSettingsController, 'show']));
$router->post('/profil/dashboard', $auth->guard(null, [$dashboardSettingsController, 'update']));
$router->post('/profil/dashboard/zuruecksetzen', $auth->guard(null, [$dashboardSettingsController, 'reset']));
$router->post('/profil/dashboard/vorlage/{id}', $auth->guard(null, [$dashboardSettingsController, 'applyTemplate']));
$router->post('/profil/push-abo', $auth->guard(null, [$profileController, 'storePushSubscription']));
$router->post('/profil/push-abo/{id}/loeschen', $auth->guard(null, [$profileController, 'deletePushSubscription']));

// Aktive Sitzungen (Selbstbedienung, nur eigene Sitzungen — siehe
// Ownership-Prüfung in RevokeSessionHandler).
$router->get('/profil/sitzungen', $auth->guard(null, [$profileController, 'showSessions']));
$router->post('/profil/sitzungen/{id}/beenden', $auth->guard(null, [$profileController, 'revokeSession']));
$router->post('/profil/sitzungen/andere-beenden', $auth->guard(null, [$profileController, 'revokeOtherSessions']));

// CalDAV-App-Passwörter (Selbstverwaltung, jeder angemeldete User).
$router->get('/profil/caldav', $auth->guard(null, [$profileController, 'showCalDav']));
$router->post('/profil/caldav', $auth->guard(null, [$profileController, 'createCalDavCredential']));
$router->post('/profil/caldav/{id}/loeschen', $auth->guard(null, [$profileController, 'deleteCalDavCredential']));
$router->post('/profil/caldav/profil.mobileconfig', $auth->guard(null, [$profileController, 'downloadMobileConfig']));
$router->get('/profil/carddav', $auth->guard(null, [$profileController, 'showCardDav']));
$router->post('/profil/carddav', $auth->guard(null, [$profileController, 'createCardDavCredential']));
$router->post('/profil/carddav/{id}/loeschen', $auth->guard(null, [$profileController, 'deleteCardDavCredential']));

// Passkey-Verwaltung (Selbstbedienung, nur für den eigenen Account — siehe
// Ownership-Prüfung in DeletePasskeyHandler).
$router->post('/passkeys/register/options', $auth->guard(null, [$passkeyController, 'registerOptions']));
$router->post('/passkeys/register/complete', $auth->guard(null, [$passkeyController, 'registerComplete']));
$router->get('/passkeys', $auth->guard(null, [$passkeyController, 'list']));
$router->post('/passkeys/{id}/loeschen', $auth->guard(null, [$passkeyController, 'delete']));

$router->get('/', $auth->guard(null, [$dashboardController, 'index']));
// Berechtigung je Statistik prüft der Controller (siehe StatisticKey::requiredPermission()).
$router->get('/statistiken/{key}', $auth->guard(null, [$statisticsController, 'show']));

$router->get('/kategorien', $auth->guard(Permission::Artikelverwaltung, [$categoryController, 'index']));
$router->get('/kategorien/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$categoryController, 'edit']));
$router->post('/kategorien', $auth->guard(Permission::Artikelverwaltung, [$categoryController, 'store']));
$router->post('/kategorien/{id}', $auth->guard(Permission::Artikelverwaltung, [$categoryController, 'update']));
$router->post('/kategorien/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$categoryController, 'destroy']));

// Textvorlagen für Schlusstexte (siehe App\Domain\ClosingTextTemplate):
// Verwaltung (Ordner/Vorlagen anlegen/bearbeiten/löschen) unter
// Administration wie die übrigen /einstellungen/...-Seiten. list() ist
// bewusst NICHT admin-gated (Permission::null wie /kunden/suche & Co.) —
// der "Vorlage einfügen"-Picker in Rechnung/Angebot/Auftragsbestätigung
// muss für jeden angemeldeten Benutzer funktionieren, unabhängig von
// dessen Administration-Recht.
$router->get('/textvorlagen/liste', $auth->guard(null, [$closingTextTemplateController, 'list']));
$router->get('/einstellungen/starttexte', $auth->guard(Permission::Administration, [$documentIntroTextSettingsController, 'edit']));
$router->post('/einstellungen/starttexte', $auth->guard(Permission::Administration, [$documentIntroTextSettingsController, 'update']));
$router->get('/einstellungen/textvorlagen', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'index']));
$router->get('/einstellungen/textvorlagen/ordner/{id}/bearbeiten', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'editFolder']));
$router->post('/einstellungen/textvorlagen/ordner', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'storeFolder']));
$router->post('/einstellungen/textvorlagen/ordner/{id}', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'updateFolder']));
$router->post('/einstellungen/textvorlagen/ordner/{id}/loeschen', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'destroyFolder']));
$router->get('/einstellungen/textvorlagen/vorlagen/{id}/bearbeiten', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'editTemplate']));
$router->post('/einstellungen/textvorlagen/vorlagen', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'storeTemplate']));
$router->post('/einstellungen/textvorlagen/vorlagen/{id}', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'updateTemplate']));
$router->post('/einstellungen/textvorlagen/vorlagen/{id}/loeschen', $auth->guard(Permission::Administration, [$closingTextTemplateController, 'destroyTemplate']));

// Sets (Migration 113); /sets/auswahl ohne Recht, wie /artikel/suche (Dokumentformulare)
$router->get('/sets', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'index']));
$router->get('/sets/neu', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'create']));
$router->get('/sets/auswahl', $auth->guard(null, [$articleSetController, 'selection']));
$router->post('/sets', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'store']));
$router->get('/sets/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'show']));
$router->get('/sets/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'edit']));
$router->post('/sets/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'update']));
$router->post('/sets/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleSetController, 'destroy']));
$router->get('/hersteller', $auth->guard(Permission::Artikelverwaltung, [$manufacturerController, 'index']));
// Live-Suche (JSON) für das Hersteller-Auswahlfeld in Artikel-/Case-
// Formularen: bewusst `null` statt Permission::Artikelverwaltung, da jeder
// angemeldete Benutzer, der einen Artikel/Case mit Herstellerauswahl
// anlegen darf, suchen können muss, unabhängig von dieser spezifischeren
// Berechtigung (identisch zum bisherigen, ungefilterten Dropdown).
$router->get('/hersteller/suche', $auth->guard(null, [$manufacturerController, 'search']));
$router->get('/hersteller/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$manufacturerController, 'edit']));
$router->post('/hersteller', $auth->guard(Permission::Artikelverwaltung, [$manufacturerController, 'store']));
$router->post('/hersteller/{id}', $auth->guard(Permission::Artikelverwaltung, [$manufacturerController, 'update']));
$router->post('/hersteller/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$manufacturerController, 'destroy']));
$router->get('/arbeitszeit-artikel', $auth->guard(Permission::Artikelverwaltung, [$laborTimeArticleController, 'index']));
$router->get('/arbeitszeit-artikel/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$laborTimeArticleController, 'edit']));
$router->post('/arbeitszeit-artikel', $auth->guard(Permission::Artikelverwaltung, [$laborTimeArticleController, 'store']));
$router->post('/arbeitszeit-artikel/{id}', $auth->guard(Permission::Artikelverwaltung, [$laborTimeArticleController, 'update']));
$router->post('/arbeitszeit-artikel/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$laborTimeArticleController, 'destroy']));

$router->get('/artikel', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'index']));
// Live-Suche (JSON) für die Artikelauswahl in Angebots-/Rechnungs-/
// Auftragsbestätigungsformularen — `null`-Permission, siehe Begründung bei
// '/hersteller/suche' oben.
$router->get('/artikel/suche', $auth->guard(null, [$articleController, 'search']));
// Miet-Positionen: mit Bundles, ohne nicht einzeln vermietbare Artikel (Migration 107).
$router->get('/artikel/suche/vermietung', $auth->guard(null, [$articleController, 'searchForRental']));
// Paginiertes JSON-Listing für das Mehrfachauswahl-Modal (mehrere Artikel
// auf einmal zu einem Dokument hinzufügen) — `null`-Permission aus
// demselben Grund wie bei '/artikel/suche' direkt darüber.
$router->get('/artikel/mehrfachauswahl', $auth->guard(null, [$articleController, 'picker']));
$router->get('/artikel/neu', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'create']));
$router->get('/artikel/neues-bundle', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'createBundle']));
$router->post('/artikel', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'store']));
$router->get('/artikel/preisliste.pdf', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'exportPriceListPdf']));
$router->get('/artikel/preisliste.csv', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'exportPriceListCsv']));
$router->get('/artikel/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'show']));
$router->get('/artikel/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'edit']));
$router->get('/artikel/{id}/duplizieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'duplicate']));
// Stromverteiler (Migration 117)
$router->get('/artikel/{id}/stromverteiler', $auth->guard(Permission::Artikelverwaltung, [$powerDistributorController, 'edit']));
$router->post('/artikel/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'update']));
$router->post('/artikel/{id}/verkaufsbestand-verkaufen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'sellFromStock']));
$router->post('/artikel/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'destroy']));
$router->post('/artikel/{id}/aktivieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'activate']));
$router->post('/artikel/{id}/deaktivieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deactivate']));
$router->post('/artikel/{id}/bilder', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'uploadImage']));
$router->post('/artikel/{id}/dokumentbild', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'setDocumentImage']));
$router->post('/artikelbilder/{imageId}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deleteImage']));
$router->get('/artikel-bilder/{id}/{filename}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'showImage']));

$router->post('/artikel/{id}/kanaele/{channel}/aktivieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'enableChannel']));
$router->post('/artikel/{id}/kanaele/{channel}/deaktivieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'disableChannel']));
$router->post('/artikel/{id}/kanaele/{channel}/synchronisieren', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'syncChannel']));

$router->post('/artikel/{id}/inventurnummern', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'addInventoryNumber']));
$router->get('/inventurnummern/{id}', $auth->guard(Permission::Artikelverwaltung, [$inventoryNumberController, 'show']));
$router->post('/inventurnummern/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'updateInventoryNumber']));
$router->post('/inventurnummern/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deleteInventoryNumber']));
$router->post('/inventurnummern/{id}/etikett-drucken', $auth->guard(Permission::Artikelverwaltung, [$inventoryNumberController, 'printLabel']));
$router->post('/inventurnummern/{id}/verkaufen', $auth->guard(Permission::Artikelverwaltung, [$inventoryNumberController, 'sell']));
$router->post('/inventurnummern/{id}/zeitwert/ki', $auth->guard([Permission::Artikelverwaltung, Permission::AusgabeRuecknahme], [$insuranceListController, 'estimateInventoryNumberValue']));

$router->post('/artikel/{id}/firmware-versionen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'addFirmwareVersion']));
$router->post('/firmware-versionen/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deleteFirmwareVersion']));

$router->post('/artikel/{id}/zubehoer', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'addAccessory']));
$router->post('/zubehoer/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'updateAccessory']));
$router->post('/zubehoer/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deleteAccessory']));
$router->post('/artikel/{id}/vor-ausgabe-checks', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'addPreIssueCheck']));
$router->post('/vor-ausgabe-checks/{id}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'updatePreIssueCheck']));
$router->post('/vor-ausgabe-checks/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deletePreIssueCheck']));
$router->post('/artikel/{id}/werbebilder', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'generateAdImage']));
$router->post('/werbebilder/{id}/ueberarbeiten', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'refineAdImage']));
$router->post('/werbebilder/{id}/in-galerie', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'addAdImageToGallery']));
$router->post('/werbebilder/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'deleteAdImage']));
$router->get('/artikel-werbebilder/{id}/{filename}', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'showAdImage']));
$router->post('/artikel/{id}/hinweisdokumente', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'uploadNoticeDocument']));
$router->post('/artikel/{id}/hinweisdokumente/{documentId}/entfernen', $auth->guard(Permission::Artikelverwaltung, [$articleController, 'removeNoticeDocument']));

$router->get('/firmware', $auth->guard(Permission::Artikelverwaltung, [$firmwareController, 'overview']));

// Hinweisdokumente (generische, Artikeln zuordenbare Dokumente), siehe App\Domain\NoticeDocument.
$router->get('/hinweisdokumente', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'index']));
$router->get('/hinweisdokumente/neu', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'create']));
$router->post('/hinweisdokumente', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'store']));
$router->get('/hinweisdokumente/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'edit']));
$router->post('/hinweisdokumente/{id}', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'update']));
$router->post('/hinweisdokumente/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$noticeDocumentController, 'destroy']));
$router->get('/hinweisdokumente/{id}/herunterladen', $auth->guard(null, [$noticeDocumentController, 'download']));

$router->get('/rma', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'overview']));
// Routine maintenance (migration 208): overview, article configuration, unit readings, confirmation at issue.
$routineMaintenanceReaders = [Permission::Artikelverwaltung, Permission::AusgabeRuecknahme];
$router->get('/routine-wartungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'overview']));
$router->post('/routine-wartungen/pruefen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'checkNow']));
$router->get('/artikel/{id}/routine-wartungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'article']));
$router->post('/artikel/{id}/routine-wartungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveAssignments']));
$router->post('/artikel/{id}/routine-wartungen/zaehler', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveCounter']));
$router->post('/artikel/{id}/routine-wartungen/zaehler/{counterId}', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveCounter']));
$router->post('/artikel/{id}/routine-wartungen/zaehler/{counterId}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'deleteCounter']));
$router->get('/inventurnummern/{inventoryNumberId}/routine-wartungen', $auth->guard($routineMaintenanceReaders, [$routineMaintenanceController, 'unit']));
$router->post('/inventurnummern/{inventoryNumberId}/routine-wartungen/zaehlerstand', $auth->guard($routineMaintenanceReaders, [$routineMaintenanceController, 'recordReading']));
$router->post('/inventurnummern/{inventoryNumberId}/routine-wartungen/zaehlerstand/{readingId}/loeschen', $auth->guard($routineMaintenanceReaders, [$routineMaintenanceController, 'deleteReading']));
$router->post('/inventurnummern/{inventoryNumberId}/routine-wartungen/einstellungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveUnitSettings']));
$router->post('/inventurnummern/{inventoryNumberId}/routine-wartungen/letzte-wartung', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'recordLastMaintenance']));
$router->get('/inventurnummern/{inventoryNumberId}/rma', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'index']));
$router->post('/inventurnummern/{inventoryNumberId}/rma', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'store']));
$router->get('/inventurnummern/{inventoryNumberId}/rma/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'edit']));
$router->post('/inventurnummern/{inventoryNumberId}/rma/{id}', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'update']));
$router->post('/inventurnummern/{inventoryNumberId}/rma/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'destroy']));
$router->post('/inventurnummern/{inventoryNumberId}/rma/{id}/dokumente', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'uploadDocument']));
$router->get('/inventurnummern/{inventoryNumberId}/rma/{id}/dokumente/{documentId}', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'downloadDocument']));
$router->post('/inventurnummern/{inventoryNumberId}/rma-dokumente/{documentId}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'deleteDocument']));
$router->post('/inventurnummern/{inventoryNumberId}/rma/{id}/versandfotos', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'uploadPackagePhoto']));
$router->get('/inventurnummern/{inventoryNumberId}/rma/{id}/versandfotos/{photoId}', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'viewPackagePhoto']));
$router->post('/inventurnummern/{inventoryNumberId}/rma-versandfotos/{photoId}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rmaController, 'deletePackagePhoto']));

// Damages (migration 192): reporting is part of issue/return, managing needs
// "Kautionen und Schäden" (checked in DamageController::canManage()).
$damageReporters = [Permission::AusgabeRuecknahme, Permission::KautionenSchaeden];
$router->get('/schaeden', $auth->guard($damageReporters, [$damageController, 'index']));
$router->get('/schaeden/neu', $auth->guard($damageReporters, [$damageController, 'create']));
$router->post('/schaeden', $auth->guard($damageReporters, [$damageController, 'store']));
$router->get('/schaeden/{id}', $auth->guard($damageReporters, [$damageController, 'show']));
$router->post('/schaeden/{id}', $auth->guard($damageReporters, [$damageController, 'update']));
$router->post('/schaeden/{id}/status', $auth->guard($damageReporters, [$damageController, 'changeStatus']));
$router->post('/schaeden/{id}/nachlieferung', $auth->guard($damageReporters, [$damageController, 'recordAccessoryReturn']));
$router->post('/schaeden/{id}/sperre-aufheben', $auth->guard($damageReporters, [$damageController, 'releaseBlock']));
$router->post('/schaeden/{id}/rma', $auth->guard($damageReporters, [$damageController, 'createRma']));
$router->post('/schaeden/{id}/dateien', $auth->guard($damageReporters, [$damageController, 'uploadFiles']));
$router->get('/schaeden/{id}/dateien/{fileId}', $auth->guard($damageReporters, [$damageController, 'viewFile']));
$router->post('/schaeden/{id}/dateien/{fileId}/loeschen', $auth->guard($damageReporters, [$damageController, 'deleteFile']));
$router->post('/schaeden/{id}/loeschen', $auth->guard($damageReporters, [$damageController, 'destroy']));
$router->post('/veranstaltungen/{id}/fehlendes-zubehoer/senden', $auth->guard($damageReporters, [$damageController, 'emailMissingAccessories']));
$router->get('/veranstaltungen/{id}/schaeden', $auth->guard($damageReporters, [$damageController, 'rentalDamages']));
$router->post('/veranstaltungen/{id}/schadensabrechnung', $auth->guard(Permission::KautionenSchaeden, [$damageController, 'createInvoice']));
$router->post('/inventurnummern/{id}/ausmustern', $auth->guard([Permission::Artikelverwaltung, Permission::KautionenSchaeden], [$damageController, 'retire']));
$router->post('/inventurnummern/{id}/ausmusterung-aufheben', $auth->guard([Permission::Artikelverwaltung, Permission::KautionenSchaeden], [$damageController, 'unretire']));
// Deposits (migration 194): collecting and the payment link are part of
// issue/return; refunds, offsets, amounts, reversals and online actions need
// "Kautionen und Schäden" (checked in DepositController::canManage()).
$router->get('/kautionen', $auth->guard($damageReporters, [$depositController, 'index']));
$router->get('/kautionen/buchungen/{id}/beleg', $auth->guard($damageReporters, [$depositController, 'receipt']));
$router->post('/kautionen/buchungen/{id}/stornieren', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'reverse']));
$router->post('/kautionen/online/{id}/freigeben', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'releaseOnline']));
$router->post('/kautionen/online/{id}/erstatten', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'refundOnline']));
$router->get('/veranstaltungen/{id}/kaution', $auth->guard($damageReporters, [$depositController, 'show']));
$router->post('/veranstaltungen/{id}/kaution/kassieren', $auth->guard($damageReporters, [$depositController, 'collect']));
$router->post('/veranstaltungen/{id}/kaution/zahlungslink', $auth->guard($damageReporters, [$depositController, 'paymentLink']));
$router->post('/veranstaltungen/{id}/kaution/erstatten', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'refund']));
$router->post('/veranstaltungen/{id}/kaution/betrag', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'setAmount']));
$router->post('/veranstaltungen/{id}/kaution/verrechnen', $auth->guard(Permission::KautionenSchaeden, [$depositController, 'offset']));

// Erfassen auch mit dem Recht "Elektroprüfung"; Bearbeiten/Löschen nur Artikelverwaltung.
// Inspections (migration 190); the former electrical inspection URLs redirect.
$inspectionViewers = [Permission::Artikelverwaltung, Permission::Pruefungen];
$router->get('/elektropruefung', $auth->guard($inspectionViewers, [$inspectionController, 'legacyIndex']));
$router->get('/inventurnummern/{inventoryNumberId}/elektropruefungen', $auth->guard($inspectionViewers, [$inspectionController, 'legacyUnit']));
$router->get('/pruefungen', $auth->guard($inspectionViewers, [$inspectionController, 'index']));
$router->get('/pruefungen/anhaenge/{id}', $auth->guard($inspectionViewers, [$inspectionController, 'downloadAttachment']));
$router->post('/pruefungen/anhaenge/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$inspectionController, 'deleteAttachment']));
$router->post('/pruefungen/{id}/anhaenge', $auth->guard($inspectionViewers, [$inspectionController, 'attach']));
$router->get('/inventurnummern/{inventoryNumberId}/pruefungen', $auth->guard($inspectionViewers, [$inspectionController, 'unit']));
$router->post('/inventurnummern/{inventoryNumberId}/pruefungen', $auth->guard($inspectionViewers, [$inspectionController, 'store']));
$router->post('/inventurnummern/{inventoryNumberId}/pruefungen/freigabe', $auth->guard(Permission::Administration, [$inspectionController, 'release']));
$router->get('/inventurnummern/{inventoryNumberId}/pruefungen/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$inspectionController, 'edit']));
$router->post('/inventurnummern/{inventoryNumberId}/pruefungen/{id}', $auth->guard(Permission::Artikelverwaltung, [$inspectionController, 'update']));
$router->post('/inventurnummern/{inventoryNumberId}/pruefungen/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$inspectionController, 'destroy']));

// Global search (Ctrl+K, JSON): open to every signed-in user; which result
// groups are searched depends on the user's permissions, see
// App\Application\Search\Query\GlobalSearchHandler.
$router->get('/suche', $auth->guard(null, [new \App\Infrastructure\Http\Controllers\GlobalSearchController($queryBus), 'search']));

$router->get('/kunden', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'index']));
// Live-Suche (JSON) für die Kundenauswahl in Angebots-/Rechnungs-/
// Auftragsbestätigungs-/Vermietungsformularen — `null`-Permission, siehe
// Begründung bei '/hersteller/suche' oben.
$router->get('/kunden/suche', $auth->guard(null, [$customerController, 'search']));
// Ansprechpartner-Liste eines Kunden (JSON) für die Ansprechpartner-Auswahl
// in Angebots-/Rechnungs-/Auftragsbestätigungsformularen — `null`-Permission,
// identische Begründung wie bei '/kunden/suche' oben.
$router->get('/kunden/{id}/ansprechpartner', $auth->guard(null, [$customerController, 'contacts']));
// Adressvorschau in Dokumentenformularen (Nutzerwunsch "Kundenadresse in
// Dokumentenerstellung anzeigen") — identische Begründung wie bei
// '/kunden/{id}/ansprechpartner' oben.
$router->get('/kunden/{id}/adresse', $auth->guard(null, [$customerController, 'address']));
$router->get('/kunden/neu', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'create']));
$router->post('/kunden', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'store']));
$router->get('/kunden/import', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'importForm']));
$router->get('/kunden/import/vorlage', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'importTemplate']));
$router->post('/kunden/import', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'import']));
$router->get('/kunden/{id}/bearbeiten', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'edit']));
$router->post('/kunden/{id}', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'update']));
$router->post('/kunden/{id}/loeschen', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'destroy']));
$router->post('/kunden/{id}/nachricht', $auth->guard(Permission::Kundenverwaltung, [$customerController, 'sendMessage']));

// Racks (Migration 115)
$router->get('/racks', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'index']));
$router->get('/racks/neu', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'create']));
$router->post('/racks', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'store']));
$router->get('/racks/{id}', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'show']));
$router->get('/racks/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'edit']));
$router->post('/racks/{id}', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'update']));
$router->post('/racks/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'destroy']));
$router->post('/racks/{id}/exemplare', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'addExemplar']));
$router->post('/rack-exemplare/{id}', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'updateExemplar']));
$router->post('/rack-exemplare/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'deleteExemplar']));
$router->post('/rack-exemplare/{id}/einbauten', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'addSlot']));
$router->get('/rack-exemplare/{id}/beschriftung-front.pdf', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'labelFront']));
$router->get('/rack-exemplare/{id}/beschriftung-rear.pdf', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'labelRear']));
$router->get('/rack-exemplare/{id}/beschriftung-inhalt.pdf', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'labelTop']));
$router->post('/rack-einbauten/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$rackController, 'removeSlot']));
$router->get('/cases', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'index']));
$router->get('/cases/neu', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'create']));
$router->post('/cases', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'store']));
$router->get('/cases/{id}', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'show']));
$router->get('/cases/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'edit']));
$router->post('/cases/{id}', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'update']));
$router->post('/cases/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'destroy']));

$router->post('/cases/{id}/inventurnummern', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'addInventoryNumber']));
$router->post('/case-inventurnummern/{id}', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'updateInventoryNumber']));
$router->post('/case-inventurnummern/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'deleteInventoryNumber']));

$router->post('/case-inventurnummern/{id}/inhalt', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'addContentItem']));
$router->post('/case-inhalt/{id}', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'updateContentItem']));
$router->post('/case-inhalt/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'deleteContentItem']));
// Migration 114: Fotos, Hinweistext und Stückliste je Case-Exemplar.
$router->post('/case-inventurnummern/{id}/hinweis', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'updateNotice']));
$router->post('/case-inventurnummern/{id}/bilder', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'addImages']));
$router->post('/case-bilder/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'deleteImage']));
$router->get('/cases/{id}/bild', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'showImage']));
$router->get('/cases/{id}/stueckliste.pdf', $auth->guard(Permission::Artikelverwaltung, [$caseController, 'packingListPdf']));

$router->get('/lieferanten', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'index']));
// Live-Suche (JSON) für die Lieferantenauswahl in Bestell-/
// Wareneingangsformularen — `null`-Permission, siehe Begründung bei
// '/hersteller/suche' oben.
$router->get('/lieferanten/suche', $auth->guard(null, [$supplierController, 'search']));
$router->get('/lieferanten/neu', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'create']));
$router->post('/lieferanten', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'store']));
$router->get('/lieferanten/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'edit']));
$router->post('/lieferanten/{id}', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'update']));
$router->post('/lieferanten/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$supplierController, 'destroy']));

$router->get('/bestellungen', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'index']));
$router->get('/bestellungen/neu', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'create']));
$router->post('/bestellungen', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'store']));
$router->get('/bestellungen/{id}', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'show']));
$router->get('/bestellungen/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'edit']));
$router->post('/bestellungen/{id}', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'update']));
$router->post('/bestellungen/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'destroy']));
$router->post('/bestellungen/{id}/bestellt', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'markOrdered']));
$router->post('/bestellungen/{id}/storniert', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'markCancelled']));
$router->post('/bestellungen/{id}/wareneingang', $auth->guard(Permission::Artikelverwaltung, [$purchaseOrderController, 'receiveItem']));

// Subrentals (migration 199). Static paths before '/fremdanmietungen/{id}'.
// Receiving material and returning it to the supplier also works with
// AusgabeRuecknahme (warehouse staff), everything else needs Fremdanmietungen.
$subrentalOrWarehouse = [Permission::Fremdanmietungen, Permission::AusgabeRuecknahme];
// Overbooking overview: visible with subrentals, article management or event planning;
// moving material to an alternative needs the permission to plan events.
$router->get('/ueberbuchungen', $auth->guard([Permission::Fremdanmietungen, Permission::Artikelverwaltung, Permission::AusgabeRuecknahme], [$overbookingController, 'index']));
$router->post('/ueberbuchungen/umbuchen', $auth->guard(Permission::AusgabeRuecknahme, [$overbookingController, 'swap']));
$router->get('/fremdanmietungen', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'index']));
$router->get('/fremdanmietungen/neu', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'create']));
$router->get('/fremdanmietungen/auswertung', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'report']));
$router->get('/fremdanmietungen/auswertung.csv', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'reportCsv']));
$router->post('/fremdanmietungen/artikel', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'quickCreateArticle']));
$router->post('/fremdanmietungen', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'store']));
$router->get('/fremdanmietungen/{id}', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'show']));
$router->get('/fremdanmietungen/{id}/bearbeiten', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'edit']));
$router->get('/fremdanmietungen/{id}/pdf', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'pdf']));
$router->post('/fremdanmietungen/{id}', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'update']));
$router->post('/fremdanmietungen/{id}/loeschen', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'destroy']));
$router->post('/fremdanmietungen/{id}/bestellt', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'markOrdered']));
$router->post('/fremdanmietungen/{id}/storniert', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'cancel']));
$router->post('/fremdanmietungen/{id}/abgeschlossen', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'complete']));
$router->post('/fremdanmietungen/{id}/beleg', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'linkReceipt']));
$router->post('/fremdanmietungen/{id}/senden', $auth->guard(Permission::Fremdanmietungen, [$subrentalController, 'email']));
$router->post('/fremdanmietungen/{id}/erhalten', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'markReceived']));
$router->post('/fremdanmietungen/{id}/zurueckgegeben', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'markReturned']));
$router->post('/fremdanmietungen/{id}/positionen/erhalten', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'receiveItem']));
$router->post('/fremdanmietungen/{id}/positionen/zurueckgegeben', $auth->guard($subrentalOrWarehouse, [$subrentalController, 'returnItem']));
$router->get('/einstellungen/fremdanmietungen', $auth->guard(Permission::Administration, [$subrentalController, 'settings']));
$router->post('/einstellungen/fremdanmietungen', $auth->guard(Permission::Administration, [$subrentalController, 'saveSettings']));
// Foreign material on the issue/return checklists of an event.
$router->post('/veranstaltungen/{id}/fremdmaterial/ausgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'issueSubrentalMaterial']));
$router->post('/veranstaltungen/{id}/fremdmaterial/rueckgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'returnSubrentalMaterial']));
$router->post('/fremdmaterial-ausgaben/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'undoSubrentalIssue']));
$router->get('/verkaeufe', $auth->guard(Permission::Artikelverwaltung, [$salesController, 'index']));

$router->get('/fahrzeuge', $auth->guard([Permission::AusgabeRuecknahme, Permission::FahrtenbuchVerwalten], [$vehicleController, 'index']));
$router->get('/fahrzeuge/neu', $auth->guard(Permission::AusgabeRuecknahme, [$vehicleController, 'create']));
$router->post('/fahrzeuge', $auth->guard(Permission::AusgabeRuecknahme, [$vehicleController, 'store']));
$router->get('/fahrzeuge/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$vehicleController, 'edit']));
$router->post('/fahrzeuge/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$vehicleController, 'update']));
$router->post('/fahrzeuge/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$vehicleController, 'destroy']));
// Planned trips and travel costs of events (migration 186)
$plannedTripController = new \App\Infrastructure\Http\Controllers\PlannedTripController($commandBus, $rentalRepository, $plannedTripService, $logbookLocationResolver, $plannedVehicleRepository, $vehicleRepository, $logbookEntryRepository);
$router->get('/veranstaltungen/{id}/fahrten', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'show']));
$router->post('/veranstaltungen/{id}/fahrten', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'store']));
$router->post('/veranstaltungen/{id}/fahrten/standard', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'restoreDefaults']));
$router->post('/veranstaltungen/{id}/fahrten/neu-berechnen', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'recalculate']));
$router->post('/veranstaltungen/{id}/fahrten/fahrtkosten', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'travelCosts']));
$router->post('/veranstaltungen/{id}/fahrten/fahrzeuge', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'addVehicle']));
$router->post('/veranstaltungen/{id}/fahrten/fahrzeuge/{plannedId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'removeVehicle']));
$router->post('/veranstaltungen/{id}/fahrten/{tripId}', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'update']));
$router->post('/veranstaltungen/{id}/fahrten/{tripId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$plannedTripController, 'destroy']));

// Driver's logbook (migration 184)
$logbookController = new \App\Infrastructure\Http\Controllers\LogbookController($commandBus, $logbookEntryRepository, $logbookSettingsRepository, $userRepository, $vehicleRepository, $rentalRepository, $logbookLocationResolver, $logbookDistanceService, $rentalTechnicianRepository, $logbookThrottle, new \App\Infrastructure\Pdf\LogbookPdfGenerator(), $companySettingsRepository);
$logbookAccess = [Permission::Fahrer, Permission::FahrtenbuchVerwalten];
$router->get('/fahrtenbuch', $auth->guard($logbookAccess, [$logbookController, 'index']));
$router->get('/fahrtenbuch/neu', $auth->guard($logbookAccess, [$logbookController, 'create']));
$router->get('/fahrtenbuch/fahrtenbuch.pdf', $auth->guard($logbookAccess, [$logbookController, 'exportPdf']));
$router->post('/fahrtenbuch', $auth->guard($logbookAccess, [$logbookController, 'store']));
$router->get('/fahrtenbuch/veranstaltungen', $auth->guard($logbookAccess, [$logbookController, 'events']));
$router->get('/fahrtenbuch/veranstaltungen/{id}/orte', $auth->guard($logbookAccess, [$logbookController, 'rentalOptions']));
$router->get('/fahrtenbuch/strecke', $auth->guard($logbookAccess, [$logbookController, 'distance']));
$router->get('/fahrtenbuch/{id}/bearbeiten', $auth->guard($logbookAccess, [$logbookController, 'edit']));
$router->post('/fahrtenbuch/{id}', $auth->guard($logbookAccess, [$logbookController, 'update']));
$router->post('/fahrtenbuch/{id}/loeschen', $auth->guard($logbookAccess, [$logbookController, 'destroy']));
$router->post('/fahrtenbuch/{id}/freigeben', $auth->guard(Permission::FahrtenbuchVerwalten, [$logbookController, 'approve']));
$router->post('/fahrtenbuch/{id}/ablehnen', $auth->guard(Permission::FahrtenbuchVerwalten, [$logbookController, 'reject']));
$router->get('/fahrtenbuch/fahrzeug/{id}/kilometerstand', $auth->guard($logbookAccess, [$logbookController, 'odometerForm']));
$router->post('/fahrtenbuch/fahrzeug/{id}/kilometerstand', $auth->guard($logbookAccess, [$logbookController, 'odometerCheck']));
$router->post('/fahrtenbuch/fahrzeug/{id}/luecke', $auth->guard($logbookAccess, [$logbookController, 'reportGap']));
$router->post('/fahrtenbuch/{id}/wiederherstellen', $auth->guard(Permission::FahrtenbuchVerwalten, [$logbookController, 'restore']));
$router->get('/einstellungen/fahrtenbuch', $auth->guard(Permission::Administration, [$logbookController, 'settingsForm']));
$router->post('/einstellungen/fahrtenbuch', $auth->guard(Permission::Administration, [$logbookController, 'saveSettings']));
// QR capture of the logbook (migration 185): /fahrt/* is public (login is checked inside).
$logbookQrController = new \App\Infrastructure\Http\Controllers\LogbookQrController($commandBus, $vehicleRepository, $userRepository, $rentalRepository, $logbookEntryRepository, $logbookLocationResolver, $logbookExternalEvents, $logbookThrottle, $localInstance);
$router->get('/fahrt/{token}', [$logbookQrController, 'show']);
$router->post('/fahrt/{token}/kilometerstand', [$logbookQrController, 'odometer']);
$router->get('/fahrt/{token}/erfassen', [$logbookQrController, 'form']);
$router->post('/fahrt/{token}/erfassen', [$logbookQrController, 'store']);
$router->get('/fahrt/{token}/veranstaltungen', [$logbookQrController, 'events']);
$router->get('/fahrt/{token}/veranstaltungen/{rentalId}/orte', [$logbookQrController, 'rentalOptions']);
$router->get('/fahrzeuge/{id}/fahrtenbuch/qr', $auth->guard(Permission::FahrtenbuchVerwalten, [$logbookQrController, 'printPage']));
$router->post('/fahrzeuge/{id}/fahrtenbuch/qr-neu', $auth->guard(Permission::FahrtenbuchVerwalten, [$logbookQrController, 'regenerate']));
$router->get('/fahrzeuge/{id}/fahrtenbuch', $auth->guard(Permission::FahrtenbuchVerwalten, [$vehicleController, 'logbook']));
$router->post('/fahrzeuge/{id}/fahrtenbuch', $auth->guard(Permission::FahrtenbuchVerwalten, [$vehicleController, 'saveLogbook']));

// Gutscheine: Verwaltung (Anlegen/Bearbeiten/Löschen) ist Administration
// vorbehalten (finanziell sensibel), die Einlösung einem Gutscheins bei
// einer konkreten Vermietung läuft dagegen über die normalen
// Vermietungs-Routen unter Permission::AusgabeRuecknahme, siehe unten.
$router->get('/gutscheine', $auth->guard(Permission::Administration, [$voucherController, 'index']));
$router->get('/gutscheine/neu', $auth->guard(Permission::Administration, [$voucherController, 'create']));
$router->post('/gutscheine', $auth->guard(Permission::Administration, [$voucherController, 'store']));
$router->get('/gutscheine/{id}/bearbeiten', $auth->guard(Permission::Administration, [$voucherController, 'edit']));
$router->post('/gutscheine/{id}', $auth->guard(Permission::Administration, [$voucherController, 'update']));
$router->post('/gutscheine/{id}/loeschen', $auth->guard(Permission::Administration, [$voucherController, 'destroy']));

$router->get('/veranstaltungsorte', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'index']));
// Live-Suche (JSON) für das Veranstaltungsort-Freitextfeld in Angebots-/
// Rechnungs-/Auftragsbestätigungs-/Vermietungsformularen — `null`-
// Permission, siehe Begründung bei '/hersteller/suche' oben.
$router->get('/veranstaltungsorte/suche', $auth->guard(null, [$venueController, 'search']));
$router->get('/veranstaltungsorte/neu', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'create']));
$router->post('/veranstaltungsorte', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'store']));
$router->get('/veranstaltungsorte/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'edit']));
$router->post('/veranstaltungsorte/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'update']));
$router->post('/veranstaltungsorte/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'destroy']));
$router->post('/veranstaltungsorte/{id}/bilder', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'addImages']));
$router->get('/veranstaltungsorte/{id}/bilder/{imageId}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'showImage']));
$router->post('/veranstaltungsorte/{id}/bilder/{imageId}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'updateImage']));
$router->post('/veranstaltungsorte/{id}/bilder/{imageId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'deleteImage']));
$router->post('/veranstaltungsorte/{id}/stromanschluesse', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'addPowerConnection']));
$router->post('/veranstaltungsorte/{id}/stromanschluesse/{connectionId}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'updatePowerConnection']));
$router->post('/veranstaltungsorte/{id}/stromanschluesse/{connectionId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'deletePowerConnection']));
$router->post('/veranstaltungsorte/{id}/buehnen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'addStage']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'updateStage']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'deleteStage']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}/riser', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'addRiser']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}/riser/{riserId}', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'updateRiser']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}/riser/{riserId}/position', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'moveRiser']));
$router->post('/veranstaltungsorte/{id}/buehnen/{stageId}/riser/{riserId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$venueController, 'deleteRiser']));

// Inventory counts (migration 202). Static paths before /inventuren/{id}.
$router->get('/inventuren', $auth->guard(Permission::Inventur, [$inventoryCountController, 'index']));
$router->post('/inventuren', $auth->guard(Permission::Inventur, [$inventoryCountController, 'store']));
$router->get('/inventuren/lange-nicht-gesehen', $auth->guard(Permission::Inventur, [$inventoryCountController, 'notSeen']));
$router->get('/inventuren/{id}', $auth->guard(Permission::Inventur, [$inventoryCountController, 'show']));
$router->get('/inventuren/{id}/erfassen', $auth->guard(Permission::Inventur, [$inventoryCountController, 'scan']));
$router->post('/inventuren/{id}/scans', $auth->guard(Permission::Inventur, [$inventoryCountController, 'recordScans']));
$router->get('/inventuren/{id}/stand', $auth->guard(Permission::Inventur, [$inventoryCountController, 'state']));
$router->post('/inventuren/{id}/abschliessen', $auth->guard(Permission::Inventur, [$inventoryCountController, 'close']));
$router->post('/inventuren/{id}/abbrechen', $auth->guard(Permission::Inventur, [$inventoryCountController, 'cancel']));
// Writing off and reinstating additionally check the retirement rights in the controller.
$router->post('/inventuren/{id}/erledigen', $auth->guard(Permission::Inventur, [$inventoryCountController, 'resolve']));
$router->get('/inventuren/{id}/protokoll.csv', $auth->guard(Permission::Inventur, [$inventoryCountController, 'exportCsv']));
$router->get('/inventuren/{id}/drucken', $auth->guard(Permission::Inventur, [$inventoryCountController, 'printView']));
$router->post('/einstellungen/inventur', $auth->guard(Permission::Administration, [$inventoryCountController, 'saveSettings']));
$router->get('/lagerorte', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'index']));
$router->get('/lagerorte/neu', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'create']));
$router->post('/lagerorte', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'store']));
$router->get('/lagerorte/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'edit']));
$router->post('/lagerorte/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'update']));
$router->post('/lagerorte/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$warehouseController, 'destroy']));

// Siehe /kunden/suche bzw. /artikel/suche für die identische Begründung
// (Permission::null statt AusgabeRuecknahme) — die Live-Suche für die
// Veranstaltungs-Verknüpfung auf Rechnungen (invoices/form.php) darf von
// jedem angemeldeten Benutzer genutzt werden, unabhängig von dessen
// Rechten in der Vermietungsverwaltung selbst. Vor den {id}-Routen
// platziert, damit "suche" nicht als {id} interpretiert wird.
$router->get('/veranstaltungen/suche', $auth->guard(null, [$rentalController, 'search']));
$router->get('/veranstaltungen/{id}/logistik', $auth->guard(null, [$rentalController, 'logistics']));
$router->get('/veranstaltungen', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'index']));
$router->get('/veranstaltungen/neu', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'create']));
$router->post('/veranstaltungen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'store']));
$router->get('/veranstaltungen/{id}', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'show']));
$router->get('/veranstaltungen/{id}/packliste.pdf', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'exportPackingListPdf']));
$router->post('/veranstaltungen/{id}/packliste/email', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'emailPackingListPdf']));
$router->get('/veranstaltungen/{id}/versicherungsliste', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'show']));
$router->get('/veranstaltungen/{id}/versicherungsliste.csv', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'exportCsv']));
$router->get('/veranstaltungen/{id}/versicherungsliste.pdf', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'exportPdf']));
$router->post('/veranstaltungen/{id}/versicherungsliste/ki-schaetzen', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'estimateMissing']));
$router->post('/veranstaltungen/{id}/versicherungsliste/fahrzeuge', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'addVehicle']));
$router->post('/veranstaltungen/{id}/versicherungsliste/fahrzeuge/{vehicleId}/entfernen', $auth->guard(Permission::AusgabeRuecknahme, [$insuranceListController, 'removeVehicle']));
$router->post('/veranstaltungen/{id}/rechnung-erstellen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'createInvoice']));
$router->get('/veranstaltungen/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'edit']));
$router->post('/veranstaltungen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'update']));
$router->post('/veranstaltungen/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'destroy']));
$router->post('/veranstaltungen/{id}/logistik', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'updateLogistics']));
// Route planning (migration 178)
$tourRouteController = new \App\Infrastructure\Http\Controllers\TourRouteController($commandBus, $queryBus, $plannedVehicleRepository, $vehicleRepository, $tourRepository, $routingSettingsRepository, $rentalRepository, $openRouteServiceClient, $tourTravelCostCalculator);
$router->post('/einstellungen/routenplanung/test', $auth->guard(Permission::Administration, [$tourRouteController, 'testSettings']));
$router->get('/veranstaltungen/{id}/tour/route.json', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'data']));
$router->get('/veranstaltungen/{id}/tour/route', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'show']));
$router->post('/veranstaltungen/{id}/tour/route/profil', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'setProfile']));
$router->post('/veranstaltungen/{id}/tour/route/fahrzeuge', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'addVehicle']));
$router->post('/veranstaltungen/{id}/tour/route/fahrzeuge/{plannedId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'removeVehicle']));
$router->get('/einstellungen/routenplanung', $auth->guard(Permission::Administration, [$tourRouteController, 'editSettings']));
$router->post('/einstellungen/routenplanung', $auth->guard(Permission::Administration, [$tourRouteController, 'updateSettings']));
$router->get('/einstellungen/fahrzeuge', $auth->guard(Permission::Administration, [$vehicleSettingsController, 'edit']));
$router->post('/einstellungen/fahrzeuge', $auth->guard(Permission::Administration, [$vehicleSettingsController, 'update']));
// Tours (migration 177)
$tourController = new \App\Infrastructure\Http\Controllers\TourController($commandBus, $queryBus, $tourRepository, new \App\Infrastructure\Pdf\TourLoadListPdfGenerator(), $rentalRepository, $customerRepository);
$router->get('/touren', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'index']));
$router->post('/veranstaltungen/{id}/tour', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'make']));
$router->post('/veranstaltungen/{id}/tour/aufloesen', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'revert']));
$router->get('/veranstaltungen/{id}/tour', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'show']));
$router->get('/veranstaltungen/{id}/tour/stops/neu', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'stopForm']));
$router->post('/veranstaltungen/{id}/tour/stops', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'saveStop']));
$router->post('/veranstaltungen/{id}/tour/material', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'applyMaterial']));
$router->post('/veranstaltungen/{id}/tour/material/{itemId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'deleteItem']));
$router->post('/veranstaltungen/{id}/tour/crew', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'applyCrew']));
$router->post('/veranstaltungen/{id}/tour/crew/{deviationId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'deleteCrewDeviation']));
$router->get('/veranstaltungen/{id}/tour/ladeliste', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'loadList']));
$router->get('/veranstaltungen/{id}/tour/ladeliste.pdf', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'loadListPdf']));
$router->get('/tour-stops/{stopId}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'stopForm']));
$router->post('/tour-stops/{stopId}', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'saveStop']));
$router->post('/tour-stops/{stopId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'deleteStop']));
$router->post('/tour-stops/{stopId}/minutenprogramm', $auth->guard(Permission::AusgabeRuecknahme, [$tourController, 'createMinuteProgram']));
$router->post('/tour-stops/{stopId}/km-abrechnung', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'setLegBilling']));
$router->post('/tour-stops/{stopId}/km', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'setLegKilometers']));
$router->post('/veranstaltungen/{id}/tour/route/fahrtkosten', $auth->guard(Permission::AusgabeRuecknahme, [$tourRouteController, 'setTravelCosts']));
// Recurring events (migration 176)
$rentalSeriesController = new \App\Infrastructure\Http\Controllers\RentalSeriesController($commandBus, $queryBus, $rentalRepository, $rentalSeriesRepository);
$router->get('/serien', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'index']));
$router->get('/veranstaltungen/{id}/serie/neu', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'create']));
$router->post('/veranstaltungen/{id}/serie/vorschau', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'preview']));
$router->post('/veranstaltungen/{id}/serie', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'store']));
$router->post('/veranstaltungen/{id}/serie/loesen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'detach']));
$router->get('/veranstaltungen/{id}/serie/uebernehmen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'copyForm']));
$router->post('/veranstaltungen/{id}/serie/uebernehmen/vorschau', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'copyPreview']));
$router->post('/veranstaltungen/{id}/serie/uebernehmen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'copy']));
$router->get('/serien/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'show']));
$router->post('/serien/{id}/verlaengern', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'extend']));
$router->get('/serien/{id}/rhythmus', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'editRule']));
$router->post('/serien/{id}/rhythmus', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'updateRule']));
$router->post('/serien/{id}/beenden', $auth->guard(Permission::AusgabeRuecknahme, [$rentalSeriesController, 'end']));

$router->post('/veranstaltungen/{id}/artikel', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'addItem']));
$router->post('/veranstaltungen/{id}/artikel/mehrere', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'addItems']));
$router->post('/veranstaltungsposten/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'updateItem']));
$router->post('/veranstaltungsposten/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'deleteItem']));
$router->post('/veranstaltungssets/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'removeSetBooking']));
$router->post('/veranstaltungsbundles/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'removeBundle']));

$router->get('/veranstaltungen/{id}/ausgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'checklist']));
$router->post('/veranstaltungen/{id}/ausgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'issueItem']));
$router->post('/veranstaltungen/{id}/routine-wartungen-bestaetigen', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$routineMaintenanceController, 'confirmAtIssue']));
$router->post('/veranstaltungen/{id}/pruefungen-bestaetigen', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'confirmInspections']));
$router->post('/veranstaltungen/{id}/pruefungen-freigeben', $auth->guard(Permission::Administration, [$rentalController, 'releaseInspections']));
$router->post('/ausgaben/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'unissueItem']));
$router->post('/veranstaltungen/{id}/zubehoer-pruefung', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'confirmAccessories']));
$router->post('/veranstaltungen/{id}/vor-ausgabe-pruefung', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'confirmPreIssueChecks']));
$router->post('/veranstaltungen/{id}/vermietbedingungen-unterschrift', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'signTerms']));
$router->post('/veranstaltungen/{id}/ausweispruefung', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'confirmIdChecked']));

$router->get('/veranstaltungen/{id}/rueckgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'returnChecklist']));
// Techniker & Gewerke (Migration 134)
$router->post('/veranstaltungen/{id}/gewerke', $auth->guard(Permission::AusgabeRuecknahme, [$rentalTechnicianController, 'setTrades']));
// Veranstaltungs-Audio (Migration 135): Verwaltung je Veranstaltung, Live-Oberfläche, Einstellungen, Abspielgeräte-API
$eaManage = [Permission::AusgabeRuecknahme, Permission::Minutenprogramme];
$eaLive = [Permission::AusgabeRuecknahme, Permission::Minutenprogramme, Permission::Techniker];
$router->get('/veranstaltungen/{id}/audio', $auth->guard($eaManage, [$eventAudioController, 'show']));
$router->post('/veranstaltungen/{id}/audio/dateien', $auth->guard($eaManage, [$eventAudioController, 'upload']));
$router->get('/veranstaltungen/{id}/audio/dateien/{fileId}', $auth->guard($eaManage, [$eventAudioController, 'stream']));
$router->post('/veranstaltungen/{id}/audio/dateien/{fileId}', $auth->guard($eaManage, [$eventAudioController, 'updateFile']));
$router->post('/veranstaltungen/{id}/audio/dateien/{fileId}/loeschen', $auth->guard($eaManage, [$eventAudioController, 'deleteFile']));
$router->post('/veranstaltungen/{id}/audio/einstellungen', $auth->guard($eaManage, [$eventAudioController, 'saveSettings']));
$router->post('/veranstaltungen/{id}/audio/kopplungscode', $auth->guard($eaManage, [$eventAudioController, 'createPairingCode']));
$router->post('/veranstaltungen/{id}/audio/zugaenge', $auth->guard($eaManage, [$eventAudioController, 'createLogin']));
$router->post('/veranstaltungen/{id}/audio/zugaenge/{loginId}', $auth->guard($eaManage, [$eventAudioController, 'updateLogin']));
$router->post('/veranstaltungen/{id}/audio/zugaenge/{loginId}/loeschen', $auth->guard($eaManage, [$eventAudioController, 'deleteLogin']));
$router->post('/veranstaltungen/{id}/audio/logo', $auth->guard($eaManage, [$eventAudioController, 'uploadLogo']));
$router->post('/veranstaltungen/{id}/audio/logo/loeschen', $auth->guard($eaManage, [$eventAudioController, 'deleteLogo']));
$router->get('/veranstaltungen/{id}/audio/logo', $auth->guard($eaManage, [$eventAudioController, 'logo']));
$router->post('/veranstaltungen/{id}/audio/planung', $auth->guard($eaManage, [$eventAudioController, 'schedule']));
$router->post('/veranstaltungen/{id}/audio/planung/{scheduleId}/loeschen', $auth->guard($eaManage, [$eventAudioController, 'cancelSchedule']));
$router->post('/veranstaltungen/{id}/audio/erneut/{requestId}', $auth->guard($eaManage, [$eventAudioController, 'replay']));
$router->post('/veranstaltungen/{id}/audio/planung/{scheduleId}/erneut', $auth->guard($eaManage, [$eventAudioController, 'replay']));
$router->post('/veranstaltungen/{id}/live/erneut/{requestId}', $auth->guard($eaLive, [$eventAudioLiveController, 'userReplay']));
$router->post('/veranstaltungen/{id}/live/planung/{scheduleId}/erneut', $auth->guard($eaLive, [$eventAudioLiveController, 'userReplay']));
$router->post('/veranstaltungen/{id}/live/uebersetzen', $auth->guard($eaLive, [$eventAudioLiveController, 'userTranslate']));
$router->post('/veranstaltungen/{id}/live/hochladen', $auth->guard($eaLive, [$eventAudioLiveController, 'userUpload']));
$router->post('/veranstaltungen/{id}/live/planen', $auth->guard($eaLive, [$eventAudioLiveController, 'userSchedule']));
$router->post('/veranstaltungen/{id}/live/planung/{scheduleId}/loeschen', $auth->guard($eaLive, [$eventAudioLiveController, 'userCancelSchedule']));
$router->get('/veranstaltungen/{id}/live', $auth->guard($eaLive, [$eventAudioLiveController, 'userPage']));
$router->get('/veranstaltungen/{id}/live/status', $auth->guard($eaLive, [$eventAudioLiveController, 'userStatus']));
$router->post('/veranstaltungen/{id}/live/abspielen', $auth->guard($eaLive, [$eventAudioLiveController, 'userPlay']));
$router->post('/veranstaltungen/{id}/live/abbrechen/{requestId}', $auth->guard($eaLive, [$eventAudioLiveController, 'userCancel']));
$router->post('/veranstaltungen/{id}/live/nachricht', $auth->guard($eaLive, [$eventAudioLiveController, 'userSendMessage']));
$router->post('/veranstaltungen/{id}/live/nachricht/{messageId}/zurueckziehen', $auth->guard($eaLive, [$eventAudioLiveController, 'userCloseMessage']));
// Veranstalter-Zugänge: bewusst ohne AuthGuard (eigene Anmeldung, siehe EventAudioLiveController)
$router->get('/live/login', [$eventAudioLiveController, 'loginForm']);
$router->post('/live/login', [$eventAudioLiveController, 'login']);
$router->post('/live/abmelden', [$eventAudioLiveController, 'logout']);
$router->get('/live/{id}', [$eventAudioLiveController, 'organizerPage']);
$router->get('/live/{id}/logo', [$eventAudioLiveController, 'organizerLogo']);
$router->get('/live/{id}/status', [$eventAudioLiveController, 'organizerStatus']);
$router->post('/live/{id}/abspielen', [$eventAudioLiveController, 'organizerPlay']);
$router->post('/live/{id}/abbrechen/{requestId}', [$eventAudioLiveController, 'organizerCancel']);
$router->post('/live/{id}/planen', [$eventAudioLiveController, 'organizerSchedule']);
$router->post('/live/{id}/hochladen', [$eventAudioLiveController, 'organizerUpload']);
$router->post('/live/{id}/uebersetzen', [$eventAudioLiveController, 'organizerTranslate']);
$router->post('/live/{id}/erneut/{requestId}', [$eventAudioLiveController, 'organizerReplay']);
$router->post('/live/{id}/planung/{scheduleId}/erneut', [$eventAudioLiveController, 'organizerReplay']);
$router->post('/live/{id}/planung/{scheduleId}/loeschen', [$eventAudioLiveController, 'organizerCancelSchedule']);
$router->post('/live/{id}/nachricht', [$eventAudioLiveController, 'organizerSendMessage']);
$router->post('/live/{id}/nachricht/{messageId}/zurueckziehen', [$eventAudioLiveController, 'organizerCloseMessage']);
$router->get('/einstellungen/veranstaltungs-audio', $auth->guard(Permission::Administration, [$audioSettingsController, 'index']));
$router->post('/einstellungen/veranstaltungs-audio', $auth->guard(Permission::Administration, [$audioSettingsController, 'saveSettings']));
$router->get('/einstellungen/veranstaltungs-audio/gong', $auth->guard(Permission::Administration, [$audioSettingsController, 'gong']));
$router->post('/einstellungen/veranstaltungs-audio/gong', $auth->guard(Permission::Administration, [$audioSettingsController, 'uploadGong']));
$router->post('/einstellungen/veranstaltungs-audio/gong/entfernen', $auth->guard(Permission::Administration, [$audioSettingsController, 'resetGong']));
$router->post('/einstellungen/veranstaltungs-audio/geraete', $auth->guard(Permission::Administration, [$audioSettingsController, 'storePlayer']));
$router->post('/einstellungen/veranstaltungs-audio/geraete/{id}', $auth->guard(Permission::Administration, [$audioSettingsController, 'updatePlayer']));
$router->post('/einstellungen/veranstaltungs-audio/geraete/{id}/token', $auth->guard(Permission::Administration, [$audioSettingsController, 'regenerateToken']));
$router->post('/einstellungen/veranstaltungs-audio/geraete/{id}/loeschen', $auth->guard(Permission::Administration, [$audioSettingsController, 'deletePlayer']));
// Abspielgerät (Raspberry Pi): Bearer-Token, kein Session-/CSRF-Schutz (siehe Router::CSRF_EXEMPT_PREFIXES)
$router->post('/api/player/v1/pair', [$audioPlayerApiController, 'pair']);
$router->get('/api/player/v1/state', [$audioPlayerApiController, 'state']);
$router->post('/api/player/v1/requests/{id}/status', [$audioPlayerApiController, 'reportStatus']);
$router->get('/api/player/v1/requests/{id}/recording', [$audioPlayerApiController, 'recording']);
$router->get('/api/player/v1/files/{id}', [$audioPlayerApiController, 'file']);
$router->get('/api/player/v1/gong', [$audioPlayerApiController, 'gong']);
$router->get('/techniker/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$technicianController, 'show']));
$router->post('/veranstaltungen/{id}/techniker', $auth->guard(Permission::AusgabeRuecknahme, [$rentalTechnicianController, 'assign']));
$router->post('/veranstaltungs-techniker/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$rentalTechnicianController, 'update']));
$router->post('/veranstaltungs-techniker/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalTechnicianController, 'remove']));
$router->post('/veranstaltungs-techniker/{id}/benachrichtigen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalTechnicianController, 'notify']));
$router->post('/veranstaltungs-techniker/{id}/antwort', $auth->guard(Permission::Techniker, [$rentalTechnicianController, 'respond']));
$router->get('/veranstaltungen/{id}/rma', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalTechnicianController, 'rmaForm']));
$router->post('/veranstaltungen/{id}/rma', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalTechnicianController, 'storeRma']));
$router->post('/veranstaltungen/{id}/rueckgabe', $auth->guard([Permission::AusgabeRuecknahme, Permission::Techniker], [$rentalController, 'returnItem']));

// Power planning: input power, plug assignments, load per phase and re-plugging suggestions (migration 159).
$router->get('/veranstaltungen/{id}/strom', $auth->guard(Permission::AusgabeRuecknahme, [$rentalPowerPlanController, 'show']));
$router->post('/veranstaltungen/{id}/strom', $auth->guard(Permission::AusgabeRuecknahme, [$rentalPowerPlanController, 'save']));
$router->post('/veranstaltungen/{id}/strom/vorschlaege', $auth->guard(Permission::AusgabeRuecknahme, [$rentalPowerPlanController, 'applySuggestions']));

// Beladungsliste: Zuordnung ausgegebener Posten zu Fahrzeugen inkl.
// Anhänger-Zugfahrzeug-Zuordnung und Überladungs-Berechnung (siehe
// GetRentalLoadingListHandler/VehicleLoadCalculator).
$router->get('/veranstaltungen/{id}/beladung', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'loadingList']));
$router->post('/veranstaltungen/{id}/beladung/zuordnen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'assignVehicleLoad']));
$router->post('/veranstaltungen/{id}/beladung/entfernen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'removeVehicleLoad']));
$router->post('/veranstaltungen/{id}/beladung/zugfahrzeug', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'setVehicleTow']));
$router->post('/veranstaltungen/{id}/beladung/zugfahrzeug/entfernen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'removeVehicleTow']));

$router->post('/veranstaltungen/{id}/gutschein', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'redeemVoucher']));
$router->post('/veranstaltungen/{id}/gutschein/entfernen', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'removeVoucherRedemption']));
$router->post('/veranstaltungen/{id}/hinweisdokumente/senden', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'sendNoticeDocuments']));

$router->post('/veranstaltungen/{id}/kundencheckliste/link', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'issueCustomerChecklistLink']));
$router->post('/veranstaltungen/{id}/kundencheckliste/link/erneuern', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'regenerateCustomerChecklistLink']));
$router->post('/veranstaltungen/{id}/kundencheckliste/senden', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'emailCustomerChecklistLink']));

// Minutenprogramme (Ablaufpläne) einer Veranstaltung, siehe App\Domain\MinuteProgram.
$router->get('/veranstaltungen/{rentalId}/minutenprogramme/neu', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'create']));
$router->post('/veranstaltungen/{rentalId}/minutenprogramme', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'store']));
$router->get('/minutenprogramme/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'show']));
$router->get('/minutenprogramme/{id}/bearbeiten', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'edit']));
$router->post('/minutenprogramme/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'update']));
$router->post('/minutenprogramme/{id}/loeschen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'destroy']));
$router->post('/minutenprogramme/{id}/verzoegerung', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'setDelay']));
$router->get('/minutenprogramme/{id}/vollbild', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'fullscreen']));
$router->get('/minutenprogramme/{id}/countdown.json', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'countdown']));
// Ablauf am FOH (Migration 158): wie die Live-Audio-Oberfläche auch für eingeplante Techniker.
$fohAccess = [Permission::AusgabeRuecknahme, Permission::Minutenprogramme, Permission::Techniker];
$router->get('/minutenprogramme/{id}/foh', $auth->guard($fohAccess, [$minuteProgramFohController, 'userPage']));
$router->get('/minutenprogramme/{id}/foh/status', $auth->guard($fohAccess, [$minuteProgramFohController, 'userStatus']));
$router->post('/minutenprogramme/{id}/foh/{action}', $auth->guard($fohAccess, [$minuteProgramFohController, 'userAction']));
$router->post('/minutenprogramme/{id}/foh/{action}/{itemId}', $auth->guard($fohAccess, [$minuteProgramFohController, 'userAction']));
$router->post('/minutenprogramme/{id}/punkte', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'addItem']));
$router->post('/minutenprogramm-punkte/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'updateItem']));
$router->post('/minutenprogramm-punkte/{id}/loeschen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'deleteItem']));
$router->post('/minutenprogramm-punkte/{id}/verschieben', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'moveItem']));
$router->post('/minutenprogramme/{id}/als-vorlage-speichern', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'saveAsTemplate']));
$router->post('/minutenprogramme/{id}/freigabe-links', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'createShareLink']));
$router->post('/freigabe-links/{id}/widerrufen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramController, 'revokeShareLink']));

// Minutenprogramm-Vorlagen (Stammdaten, unabhängig von einer konkreten Veranstaltung).
$router->get('/minutenprogramm-vorlagen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'index']));
$router->get('/minutenprogramm-vorlagen/neu', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'create']));
$router->post('/minutenprogramm-vorlagen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'store']));
$router->get('/minutenprogramm-vorlagen/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'show']));
$router->get('/minutenprogramm-vorlagen/{id}/bearbeiten', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'edit']));
$router->post('/minutenprogramm-vorlagen/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'update']));
$router->post('/minutenprogramm-vorlagen/{id}/loeschen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'destroy']));
$router->post('/minutenprogramm-vorlagen/{id}/punkte', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'addItem']));
$router->post('/minutenprogramm-vorlagen-punkte/{id}', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'updateItem']));
$router->post('/minutenprogramm-vorlagen-punkte/{id}/loeschen', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'deleteItem']));
$router->post('/minutenprogramm-vorlagen-punkte/{id}/verschieben', $auth->guard(Permission::Minutenprogramme, [$minuteProgramTemplateController, 'moveItem']));

$router->get('/angebote', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'index']));
$router->get('/angebote/neu', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'create']));
$router->post('/angebote', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'store']));
$router->get('/angebote/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'show']));
$router->get('/angebote/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'edit']));
$router->post('/angebote/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'update']));
$router->post('/angebote/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'destroy']));
$router->post('/angebote/{id}/versendet', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'markSent']));
$router->post('/angebote/{id}/angenommen', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'markAccepted']));
$router->post('/angebote/{id}/abgelehnt', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'markDeclined']));
$router->post('/angebote/{id}/umwandeln', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'convertToRental']));
$router->get('/angebote/{id}/angebot.pdf', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'exportPdf']));
$router->post('/angebote/{id}/email', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'emailPdf']));
$router->post('/angebote/{id}/rechnung-erstellen', $auth->guard(Permission::AusgabeRuecknahme, [$offerController, 'createInvoice']));
$router->post('/angebote/{id}/auftragsbestaetigung-erstellen', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'createFromOffer']));
// Online offer acceptance (Migration 205)
$router->post('/angebote/{id}/online-annahme/link/erneuern', $auth->guard(Permission::AusgabeRuecknahme, [$offerOnlineAcceptanceController, 'regenerateLink']));
$router->post('/angebote/{id}/online-annahme/aktivieren', $auth->guard(Permission::AusgabeRuecknahme, [$offerOnlineAcceptanceController, 'enable']));
$router->post('/angebote/{id}/online-annahme/deaktivieren', $auth->guard(Permission::AusgabeRuecknahme, [$offerOnlineAcceptanceController, 'disable']));

$router->get('/auftragsbestaetigungen', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'index']));
$router->get('/auftragsbestaetigungen/neu', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'create']));
$router->post('/auftragsbestaetigungen', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'store']));
$router->get('/auftragsbestaetigungen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'show']));
$router->get('/auftragsbestaetigungen/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'edit']));
$router->post('/auftragsbestaetigungen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'update']));
$router->post('/auftragsbestaetigungen/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'destroy']));
$router->post('/auftragsbestaetigungen/{id}/versendet', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'markSent']));
$router->post('/auftragsbestaetigungen/{id}/bestaetigt', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'markConfirmed']));
$router->post('/auftragsbestaetigungen/{id}/storniert', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'markCancelled']));
$router->get('/auftragsbestaetigungen/{id}/auftragsbestaetigung.pdf', $auth->guard(Permission::AusgabeRuecknahme, [$orderConfirmationController, 'exportPdf']));

$router->get('/rechnungen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'index']));
$router->get('/rechnungen/neu', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'create']));
$router->post('/rechnungen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'store']));
$router->get('/rechnungen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'show']));
// Travel costs of tours on offers, order confirmations and invoices (migration 182).
$documentTravelCostController = new \App\Infrastructure\Http\Controllers\DocumentTravelCostController($documentTravelCostService);
foreach (\App\Domain\TravelCost\TravelCostDocumentType::cases() as $travelCostType) {
    $travelCostPath = '/' . $travelCostType->pathSegment() . '/{id}/fahrtkosten';
    $router->get($travelCostPath, $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->edit($r, $travelCostType)));
    $router->post($travelCostPath, $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->save($r, $travelCostType)));
    $router->get($travelCostPath . '/auswahl', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->choices($r, $travelCostType)));
    $router->post($travelCostPath . '/uebernehmen', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->import($r, $travelCostType)));
    $router->post($travelCostPath . '/hinweis', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->estimateNote($r, $travelCostType)));
    $router->post($travelCostPath . '/aus-tour', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->importFromTour($r, $travelCostType)));
    $router->post($travelCostPath . '/darstellung', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->setMode($r, $travelCostType)));
    $router->post($travelCostPath . '/entfernen', $auth->guard(Permission::AusgabeRuecknahme, static fn (\App\Infrastructure\Http\Request $r) => $documentTravelCostController->remove($r, $travelCostType)));
}

$router->get('/rechnungen/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'edit']));
$router->post('/rechnungen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'update']));
$router->post('/rechnungen/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'destroy']));
$router->post('/rechnungen/{id}/versenden', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'markSent']));
$router->post('/rechnungen/{id}/bezahlt', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'markPaid']));
$router->post('/rechnungen/{id}/stornieren', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'markCancelled']));
$router->get('/rechnungen/{id}/pdf', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'exportPdf']));
$router->get('/rechnungen/{id}/xrechnung', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'exportXRechnung']));
$router->post('/rechnungen/{id}/email', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceController, 'emailPdf']));
$router->get('/zahlungsabgleich', $auth->guard(Permission::AusgabeRuecknahme, [$bankImportController, 'index']));
$router->post('/zahlungsabgleich/importieren', $auth->guard(Permission::AusgabeRuecknahme, [$bankImportController, 'import']));
$router->post('/zahlungsabgleich/bestaetigen', $auth->guard(Permission::AusgabeRuecknahme, [$bankImportController, 'confirm']));
$router->post('/zahlungsabgleich/abbrechen', $auth->guard(Permission::AusgabeRuecknahme, [$bankImportController, 'cancel']));
// Kontoführung (Migration 131)
$router->get('/konten', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'index']));
$router->get('/konten/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'show']));
$router->post('/konten/{id}/anfangsbestand', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'saveOpeningBalance']));
$router->post('/konten/{id}/buchungen', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'addTransaction']));
$router->post('/konten/{id}/beleg', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'bookReceipt']));
$router->post('/konten/{id}/rechnung', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'bookInvoice']));
$router->post('/konten/buchungen/{transactionId}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$accountController, 'deleteTransaction']));

$router->post('/rechnungen/{id}/mahnungen', $auth->guard(Permission::AusgabeRuecknahme, [$dunningController, 'store']));
// Rechnungskorrekturen / Stornorechnungen (Migration 121)
$router->get('/rechnungen/{id}/korrektur/neu', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'create']));
$router->post('/rechnungen/{id}/korrekturen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'store']));
$router->get('/rechnungskorrekturen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'index']));
$router->get('/rechnungskorrekturen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'show']));
$router->get('/rechnungskorrekturen/{id}/bearbeiten', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'edit']));
$router->post('/rechnungskorrekturen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'update']));
$router->post('/rechnungskorrekturen/{id}/ausstellen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'issue']));
$router->post('/rechnungskorrekturen/{id}/erledigt', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'settle']));
$router->post('/rechnungskorrekturen/{id}/loeschen', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'destroy']));
$router->get('/rechnungskorrekturen/{id}/pdf', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'exportPdf']));
$router->get('/rechnungskorrekturen/{id}/xrechnung', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'exportXRechnung']));
$router->post('/rechnungskorrekturen/{id}/email', $auth->guard(Permission::AusgabeRuecknahme, [$invoiceCorrectionController, 'emailPdf']));
$router->get('/mahnungen/{dunningId}/pdf', $auth->guard(Permission::AusgabeRuecknahme, [$dunningController, 'exportPdf']));
$router->post('/mahnungen/{dunningId}/email', $auth->guard(Permission::AusgabeRuecknahme, [$dunningController, 'emailPdf']));

$router->get('/belege', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'index']));
$router->get('/belege/posteingang', $auth->guard(Permission::Artikelverwaltung, [$receiptInboxController, 'index']));
$router->get('/belege/posteingang/anhaenge/{id}/download', $auth->guard(Permission::Artikelverwaltung, [$receiptInboxController, 'downloadAttachment']));
$router->get('/belege/posteingang/anhaenge/{id}/beleg-erstellen', $auth->guard(Permission::Artikelverwaltung, [$receiptInboxController, 'createReceipt']));
$router->post('/belege/posteingang/anhaenge/{id}/beleg-erstellen', $auth->guard(Permission::Artikelverwaltung, [$receiptInboxController, 'storeReceipt']));
$router->get('/belege/neu', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'create']));
$router->post('/belege', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'store']));
$router->get('/belege/{id}', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'show']));
$router->get('/belege/{id}/bearbeiten', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'edit']));
$router->post('/belege/{id}', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'update']));
$router->post('/belege/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'destroy']));
$router->post('/belege/{id}/bezahlt', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'markPaid']));
$router->post('/belege/{id}/offen', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'markOpen']));
$router->get('/belege/{id}/download', $auth->guard(Permission::Artikelverwaltung, [$receiptController, 'download']));
$router->post('/ausgaben/{id}/rueckgabe-rueckgaengig', $auth->guard(Permission::AusgabeRuecknahme, [$rentalController, 'undoReturnItem']));

$router->get('/kalender', $auth->guard(Permission::AusgabeRuecknahme, [$calendarController, 'index']));

// Berichte (nur Administration) — aktuell nur die Einnahmen-/Ausgabenübersicht.
$router->get('/berichte/einnahmen-ausgaben', $auth->guard(Permission::Administration, [$reportingController, 'incomeExpense']));
$router->get('/berichte/umsatzprognose', $auth->guard(Permission::Administration, [$reportingController, 'revenueForecast']));
$router->get('/berichte/abschreibungen', $auth->guard(Permission::Administration, [$reportingController, 'depreciation']));
$router->get('/berichte/abschreibungen.csv', $auth->guard(Permission::Administration, [$reportingController, 'depreciationCsv']));
// Contribution margin per event (migration 203).
$router->get('/berichte/deckungsbeitrag', $auth->guard(Permission::Administration, [$costingController, 'overview']));
$router->get('/berichte/deckungsbeitrag.csv', $auth->guard(Permission::Administration, [$costingController, 'overviewCsv']));
$router->get('/berichte/artikel-rentabilitaet', $auth->guard(Permission::Administration, [$articleProfitabilityController, 'index']));
$router->get('/berichte/artikel-rentabilitaet.csv', $auth->guard(Permission::Administration, [$articleProfitabilityController, 'csv']));
$router->get('/einstellungen/auswertungen', $auth->guard(Permission::Administration, [$costingController, 'editSettings']));
$router->post('/einstellungen/auswertungen', $auth->guard(Permission::Administration, [$costingController, 'updateSettings']));
// Work time: administrators for every technician, technicians for themselves (checked in the controller).
$router->post('/veranstaltungen/{id}/arbeitszeiten', $auth->guard([Permission::Administration, Permission::Techniker], [$costingController, 'recordWorkTime']));
$router->post('/arbeitszeiten/{id}/loeschen', $auth->guard([Permission::Administration, Permission::Techniker], [$costingController, 'deleteWorkTime']));
$router->post('/veranstaltungen/{id}/zusatzkosten', $auth->guard(Permission::Administration, [$costingController, 'addExtraCost']));
$router->post('/zusatzkosten/{id}/loeschen', $auth->guard(Permission::Administration, [$costingController, 'deleteExtraCost']));
$router->get('/einstellungen/umsatzziele', $auth->guard(Permission::Administration, [$revenueGoalSettingsController, 'edit']));
$router->post('/einstellungen/umsatzziele', $auth->guard(Permission::Administration, [$revenueGoalSettingsController, 'update']));
$router->post('/einstellungen/umsatzziele/{id}/loeschen', $auth->guard(Permission::Administration, [$revenueGoalSettingsController, 'delete']));
$router->get('/einstellungen/abschreibungen', $auth->guard(Permission::Administration, [$depreciationSettingsController, 'edit']));
$router->post('/einstellungen/abschreibungen', $auth->guard(Permission::Administration, [$depreciationSettingsController, 'update']));

// Benutzerverwaltung (nur Administration).
$router->get('/benutzer', $auth->guard(Permission::Administration, [$userController, 'index']));
$router->get('/benutzer/neu', $auth->guard(Permission::Administration, [$userController, 'create']));
$router->post('/benutzer', $auth->guard(Permission::Administration, [$userController, 'store']));
$router->get('/benutzer/{id}/bearbeiten', $auth->guard(Permission::Administration, [$userController, 'edit']));
$router->post('/benutzer/{id}', $auth->guard(Permission::Administration, [$userController, 'update']));
$router->post('/benutzer/{id}/loeschen', $auth->guard(Permission::Administration, [$userController, 'destroy']));
$router->get('/benutzer/{id}/passwort', $auth->guard(Permission::Administration, [$userController, 'showResetPassword']));
$router->post('/benutzer/{id}/passwort', $auth->guard(Permission::Administration, [$userController, 'resetPassword']));
$router->post('/benutzer/{id}/2fa-zuruecksetzen', $auth->guard(Permission::Administration, [$userController, 'resetTwoFactor']));
$router->get('/benutzer/{id}/sitzungen', $auth->guard(Permission::Administration, [$userController, 'showSessions']));
$router->post('/benutzer/{id}/sitzungen/{sessionId}/beenden', $auth->guard(Permission::Administration, [$userController, 'revokeSession']));
$router->post('/benutzer/{id}/sitzungen/alle-beenden', $auth->guard(Permission::Administration, [$userController, 'revokeAllSessions']));
$router->get('/benutzer/impersonationen', $auth->guard(Permission::Administration, [$userController, 'listImpersonations']));
// Audit log (migration 195): global page, export and hash chain check.
$router->get('/aenderungsprotokoll', $auth->guard(Permission::Aenderungsprotokoll, [$auditLogController, 'index']));
$router->post('/aenderungsprotokoll/export', $auth->guard(Permission::Aenderungsprotokoll, [$auditLogController, 'export']));
$router->post('/aenderungsprotokoll/pruefen', $auth->guard(Permission::Aenderungsprotokoll, [$auditLogController, 'verify']));
$router->post('/benutzer/{id}/impersonieren', $auth->guard(Permission::Administration, [$userController, 'startImpersonation']));
// Bewusst OHNE Permission::Administration: während einer laufenden
// Impersonation hat der aktuell wirksame Benutzer (der Zielbenutzer)
// möglicherweise gar kein Administration-Recht mehr. AuthGuard lässt diesen
// Pfad trotzdem durch, solange Session::isImpersonating() aktiv ist (siehe
// AuthGuard::IMPERSONATION_STOP_PATH).
$router->post('/benutzer/impersonation/beenden', $auth->guard(null, [$userController, 'stopImpersonation']));

// SMTP-Einstellungen (nur Administration).
$router->get('/einstellungen/smtp', $auth->guard(Permission::Administration, [$smtpSettingsController, 'edit']));
$router->post('/einstellungen/smtp', $auth->guard(Permission::Administration, [$smtpSettingsController, 'update']));
$router->post('/einstellungen/smtp/test', $auth->guard(Permission::Administration, [$smtpSettingsController, 'sendTest']));

// Mailserver-Einstellungen für den Beleg-Posteingang (nur Administration).
$router->get('/einstellungen/mailserver', $auth->guard(Permission::Administration, [$mailboxSettingsController, 'edit']));
$router->post('/einstellungen/mailserver', $auth->guard(Permission::Administration, [$mailboxSettingsController, 'update']));
$router->post('/einstellungen/mailserver/testen', $auth->guard(Permission::Administration, [$mailboxSettingsController, 'sendTest']));
$router->post('/einstellungen/mailserver/erlaubte-absender', $auth->guard(Permission::Administration, [$mailboxSettingsController, 'storeAllowedSender']));
$router->post('/einstellungen/mailserver/erlaubte-absender/{id}/loeschen', $auth->guard(Permission::Administration, [$mailboxSettingsController, 'destroyAllowedSender']));

// Push-Benachrichtigungs-Einstellungen (VAPID-Schlüssel/Absenderadresse, nur Administration).
$router->get('/einstellungen/push', $auth->guard(Permission::Administration, [$pushSettingsController, 'edit']));
$router->post('/einstellungen/push', $auth->guard(Permission::Administration, [$pushSettingsController, 'update']));

// Messenger-Einstellungen (WhatsApp Business/Telegram/Signal, nur Administration).
$router->get('/einstellungen/messenger', $auth->guard(Permission::Administration, [$messagingSettingsController, 'edit']));
$router->post('/einstellungen/messenger', $auth->guard(Permission::Administration, [$messagingSettingsController, 'update']));
$router->get('/einstellungen/bildoptimierung', $auth->guard(Permission::Administration, [$imageOptimizationSettingsController, 'edit']));
$router->post('/einstellungen/bildoptimierung', $auth->guard(Permission::Administration, [$imageOptimizationSettingsController, 'update']));
$router->post('/einstellungen/bildoptimierung/bestehende', $auth->guard(Permission::Administration, [$imageOptimizationSettingsController, 'optimizeExisting']));
$router->get('/einstellungen/ki-werbebilder', $auth->guard(Permission::Administration, [$aiAdImageSettingsController, 'edit']));
$router->get('/einstellungen/ki-werbebilder/modelle', $auth->guard(Permission::Administration, [$aiAdImageSettingsController, 'models']));
$router->post('/einstellungen/ki-werbebilder', $auth->guard(Permission::Administration, [$aiAdImageSettingsController, 'update']));
$router->post('/einstellungen/messenger/test/{channel}', $auth->guard(Permission::Administration, [$messagingSettingsController, 'testConnection']));
$router->get('/einstellungen/messenger-vorlagen', $auth->guard(Permission::Administration, [$messageTemplateSettingsController, 'index']));
$router->get('/einstellungen/messenger-vorlagen/{channel}/{key}', $auth->guard(Permission::Administration, [$messageTemplateSettingsController, 'edit']));
$router->post('/einstellungen/messenger-vorlagen/{channel}/{key}', $auth->guard(Permission::Administration, [$messageTemplateSettingsController, 'update']));
$router->post('/einstellungen/messenger-vorlagen/{channel}/{key}/zuruecksetzen', $auth->guard(Permission::Administration, [$messageTemplateSettingsController, 'reset']));

// E-Mail-Vorlagen (nur Administration).
$router->get('/einstellungen/email-vorlagen', $auth->guard(Permission::Administration, [$emailTemplateSettingsController, 'index']));
$router->get('/einstellungen/email-vorlagen/{key}', $auth->guard(Permission::Administration, [$emailTemplateSettingsController, 'edit']));
$router->post('/einstellungen/email-vorlagen/{key}', $auth->guard(Permission::Administration, [$emailTemplateSettingsController, 'update']));
$router->post('/einstellungen/email-vorlagen/{key}/zuruecksetzen', $auth->guard(Permission::Administration, [$emailTemplateSettingsController, 'reset']));

$router->get('/einstellungen', $auth->guard(Permission::Administration, [new \App\Infrastructure\Http\Controllers\SettingsOverviewController(), 'index']));
$router->get('/einstellungen/leitungen', $auth->guard(Permission::Administration, [$cableSettingsController, 'edit']));
// Settings › Prüfungen (migration 190)
$router->get('/einstellungen/kautionen-schaeden', $auth->guard(Permission::Administration, [$damageSettingsController, 'edit']));
$router->post('/einstellungen/kautionen-schaeden', $auth->guard(Permission::Administration, [$damageSettingsController, 'update']));
$router->post('/einstellungen/kautionen-schaeden/kautionen', $auth->guard(Permission::Administration, [$damageSettingsController, 'updateDeposits']));
$router->get('/einstellungen/pruefungen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'types']));
// Routine maintenance (migration 208): templates are article master data, the digest is an administrator setting.
$router->get('/einstellungen/routine-wartungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'templates']));
$router->post('/einstellungen/routine-wartungen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveTemplate']));
$router->get('/einstellungen/routine-wartungen/uebersicht', $auth->guard(Permission::Administration, [$routineMaintenanceController, 'digest']));
$router->post('/einstellungen/routine-wartungen/uebersicht', $auth->guard(Permission::Administration, [$routineMaintenanceController, 'saveDigest']));
$router->get('/einstellungen/routine-wartungen/{id}', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'template']));
$router->post('/einstellungen/routine-wartungen/{id}', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'saveTemplate']));
$router->post('/einstellungen/routine-wartungen/{id}/loeschen', $auth->guard(Permission::Artikelverwaltung, [$routineMaintenanceController, 'deleteTemplate']));
$router->post('/einstellungen/pruefungen/typen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'createType']));
$router->get('/einstellungen/pruefungen/regelungen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'regulations']));
$router->post('/einstellungen/pruefungen/regelungen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveRegulation']));
$router->get('/einstellungen/pruefungen/dienstleister', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'providers']));
$router->post('/einstellungen/pruefungen/dienstleister', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveProvider']));
$router->get('/einstellungen/pruefungen/pruefrechte', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'rights']));
$router->post('/einstellungen/pruefungen/pruefrechte', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveRight']));
$router->get('/einstellungen/pruefungen/wochenuebersicht', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'digest']));
$router->post('/einstellungen/pruefungen/wochenuebersicht', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveDigest']));
$router->get('/einstellungen/pruefungen/typen/{id}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'type']));
$router->post('/einstellungen/pruefungen/typen/{id}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveType']));
$router->post('/einstellungen/pruefungen/typen/{id}/loeschen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'deleteType']));
$router->post('/einstellungen/pruefungen/typen/{id}/werte', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveField']));
$router->post('/einstellungen/pruefungen/typen/{id}/werte/{fieldId}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveField']));
$router->post('/einstellungen/pruefungen/typen/{id}/werte/{fieldId}/loeschen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'deleteField']));
$router->post('/einstellungen/pruefungen/regelungen/{id}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveRegulation']));
$router->post('/einstellungen/pruefungen/regelungen/{id}/loeschen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'deleteRegulation']));
$router->post('/einstellungen/pruefungen/dienstleister/{id}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveProvider']));
$router->post('/einstellungen/pruefungen/dienstleister/{id}/loeschen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'deleteProvider']));
$router->post('/einstellungen/pruefungen/pruefrechte/{id}', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'saveRight']));
$router->post('/einstellungen/pruefungen/pruefrechte/{id}/loeschen', $auth->guard(Permission::Administration, [$inspectionSettingsController, 'deleteRight']));
$router->get('/einstellungen/techniker', $auth->guard(Permission::Administration, [$technicianSettingsController, 'index']));
$router->post('/einstellungen/techniker/gewerke', $auth->guard(Permission::Administration, [$technicianSettingsController, 'storeTrade']));
$router->post('/einstellungen/techniker/gewerke/{id}', $auth->guard(Permission::Administration, [$technicianSettingsController, 'updateTrade']));
$router->post('/einstellungen/techniker/gewerke/{id}/loeschen', $auth->guard(Permission::Administration, [$technicianSettingsController, 'deleteTrade']));
$router->post('/einstellungen/techniker/erinnerungen', $auth->guard(Permission::Administration, [$technicianSettingsController, 'saveSettings']));
// Betriebsurlaub (Migration 130)
$router->get('/einstellungen/betriebsurlaub', $auth->guard(Permission::Administration, [$companyHolidayController, 'index']));
$router->post('/einstellungen/betriebsurlaub', $auth->guard(Permission::Administration, [$companyHolidayController, 'store']));
$router->post('/einstellungen/betriebsurlaub/{id}', $auth->guard(Permission::Administration, [$companyHolidayController, 'update']));
$router->post('/einstellungen/betriebsurlaub/{id}/loeschen', $auth->guard(Permission::Administration, [$companyHolidayController, 'destroy']));
$router->post('/einstellungen/leitungen/typen', $auth->guard(Permission::Administration, [$cableSettingsController, 'createType']));
$router->post('/einstellungen/leitungen/typen/{id}', $auth->guard(Permission::Administration, [$cableSettingsController, 'saveType']));
$router->post('/einstellungen/leitungen/typen/{id}/loeschen', $auth->guard(Permission::Administration, [$cableSettingsController, 'deleteType']));
$router->post('/einstellungen/leitungen/steckverbinder', $auth->guard(Permission::Administration, [$cableSettingsController, 'createConnector']));
$router->post('/einstellungen/leitungen/steckverbinder/{id}', $auth->guard(Permission::Administration, [$cableSettingsController, 'saveConnector']));
$router->post('/einstellungen/leitungen/steckverbinder/{id}/loeschen', $auth->guard(Permission::Administration, [$cableSettingsController, 'deleteConnector']));
// Digitale Protokolle für digitale Stageboxen (Migration 152)
$router->get('/einstellungen/digitale-protokolle', $auth->guard(Permission::Administration, [$digitalProtocolSettingsController, 'edit']));
$router->post('/einstellungen/digitale-protokolle', $auth->guard(Permission::Administration, [$digitalProtocolSettingsController, 'create']));
$router->post('/einstellungen/digitale-protokolle/{id}', $auth->guard(Permission::Administration, [$digitalProtocolSettingsController, 'save']));
$router->post('/einstellungen/digitale-protokolle/{id}/loeschen', $auth->guard(Permission::Administration, [$digitalProtocolSettingsController, 'delete']));
// Networks (migration 155)
$router->get('/einstellungen/netzwerke', $auth->guard(Permission::Administration, [$networkSettingsController, 'index']));
$router->post('/einstellungen/netzwerke', $auth->guard(Permission::Administration, [$networkSettingsController, 'create']));
$router->get('/einstellungen/netzwerke/{id}', $auth->guard(Permission::Administration, [$networkSettingsController, 'show']));
$router->post('/einstellungen/netzwerke/{id}', $auth->guard(Permission::Administration, [$networkSettingsController, 'save']));
$router->post('/einstellungen/netzwerke/{id}/loeschen', $auth->guard(Permission::Administration, [$networkSettingsController, 'delete']));
$router->post('/einstellungen/netzwerke/{id}/kategorien', $auth->guard(Permission::Administration, [$networkSettingsController, 'saveRange']));
$router->post('/einstellungen/netzwerke/{id}/kategorien/{categoryId}/loeschen', $auth->guard(Permission::Administration, [$networkSettingsController, 'deleteRange']));
// Partner instances (migration 160)
$router->get('/einstellungen/partner', $auth->guard(Permission::Administration, [$partnerSettingsController, 'index']));
$router->post('/einstellungen/partner/einladungen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'createInvitation']));
$router->post('/einstellungen/partner/einladungen/{id}/loeschen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'deleteInvitation']));
$router->post('/einstellungen/partner/verbinden', $auth->guard(Permission::Administration, [$partnerSettingsController, 'preview']));
$router->post('/einstellungen/partner/verbinden/bestaetigen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'connect']));
$router->get('/einstellungen/partner/{id}', $auth->guard(Permission::Administration, [$partnerSettingsController, 'show']));
$router->post('/einstellungen/partner/{id}/bestaetigen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'confirm']));
$router->post('/einstellungen/partner/{id}/ablehnen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'decline']));
$router->post('/einstellungen/partner/{id}/einstellungen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'saveSettings']));
$router->post('/einstellungen/partner/{id}/rabatt', $auth->guard(Permission::Administration, [$partnerSettingsController, 'proposeDiscount']));
$router->post('/einstellungen/partner/{id}/rabatt/annehmen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'acceptDiscount']));
$router->post('/einstellungen/partner/{id}/rabatt/ablehnen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'rejectDiscount']));
$router->post('/einstellungen/partner/{id}/beenden', $auth->guard(Permission::Administration, [$partnerSettingsController, 'end']));
$router->post('/einstellungen/partner/{id}/loeschen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'delete']));
$router->post('/einstellungen/partner/{id}/testen', $auth->guard(Permission::Administration, [$partnerSettingsController, 'test']));
$router->get('/partner', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'index']));
$router->get('/partner/anfragen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'showRequest']));
$router->post('/partner/anfragen/{id}/zusagen', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'acceptRequest']));
$router->post('/partner/anfragen/{id}/ablehnen', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'declineRequest']));
$router->post('/partner/anfragen/{id}/stornieren', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'cancelRequest']));
$router->post('/partner/anfragen/{id}/aktualisieren', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'refreshRequest']));
$router->post('/partner/anfragen/{id}/status-senden', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'resendStatus']));
$router->post('/partner/anfragen/{id}/zuordnen', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'linkItems']));
$router->get('/partner/{id}/materialpool', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'pool']));
$router->post('/partner/{id}/materialpool', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'sendMaterialRequest']));
$router->get('/partner/{id}/techniker', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'technicians']));
$router->post('/partner/{id}/techniker', $auth->guard(Permission::AusgabeRuecknahme, [$partnerController, 'sendTechnicianRequest']));
$router->get('/einstellungen/preisstaffelung', $auth->guard(Permission::Administration, [$priceTierSettingsController, 'edit']));
$router->post('/einstellungen/preisstaffelung', $auth->guard(Permission::Administration, [$priceTierSettingsController, 'update']));
$router->get('/einstellungen/dry-hire-staffel', $auth->guard(Permission::Administration, [$dryHireSettingsController, 'edit']));
$router->post('/einstellungen/dry-hire-staffel', $auth->guard(Permission::Administration, [$dryHireSettingsController, 'update']));

$router->get('/einstellungen/firma', $auth->guard(Permission::Administration, [$companySettingsController, 'edit']));
$router->post('/einstellungen/firma', $auth->guard(Permission::Administration, [$companySettingsController, 'update']));
$router->post('/einstellungen/firma/logo', $auth->guard(Permission::Administration, [$companySettingsController, 'uploadLogo']));
$router->post('/einstellungen/firma/logo/loeschen', $auth->guard(Permission::Administration, [$companySettingsController, 'deleteLogo']));
$router->get('/einstellungen/firma/logo', $auth->guard(Permission::Administration, [$companySettingsController, 'showLogo']));
$router->post('/einstellungen/firma/logo-dunkel', $auth->guard(Permission::Administration, [$companySettingsController, 'uploadDarkLogo']));
$router->post('/einstellungen/firma/logo-dunkel/loeschen', $auth->guard(Permission::Administration, [$companySettingsController, 'deleteDarkLogo']));
$router->post('/einstellungen/firma/favicon', $auth->guard(Permission::Administration, [$companySettingsController, 'uploadFavicon']));
$router->post('/einstellungen/firma/favicon/loeschen', $auth->guard(Permission::Administration, [$companySettingsController, 'deleteFavicon']));
$router->get('/einstellungen/firma/logo-dunkel', $auth->guard(Permission::Administration, [$companySettingsController, 'showDarkLogo']));
$router->post('/einstellungen/firma/hintergrundbild', $auth->guard(Permission::Administration, [$companySettingsController, 'uploadBackgroundImage']));
$router->post('/einstellungen/firma/hintergrundbild/loeschen', $auth->guard(Permission::Administration, [$companySettingsController, 'deleteBackgroundImage']));
$router->get('/einstellungen/firma/hintergrundbild', $auth->guard(Permission::Administration, [$companySettingsController, 'showBackgroundImage']));
// Migration 126: Hintergründe je Bereich ({slot} = oberflaeche | anmeldung)
$router->post('/einstellungen/firma/hintergrund/{slot}', $auth->guard(Permission::Administration, [$companySettingsController, 'uploadBackgroundImage']));
$router->post('/einstellungen/firma/hintergrund/{slot}/loeschen', $auth->guard(Permission::Administration, [$companySettingsController, 'deleteBackgroundImage']));
$router->post('/einstellungen/firma/hintergrund/{slot}/darstellung', $auth->guard(Permission::Administration, [$companySettingsController, 'updateBackgroundStyle']));

$router->get('/einstellungen/integrationen', $auth->guard(Permission::Administration, [$integrationSettingsController, 'edit']));
$router->post('/einstellungen/integrationen/basis-url', $auth->guard(Permission::Administration, [$integrationSettingsController, 'updateBase']));
$router->post('/einstellungen/integrationen/google-merchant', $auth->guard(Permission::Administration, [$integrationSettingsController, 'updateGoogleMerchant']));
$router->post('/einstellungen/integrationen/google-merchant/zugangsdaten', $auth->guard(Permission::Administration, [$integrationSettingsController, 'uploadGoogleMerchantServiceAccount']));
$router->post('/einstellungen/integrationen/google-merchant/zugangsdaten/loeschen', $auth->guard(Permission::Administration, [$integrationSettingsController, 'deleteGoogleMerchantServiceAccount']));
$router->post('/einstellungen/integrationen/google-business', $auth->guard(Permission::Administration, [$integrationSettingsController, 'updateGoogleBusinessCredentials']));
$router->get('/einstellungen/integrationen/google-business/verbinden', $auth->guard(Permission::Administration, [$integrationSettingsController, 'connectGoogleBusiness']));
$router->get('/einstellungen/integrationen/google-business/callback', $auth->guard(Permission::Administration, [$integrationSettingsController, 'googleBusinessCallback']));
$router->post('/einstellungen/integrationen/google-business/trennen', $auth->guard(Permission::Administration, [$integrationSettingsController, 'disconnectGoogleBusiness']));
$router->post('/einstellungen/integrationen/whatsapp', $auth->guard(Permission::Administration, [$integrationSettingsController, 'updateWhatsapp']));
$router->post('/einstellungen/integrationen/datev', $auth->guard(Permission::Administration, [$integrationSettingsController, 'updateDatev']));
$router->post('/einstellungen/integrationen/datev/export', $auth->guard(Permission::Administration, [$integrationSettingsController, 'exportDatev']));

// Öffentlich (kein Login), siehe PublicProductController-Docblock.
$router->get('/produkte/{id}/bild', [$publicProductController, 'image']);
$router->get('/produkte/{id}', [$publicProductController, 'show']);

// Public invoice payment page (no login), see InvoicePaymentController (migration 163).
$router->get('/zahlung/{token}', [$invoicePaymentController, 'show']);
$router->get('/zahlung/{token}/abbrechen', [$invoicePaymentController, 'cancel']);
$router->post('/zahlung/{token}/{provider}', [$invoicePaymentController, 'start']);
$router->get('/zahlung/{token}/{provider}/zurueck', [$invoicePaymentController, 'returnFromProvider']);
$router->post('/api/payments/sumup/webhook', [$invoicePaymentController, 'sumUpWebhook']);
// Public deposit payment page (migration 194), secret link /kaution/{token}.
$router->get('/kaution/{token}', [$depositPaymentController, 'show']);
$router->get('/kaution/{token}/abbrechen', [$depositPaymentController, 'cancel']);
$router->post('/kaution/{token}/{provider}', [$depositPaymentController, 'start']);
$router->get('/kaution/{token}/{provider}/zurueck', [$depositPaymentController, 'returnFromProvider']);
$router->post('/api/payments/sumup/deposit-webhook', [$depositPaymentController, 'sumUpWebhook']);

// Öffentlich (kein Login), siehe CustomerChecklistController-Docblock.
$router->get('/kundencheckliste/{token}', [$customerChecklistController, 'show']);
$router->post('/kundencheckliste/{token}/{item}', [$customerChecklistController, 'toggle']);

// Öffentlich (kein Login): Online-Annahme von Angeboten (Migration 205), siehe OfferAcceptanceController.
$router->get('/angebot/{token}', [$offerAcceptanceController, 'show']);
$router->get('/angebot/{token}/angebot.pdf', [$offerAcceptanceController, 'offerPdf']);
$router->get('/angebot/{token}/auftragsbestaetigung.pdf', [$offerAcceptanceController, 'orderConfirmationPdf']);
$router->get('/angebot/{token}/vermietbedingungen', [$offerAcceptanceController, 'terms']);
$router->post('/angebot/{token}/annehmen', [$offerAcceptanceController, 'accept']);
$router->post('/angebot/{token}/ablehnen', [$offerAcceptanceController, 'decline']);
$router->post('/angebot/{token}/aenderung', [$offerAcceptanceController, 'requestChange']);
// Customer portal and public inquiry form (Migration 206), without staff login
$router->get('/portal', [$customerPortalController, 'index']);
$router->post('/portal/anmelden', [$customerPortalController, 'requestLink']);
$router->get('/portal/anmelden/{token}', [$customerPortalController, 'confirmLink']);
$router->post('/portal/anmelden/{token}', [$customerPortalController, 'signIn']);
$router->post('/portal/abmelden', [$customerPortalController, 'signOut']);
$router->get('/portal/veranstaltungen', [$customerPortalController, 'rentals']);
$router->get('/portal/veranstaltungen/{id}', [$customerPortalController, 'rental']);
$router->get('/portal/dokument/{type}/{id}', [$customerPortalController, 'document']);
$router->get('/portal/anfragen', [$customerPortalController, 'inquiries']);
$router->get('/portal/anfragen/neu', [$customerPortalController, 'newInquiry']);
$router->post('/portal/anfragen/neu', [$customerPortalController, 'submitInquiry']);
$router->get('/portal/katalog/bild/{id}', [$customerPortalController, 'catalogImage']);
$router->get('/anfrage', [$customerPortalController, 'publicInquiryForm']);
$router->post('/anfrage', [$customerPortalController, 'submitPublicInquiry']);

// Minutenprogramm-Freigabe-Links: öffentlich, unangemeldet erreichbar (siehe MinuteProgramShareController).
$router->get('/minutenprogramm/freigabe/{token}', [$minuteProgramShareController, 'show']);
$router->get('/minutenprogramm/freigabe/{token}/vollbild', [$minuteProgramShareController, 'fullscreen']);
$router->get('/minutenprogramm/freigabe/{token}/countdown.json', [$minuteProgramShareController, 'countdown']);
$router->post('/minutenprogramm/freigabe/{token}/verzoegerung', [$minuteProgramShareController, 'setDelay']);
$router->get('/minutenprogramm/freigabe/{token}/foh', [$minuteProgramFohController, 'sharePage']);
$router->get('/minutenprogramm/freigabe/{token}/foh/status', [$minuteProgramFohController, 'shareStatus']);
$router->post('/minutenprogramm/freigabe/{token}/foh/{action}', [$minuteProgramFohController, 'shareAction']);
$router->post('/minutenprogramm/freigabe/{token}/foh/{action}/{itemId}', [$minuteProgramFohController, 'shareAction']);

// Stagedisplay-/Ablauf-API (Migration 158), Token = Freigabe-Link, siehe docs/stagedisplay-api.md.
$router->get('/api/runsheet/v1/{token}', [$runSheetApiController, 'state']);
$router->post('/api/runsheet/v1/{token}/delay', [$runSheetApiController, 'delay']);
$router->post('/api/runsheet/v1/{token}/items/{itemId}/start', [$runSheetApiController, 'start']);
$router->post('/api/runsheet/v1/{token}/finish', [$runSheetApiController, 'finish']);
$router->post('/api/runsheet/v1/{token}/reset', [$runSheetApiController, 'reset']);
foreach (['/api/runsheet/v1/{token}', '/api/runsheet/v1/{token}/delay', '/api/runsheet/v1/{token}/items/{itemId}/start', '/api/runsheet/v1/{token}/finish', '/api/runsheet/v1/{token}/reset'] as $runSheetPath) {
    $router->options($runSheetPath, [$runSheetApiController, 'preflight']);
}

// Stage & FOH displays (migration 168): settings page, built-in browser client and
// display API (bearer device token, CSRF-exempt, see docs/display-api.md).
$router->get('/einstellungen/displays', $auth->guard(Permission::Administration, [$displaySettingsController, 'index']));
$router->post('/einstellungen/displays', $auth->guard(Permission::Administration, [$displaySettingsController, 'store']));
$router->post('/einstellungen/displays/einstellungen', $auth->guard(Permission::Administration, [$displaySettingsController, 'saveSettings']));
$router->post('/einstellungen/displays/{id}', $auth->guard(Permission::Administration, [$displaySettingsController, 'update']));
$router->post('/einstellungen/displays/{id}/token', $auth->guard(Permission::Administration, [$displaySettingsController, 'regenerateToken']));
$router->post('/einstellungen/displays/{id}/loeschen', $auth->guard(Permission::Administration, [$displaySettingsController, 'delete']));
$router->get('/display', [$displayApiController, 'clientPage']);
$router->get('/api/display/v1/state', [$displayApiController, 'state']);
$router->post('/api/display/v1/delay', [$displayApiController, 'delay']);
$router->post('/api/display/v1/items/{itemId}/start', [$displayApiController, 'start']);
$router->post('/api/display/v1/finish', [$displayApiController, 'finish']);
$router->post('/api/display/v1/reset', [$displayApiController, 'reset']);
$router->post('/api/display/v1/messages/{messageId}/seen', [$displayApiController, 'acknowledgeMessage']);
$router->post('/api/display/v1/messages/{messageId}/hide', [$displayApiController, 'closeMessage']);
foreach (['/api/display/v1/state', '/api/display/v1/delay', '/api/display/v1/items/{itemId}/start', '/api/display/v1/finish', '/api/display/v1/reset', '/api/display/v1/messages/{messageId}/seen', '/api/display/v1/messages/{messageId}/hide'] as $displayApiPath) {
    $router->options($displayApiPath, [$displayApiController, 'preflight']);
}

$router->get('/einstellungen/rechtliches', $auth->guard(Permission::Administration, [$legalSettingsController, 'edit']));
$router->post('/einstellungen/rechtliches', $auth->guard(Permission::Administration, [$legalSettingsController, 'update']));
$router->get('/einstellungen/online-annahme', $auth->guard(Permission::Administration, [$offerOnlineAcceptanceController, 'editSettings']));
$router->post('/einstellungen/online-annahme', $auth->guard(Permission::Administration, [$offerOnlineAcceptanceController, 'updateSettings']));
// Customer portal (Migration 206)
$router->get('/einstellungen/kundenportal', $auth->guard(Permission::Administration, [$customerPortalSettingsController, 'edit']));
$router->post('/einstellungen/kundenportal', $auth->guard(Permission::Administration, [$customerPortalSettingsController, 'update']));
$router->post('/einstellungen/kundenportal/katalog/{id}/entfernen', $auth->guard(Permission::Administration, [$customerPortalSettingsController, 'removeCatalogArticle']));
$router->post('/artikel/{id}/kundenportal', $auth->guard(Permission::Artikelverwaltung, [$customerPortalSettingsController, 'setArticleListed']));
$router->post('/kunden/{id}/kundenportal', $auth->guard(Permission::Kundenverwaltung, [$customerPortalSettingsController, 'setCustomerBlocked']));
$router->get('/anfragen', $auth->guard(Permission::AusgabeRuecknahme, [$inquiryController, 'index']));
$router->get('/anfragen/{id}', $auth->guard(Permission::AusgabeRuecknahme, [$inquiryController, 'show']));
$router->post('/anfragen/{id}/status', $auth->guard(Permission::AusgabeRuecknahme, [$inquiryController, 'changeStatus']));
$router->post('/anfragen/{id}/kunde', $auth->guard(Permission::AusgabeRuecknahme, [$inquiryController, 'assignCustomer']));
$router->post('/anfragen/{id}/angebot', $auth->guard(Permission::AusgabeRuecknahme, [$inquiryController, 'createOffer']));

// Angebotsvorlage (PDF-Einleitungs-/Schlusstext, nur Administration).
$router->get('/einstellungen/angebotsvorlage', $auth->guard(Permission::Administration, [$offerPdfTemplateSettingsController, 'edit']));
$router->post('/einstellungen/angebotsvorlage', $auth->guard(Permission::Administration, [$offerPdfTemplateSettingsController, 'update']));

$router->get('/einstellungen/rechnung', $auth->guard(Permission::Administration, [$invoiceSettingsController, 'edit']));
$router->post('/einstellungen/rechnung', $auth->guard(Permission::Administration, [$invoiceSettingsController, 'update']));
$router->get('/einstellungen/nummerierung', $auth->guard(Permission::Administration, [$numberingSettingsController, 'edit']));
$router->post('/einstellungen/nummerierung', $auth->guard(Permission::Administration, [$numberingSettingsController, 'update']));

$router->get('/einstellungen/mahnwesen', $auth->guard(Permission::Administration, [$dunningLevelController, 'index']));
$router->get('/einstellungen/mahnwesen/{id}/bearbeiten', $auth->guard(Permission::Administration, [$dunningLevelController, 'edit']));
$router->post('/einstellungen/mahnwesen', $auth->guard(Permission::Administration, [$dunningLevelController, 'store']));
// WICHTIG — Reihenfolge: die literale Route "einstellungen" MUSS vor der
// Platzhalter-Route "{id}" registriert werden, da Router::dispatch() Routen
// in Registrierungsreihenfolge prüft und die erste passende gewinnt — sonst
// würde "einstellungen" fälschlich als {id} interpretiert.
$router->post('/einstellungen/mahnwesen/einstellungen', $auth->guard(Permission::Administration, [$dunningLevelController, 'updateSettings']));
$router->post('/einstellungen/mahnwesen/{id}', $auth->guard(Permission::Administration, [$dunningLevelController, 'update']));
$router->post('/einstellungen/mahnwesen/{id}/loeschen', $auth->guard(Permission::Administration, [$dunningLevelController, 'destroy']));
$router->get('/einstellungen/bankverbindungen', $auth->guard(Permission::Administration, [$bankAccountSettingsController, 'index']));
$router->get('/einstellungen/bankverbindungen/{id}/bearbeiten', $auth->guard(Permission::Administration, [$bankAccountSettingsController, 'edit']));
$router->post('/einstellungen/bankverbindungen', $auth->guard(Permission::Administration, [$bankAccountSettingsController, 'store']));
$router->post('/einstellungen/bankverbindungen/{id}', $auth->guard(Permission::Administration, [$bankAccountSettingsController, 'update']));
$router->post('/einstellungen/bankverbindungen/{id}/loeschen', $auth->guard(Permission::Administration, [$bankAccountSettingsController, 'destroy']));
$router->get('/einstellungen/online-zahlung', $auth->guard(Permission::Administration, [$onlinePaymentSettingsController, 'edit']));
$router->post('/einstellungen/online-zahlung', $auth->guard(Permission::Administration, [$onlinePaymentSettingsController, 'update']));
$router->post('/einstellungen/online-zahlung/{provider}/zugangsdaten/loeschen', $auth->guard(Permission::Administration, [$onlinePaymentSettingsController, 'removeSecret']));
$router->get('/einstellungen/zahlungsarten', $auth->guard(Permission::Administration, [$paymentMethodSettingsController, 'index']));
$router->get('/einstellungen/zahlungsarten/{id}/bearbeiten', $auth->guard(Permission::Administration, [$paymentMethodSettingsController, 'edit']));
$router->post('/einstellungen/zahlungsarten', $auth->guard(Permission::Administration, [$paymentMethodSettingsController, 'store']));
$router->post('/einstellungen/zahlungsarten/{id}', $auth->guard(Permission::Administration, [$paymentMethodSettingsController, 'update']));
$router->post('/einstellungen/zahlungsarten/{id}/loeschen', $auth->guard(Permission::Administration, [$paymentMethodSettingsController, 'destroy']));

$router->get('/einstellungen/preise', $auth->guard(Permission::Administration, [$pricingSettingsController, 'edit']));
$router->post('/einstellungen/preise', $auth->guard(Permission::Administration, [$pricingSettingsController, 'update']));

$router->get('/einstellungen/gutscheine', $auth->guard(Permission::Administration, [$voucherSettingsController, 'edit']));
$router->post('/einstellungen/gutscheine', $auth->guard(Permission::Administration, [$voucherSettingsController, 'update']));

$router->get('/einstellungen/rechnungsvorlage', $auth->guard(Permission::Administration, [$invoicePdfTemplateSettingsController, 'edit']));
$router->post('/einstellungen/rechnungsvorlage', $auth->guard(Permission::Administration, [$invoicePdfTemplateSettingsController, 'update']));

$router->get('/einstellungen/pdf-design', $auth->guard(Permission::Administration, [$pdfDesignSettingsController, 'edit']));
// Schriftarten (Migration 116)
$router->get('/einstellungen/schriften', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'edit']));
$router->get('/einstellungen/schriften/vorschau.pdf', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'preview']));
$router->post('/einstellungen/schriften/google', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'addGoogle']));
$router->post('/einstellungen/schriften/hochladen', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'upload']));
$router->post('/einstellungen/schriften/zuordnung', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'assign']));
$router->post('/einstellungen/schriften/oberflaeche', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'assignUi']));
// Schriftdateien der Oberfläche: öffentlich (Anmeldeseite), nur zugeordnete Schriften
$router->get('/schriften/{id}/{style}', [$pdfFontSettingsController, 'publicFile']);
$router->get('/einstellungen/schriften/{id}/datei', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'file']));
$router->post('/einstellungen/schriften/{id}/loeschen', $auth->guard(Permission::Administration, [$pdfFontSettingsController, 'delete']));
$router->post('/einstellungen/pdf-design', $auth->guard(Permission::Administration, [$pdfDesignSettingsController, 'update']));

$router->get('/einstellungen/pdf-layout', $auth->guard(Permission::Administration, [$pdfLayoutSettingsController, 'edit']));
$router->post('/einstellungen/pdf-layout', $auth->guard(Permission::Administration, [$pdfLayoutSettingsController, 'update']));
$router->post('/einstellungen/pdf-layout/fusszeile', $auth->guard(Permission::Administration, [$pdfLayoutSettingsController, 'updateFooter']));
$router->post('/einstellungen/pdf-layout/uebertragen', $auth->guard(Permission::Administration, [$pdfLayoutSettingsController, 'copy']));

$router->get('/einstellungen/erinnerungen', $auth->guard(Permission::Administration, [$rentalReminderSettingsController, 'edit']));
$router->post('/einstellungen/erinnerungen', $auth->guard(Permission::Administration, [$rentalReminderSettingsController, 'update']));
$router->get('/einstellungen/rechnungserinnerungen', $auth->guard(Permission::Administration, [$invoiceDueReminderSettingsController, 'edit']));
$router->post('/einstellungen/rechnungserinnerungen', $auth->guard(Permission::Administration, [$invoiceDueReminderSettingsController, 'update']));

$router->get('/einstellungen/ueberziehung', $auth->guard(Permission::Administration, [$overageSettingsController, 'edit']));
$router->post('/einstellungen/ueberziehung', $auth->guard(Permission::Administration, [$overageSettingsController, 'update']));
// Sicherheit (Migration 127): nur Administratoren
$router->get('/einstellungen/sicherheit', $auth->guard(Permission::Administration, [$securitySettingsController, 'edit']));
$router->post('/einstellungen/sicherheit', $auth->guard(Permission::Administration, [$securitySettingsController, 'update']));
$router->post('/einstellungen/sicherheit/rueckfragen', $auth->guard(Permission::Administration, [$securitySettingsController, 'updateConfirmations']));
$router->get('/einstellungen/anmeldung', $auth->guard(Permission::Administration, [$externalLoginSettingsController, 'edit']));
$router->post('/einstellungen/anmeldung', $auth->guard(Permission::Administration, [$externalLoginSettingsController, 'update']));
$router->post('/einstellungen/anmeldung/ldap-test', $auth->guard(Permission::Administration, [$externalLoginSettingsController, 'testLdap']));
// Hinweis vor automatischer Abmeldung: Status bewusst ohne Guard (zählt nicht als Aktivität)
$router->get('/sitzung/status', [$sessionStatusController, 'status']);
$router->get('/sitzung/verlaengern', $auth->guard(null, [$sessionStatusController, 'extend']));

// Etikettendrucker (nur Administration).
$router->get('/einstellungen/etikettendrucker', $auth->guard(Permission::Administration, [$labelPrinterController, 'index']));
$router->get('/einstellungen/etikettendrucker/neu', $auth->guard(Permission::Administration, [$labelPrinterController, 'create']));
$router->post('/einstellungen/etikettendrucker', $auth->guard(Permission::Administration, [$labelPrinterController, 'store']));
$router->get('/einstellungen/etikettendrucker/{id}/bearbeiten', $auth->guard(Permission::Administration, [$labelPrinterController, 'edit']));
$router->post('/einstellungen/etikettendrucker/{id}', $auth->guard(Permission::Administration, [$labelPrinterController, 'update']));
$router->post('/einstellungen/etikettendrucker/{id}/loeschen', $auth->guard(Permission::Administration, [$labelPrinterController, 'destroy']));
$router->post('/einstellungen/etikettendrucker/{id}/testdruck', $auth->guard(Permission::Administration, [$labelPrinterController, 'testPrint']));

// Ziellaufwerke (externe Speicherziele für den automatischen Dokument-Push, nur Administration).
$router->get('/einstellungen/speicherziele', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'index']));
$router->post('/einstellungen/speicherziele', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'store']));
$router->get('/einstellungen/speicherziele/zuordnungen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'assignments']));
$router->post('/einstellungen/speicherziele/zuordnungen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'storeAssignment']));
$router->post('/einstellungen/speicherziele/zuordnungen/{id}/loeschen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'destroyAssignment']));
// OAuth connection of cloud storage targets (Migration 153). The callback path is fixed so it can be registered at the provider.
$router->get(\App\Infrastructure\Http\Controllers\DocumentStorageSettingsController::OAUTH_CALLBACK_PATH, $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'oauthCallback']));
$router->get('/einstellungen/speicherziele/{id}/verbinden', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'connect']));
$router->post('/einstellungen/speicherziele/{id}/trennen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'disconnect']));
$router->get('/einstellungen/speicherziele/{id}/bearbeiten', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'edit']));
$router->post('/einstellungen/speicherziele/{id}', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'update']));
$router->post('/einstellungen/speicherziele/{id}/loeschen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'destroy']));
// Rückfragen zu Ordnern im Dateiablagesystem (Migration 148) — Gegenstand steht in der Session, siehe StorageFolderController.
$storageFolderController = new \App\Infrastructure\Http\Controllers\StorageFolderController();
$router->post('/ablageordner/passwort-senden', $auth->guard([Permission::AusgabeRuecknahme, Permission::Kundenverwaltung], [$storageFolderController, 'sendPassword']));
$router->post('/ablageordner/umbenennen', $auth->guard([Permission::AusgabeRuecknahme, Permission::Kundenverwaltung], [$storageFolderController, 'rename']));
$router->post('/einstellungen/speicherziele/{id}/testen', $auth->guard(Permission::Administration, [$documentStorageSettingsController, 'testConnection']));

// Backup-Export/-Import (nur Administration) — siehe BackupSettingsController.
$router->get('/einstellungen/dashboard-vorlagen', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'index']));
$router->get('/einstellungen/dashboard-vorlagen/neu', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'create']));
$router->post('/einstellungen/dashboard-vorlagen', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'store']));
$router->get('/einstellungen/dashboard-vorlagen/{id}/bearbeiten', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'edit']));
$router->post('/einstellungen/dashboard-vorlagen/{id}', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'update']));
$router->post('/einstellungen/dashboard-vorlagen/{id}/loeschen', $auth->guard(Permission::Administration, [$dashboardTemplateController, 'destroy']));

$router->get('/einstellungen/cronjobs', $auth->guard(Permission::Administration, [$cronJobSettingsController, 'index']));
$router->get('/einstellungen/sicherung', $auth->guard(Permission::Administration, [$backupSettingsController, 'index']));
$router->post('/einstellungen/sicherung/export', $auth->guard(Permission::Administration, [$backupSettingsController, 'export']));
$router->post('/einstellungen/sicherung/import', $auth->guard(Permission::Administration, [$backupSettingsController, 'import']));
$router->post('/einstellungen/sicherung/automatisch', $auth->guard(Permission::Administration, [$backupSettingsController, 'saveAutomatic']));
$router->post('/einstellungen/sicherung/automatisch/ausfuehren', $auth->guard(Permission::Administration, [$backupSettingsController, 'runNow']));

// REST-API-Einstellungen (Token-Verwaltung, nur Administration).
$router->get('/einstellungen/api', $auth->guard(Permission::Administration, [$apiSettingsController, 'edit']));
$router->post('/einstellungen/api', $auth->guard(Permission::Administration, [$apiSettingsController, 'updateSettings']));
$router->post('/einstellungen/api/tokens', $auth->guard(Permission::Administration, [$apiSettingsController, 'createToken']));
$router->post('/einstellungen/api/tokens/{id}', $auth->guard(Permission::Administration, [$apiSettingsController, 'updateToken']));
$router->post('/einstellungen/api/tokens/{id}/aktivieren', $auth->guard(Permission::Administration, [$apiSettingsController, 'enableToken']));
$router->post('/einstellungen/api/tokens/{id}/deaktivieren', $auth->guard(Permission::Administration, [$apiSettingsController, 'disableToken']));
$router->post('/einstellungen/api/tokens/{id}/loeschen', $auth->guard(Permission::Administration, [$apiSettingsController, 'deleteToken']));
$router->post('/einstellungen/api/redis-test', $auth->guard(Permission::Administration, [$apiSettingsController, 'testRedis']));

// Kalender-Einstellungen (CalDAV-Server, nur Administration).
$router->get('/einstellungen/kalender', $auth->guard(Permission::Administration, [$calendarSettingsController, 'edit']));
$router->post('/einstellungen/kalender', $auth->guard(Permission::Administration, [$calendarSettingsController, 'createCalendar']));
// Statische Pfade VOR den {id}-Routen registriert (Router.php matcht in
// Registrierungsreihenfolge, "signatur" würde sonst als {id} interpretiert).
$router->post('/einstellungen/kalender/signatur', $auth->guard(Permission::Administration, [$calendarSettingsController, 'uploadSigningCertificate']));
$router->post('/einstellungen/kalender/signatur/loeschen', $auth->guard(Permission::Administration, [$calendarSettingsController, 'deleteSigningCertificate']));
$router->post('/einstellungen/kalender/{id}', $auth->guard(Permission::Administration, [$calendarSettingsController, 'updateCalendar']));
$router->post('/einstellungen/kalender/{id}/aktivieren', $auth->guard(Permission::Administration, [$calendarSettingsController, 'enableCalendar']));
$router->post('/einstellungen/kalender/{id}/deaktivieren', $auth->guard(Permission::Administration, [$calendarSettingsController, 'disableCalendar']));
$router->post('/einstellungen/kalender/{id}/loeschen', $auth->guard(Permission::Administration, [$calendarSettingsController, 'deleteCalendar']));
$router->post('/einstellungen/kalender/{id}/zugriff', $auth->guard(Permission::Administration, [$calendarSettingsController, 'updateAccess']));

// REST API /api/v1 (token + scopes, no session/CSRF, see ApiKernel). The route
// table lives in ApiRoutes so the documentation test can check it.
\App\Infrastructure\Http\Api\ApiRoutes::register($router, $apiKernel, $apiControllers);
// MCP server /mcp (migration 188): JSON-RPC over HTTP POST on top of the REST
// API controllers, same tokens/scopes/rate limit/log (see McpServer).
$mcpServer = new \App\Infrastructure\Mcp\McpServer(
    $apiSettingsRepository,
    $apiKernel,
    new \App\Infrastructure\Mcp\McpToolbox($apiControllers, $inventoryNumberRepository),
    static fn (array $server): string => \App\Infrastructure\Http\Controllers\OAuthController::challenge($server),
);
$oauthController = new \App\Infrastructure\Http\Controllers\OAuthController($oauthService, $apiSettingsRepository, $apiKernel);
$emitOAuth = static fn (\Closure $action): callable => \App\Infrastructure\Http\Controllers\OAuthController::emitting($action);
foreach (['get', 'post', 'delete'] as $mcpMethod) {
    $router->{$mcpMethod}(\App\Infrastructure\Mcp\McpServer::PATH, $emitOAuth(static fn (\App\Infrastructure\Http\Request $request) => $mcpServer->handle($request->method, $_SERVER)));
}
// OAuth 2.1 for MCP clients (metadata, registration, token, revocation) — no
// session/CSRF, CORS open; the consent page uses the normal login.
$oauthBody = static function (\App\Infrastructure\Http\Request $request): array {
    if ($request->post !== []) {
        return $request->post;
    }
    $json = json_decode((string) file_get_contents('php://input'), true);

    return is_array($json) ? $json : [];
};
foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'] as $oauthPath) {
    $router->get($oauthPath, $emitOAuth(static fn () => $oauthController->protectedResourceMetadata($_SERVER)));
}
$router->get('/.well-known/oauth-authorization-server', $emitOAuth(static fn () => $oauthController->authorizationServerMetadata($_SERVER)));
$router->post('/oauth/register', $emitOAuth(static fn () => $oauthController->register($_SERVER, (string) file_get_contents('php://input'))));
$router->post('/oauth/token', $emitOAuth(static fn (\App\Infrastructure\Http\Request $request) => $oauthController->token($oauthBody($request), $_SERVER)));
$router->post('/oauth/revoke', $emitOAuth(static fn (\App\Infrastructure\Http\Request $request) => $oauthController->revoke($oauthBody($request), $_SERVER)));
foreach ([\App\Infrastructure\Mcp\McpServer::PATH, '/oauth/register', '/oauth/token', '/oauth/revoke', '/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp', '/.well-known/oauth-authorization-server'] as $oauthPath) {
    $router->options($oauthPath, $emitOAuth(static fn () => $oauthController->preflight()));
}
$router->get('/oauth/authorize', static fn (\App\Infrastructure\Http\Request $request) => $oauthController->authorize($request, $auth->guard(null, [$oauthController, 'consent'])));
$router->post('/oauth/authorize', $auth->guard(null, [$oauthController, 'decide']));
$router->get('/profil/ki-assistenten', $auth->guard(null, [$oauthController, 'profile']));
$router->post('/profil/ki-assistenten/{id}/trennen', $auth->guard(null, [$oauthController, 'disconnectOwn']));
$router->post('/einstellungen/api/verbindungen/{id}/trennen', $auth->guard(Permission::Administration, [$oauthController, 'disconnectAny']));
// Federation protocol between partner installations (migration 160): bearer
// token of the partnership (or the secret invitation code), no session/CSRF.
$router->get('/api/federation/v1/invitations/{code}', [$federationApiController, 'invitation']);
$router->post('/api/federation/v1/invitations/{code}/accept', [$federationApiController, 'acceptInvitation']);
$router->get('/api/federation/v1/partnership', [$federationApiController, 'partnership']);
$router->post('/api/federation/v1/partnership/confirm', [$federationApiController, 'confirm']);
$router->post('/api/federation/v1/partnership/discount', [$federationApiController, 'discount']);
$router->post('/api/federation/v1/partnership/end', [$federationApiController, 'end']);
$router->get('/api/federation/v1/articles', [$federationApiController, 'articles']);
$router->get('/api/federation/v1/technicians', [$federationApiController, 'technicians']);
$router->post('/api/federation/v1/requests', [$federationApiController, 'createRequest']);
$router->get('/api/federation/v1/requests/{reference}', [$federationApiController, 'requestStatus']);
$router->post('/api/federation/v1/requests/{reference}/cancel', [$federationApiController, 'cancelRequest']);
$router->post('/api/federation/v1/requests/{reference}/status', [$federationApiController, 'receiveStatus']);

// CalDAV-Server (RFC 4791) — rein lesend, Basic Auth via CalDavAuthGuard
// (siehe CalDavController für die vollständige Beschreibung des Ablaufs).
// Bewusst OHNE $auth->guard()/$apiTokenGuard->guard()-Wrapper: der
// Controller prüft die Basic-Auth-Zugangsdaten selbst (authenticate()),
// da CalDAV-eigene Semantik (WWW-Authenticate-Header, 401 vor jeder
// anderen Prüfung) nötig ist.
$router->get('/.well-known/caldav', [$calDavController, 'wellKnown']);
$router->propfind('/.well-known/caldav', [$calDavController, 'wellKnown']);
$router->options('/.well-known/caldav', [$calDavController, 'options']);
$router->options('/caldav/', [$calDavController, 'options']);
$router->propfind('/caldav/', [$calDavController, 'root']);
$router->options('/caldav/principals/{userId}/', [$calDavController, 'options']);
$router->propfind('/caldav/principals/{userId}/', [$calDavController, 'principal']);
$router->options('/caldav/calendars/{userId}/', [$calDavController, 'options']);
$router->propfind('/caldav/calendars/{userId}/', [$calDavController, 'calendarHome']);
$router->options('/caldav/calendars/{userId}/{calendarId}/', [$calDavController, 'options']);
$router->propfind('/caldav/calendars/{userId}/{calendarId}/', [$calDavController, 'calendarCollection']);
$router->report('/caldav/calendars/{userId}/{calendarId}/', [$calDavController, 'report']);
$router->options('/caldav/calendars/{userId}/{calendarId}/{eventId}.ics', [$calDavController, 'options']);
$router->get('/caldav/calendars/{userId}/{calendarId}/{eventId}.ics', [$calDavController, 'getEvent']);

// CardDAV-Server (RFC 6352) — rein lesend, Basic Auth via CardDavAuthGuard
// (siehe CardDavController für die vollständige Beschreibung des Ablaufs).
// Bewusst OHNE $auth->guard()/$apiTokenGuard->guard()-Wrapper, aus
// demselben Grund wie beim CalDAV-Server oben.
$router->get('/.well-known/carddav', [$cardDavController, 'wellKnown']);
$router->propfind('/.well-known/carddav', [$cardDavController, 'wellKnown']);
$router->options('/.well-known/carddav', [$cardDavController, 'options']);
$router->options('/carddav/', [$cardDavController, 'options']);
$router->propfind('/carddav/', [$cardDavController, 'root']);
$router->options('/carddav/principals/{userId}/', [$cardDavController, 'options']);
$router->propfind('/carddav/principals/{userId}/', [$cardDavController, 'principal']);
$router->options('/carddav/addressbooks/{userId}/', [$cardDavController, 'options']);
$router->propfind('/carddav/addressbooks/{userId}/', [$cardDavController, 'addressBookHome']);
$router->options('/carddav/addressbooks/{userId}/{bookId}/', [$cardDavController, 'options']);
$router->propfind('/carddav/addressbooks/{userId}/{bookId}/', [$cardDavController, 'addressBookCollection']);
$router->report('/carddav/addressbooks/{userId}/{bookId}/', [$cardDavController, 'report']);
$router->options('/carddav/addressbooks/{userId}/{bookId}/{contactId}.vcf', [$cardDavController, 'options']);
$router->get('/carddav/addressbooks/{userId}/{bookId}/{contactId}.vcf', [$cardDavController, 'getContact']);

// Impressum/Datenschutzerklärung: öffentlich, ohne Anmeldung erreichbar
// (siehe auch Footer-Links in layout.php). AuthGuard::optional() never
// redirects guests, but recognises a logged-in user so the layout shows the
// regular navigation on these pages too.
$router->get('/impressum', $auth->optional([$legalPageController, 'imprint']));
$router->get('/datenschutz', $auth->optional([$legalPageController, 'privacy']));

return $router;
