<?php
/**
 * <head> of the customer-facing pages (Migration 205), see
 * public/assets/css/portal.css.
 *
 * @var string $pageTitle
 */

use App\Infrastructure\Http\CompanyBranding;

use function App\Infrastructure\Http\e;

$favicon = CompanyBranding::faviconUrl();
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0b1020">
<meta name="robots" content="noindex">
<title><?= e($pageTitle) ?></title>
<?php if ($favicon !== null): ?><link rel="icon" href="<?= e($favicon) ?>"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/portal.css">
