<?php

// Admin dashboard module routes (prefix /admin, name admin., middleware auth + staff).

use App\Domain\Payments\Http\FawranReceiptController;
use App\Http\Controllers\Admin\CashPayoutReceiptController;
use App\Http\Controllers\Admin\CashShiftReportController;
use App\Http\Controllers\Admin\CompanyFileController;
use App\Http\Controllers\Admin\DailyClosePrintController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\PrintDocumentController;
use App\Http\Controllers\Admin\ProductLabelController;
use App\Http\Controllers\Admin\PushDeviceController;
use App\Http\Controllers\Api\V1\Admin\DeliveryRouteController;
use App\Livewire\Admin;
use Illuminate\Support\Facades\Route;

// ── Organization ──────────────────────────────────────────────────────────────
Route::get('branches', Admin\Branches\BranchIndex::class)->middleware('permission:branches.view')->name('branches.index');
Route::get('branches/create', Admin\Branches\BranchEditor::class)->middleware('permission:branches.create')->name('branches.create');
Route::get('branches/{branch}', Admin\Branches\BranchEditor::class)->middleware('permission:branches.view')->name('branches.edit');
Route::get('zones', Admin\Organization\ZoneIndex::class)->middleware('permission:zones.view')->name('zones.index');
Route::get('employees', Admin\Organization\EmployeeIndex::class)->middleware('permission:employees.view')->name('employees.index');
Route::get('employees/create', Admin\Organization\EmployeeEditor::class)->middleware('permission:employees.create')->name('employees.create');
Route::get('employees/{employee}', Admin\Organization\EmployeeEditor::class)->middleware('permission:employees.view')->name('employees.edit');
Route::get('roles', Admin\Organization\RoleIndex::class)->middleware('permission:roles.view')->name('roles.index');
Route::get('roles/create', Admin\Organization\RoleEditor::class)->middleware('permission:roles.create')->name('roles.create');
Route::get('roles/{role}', Admin\Organization\RoleEditor::class)->middleware('permission:roles.view')->name('roles.edit');
Route::get('settings', Admin\Organization\SettingsIndex::class)->middleware('permission:settings.view')->name('settings.index');
// Super admin only: the page itself refuses everyone else (SiteIconPage::mount and every action).
Route::get('site-icon', Admin\Organization\SiteIconPage::class)->middleware('permission:settings.view')->name('site-icon');
Route::get('app-first-page', Admin\Organization\IntroWelcomePage::class)->middleware('permission:settings.view')->name('intro-welcome');
Route::get('push', Admin\Organization\PushNotificationsPage::class)->middleware('permission:settings.view')->name('push.index');
Route::get('messaging-providers', Admin\Organization\MessagingProvidersPage::class)->middleware('permission:settings.view')->name('providers.index');
Route::post('push/devices', [PushDeviceController::class, 'store'])->middleware(['permission:settings.view', 'throttle:20,1,push-devices'])->name('push.devices.store');

// ── Insights ──────────────────────────────────────────────────────────────────
Route::get('audit', Admin\Organization\AuditIndex::class)->middleware('permission:audit.view')->name('audit.index');

// ── Catalog ───────────────────────────────────────────────────────────────────
Route::get('products', Admin\Catalog\ProductIndex::class)->middleware('permission:catalog.view')->name('products.index');
Route::get('products/create', Admin\Catalog\ProductEditor::class)->middleware('permission:catalog.create')->name('products.create');
// Printable A4 sheet of barcode labels for the products picked in the list (before products/{product}, which would take "labels" for an id).
Route::get('products/labels', [ProductLabelController::class, 'sheet'])->middleware('permission:catalog.view')->name('products.labels');
Route::get('products/{product}', Admin\Catalog\ProductEditor::class)->middleware('permission:catalog.view')->name('products.edit');
Route::get('categories', Admin\Catalog\CategoryIndex::class)->middleware('permission:catalog.view')->name('categories.index');
Route::get('brands', Admin\Catalog\BrandIndex::class)->middleware('permission:catalog.view')->name('brands.index');
Route::get('attributes', Admin\Catalog\AttributeIndex::class)->middleware('permission:catalog.view')->name('attributes.index');
Route::get('imports', Admin\Catalog\ImportIndex::class)->middleware('permission:catalog.create')->name('imports.index');

// ── Inventory ─────────────────────────────────────────────────────────────────
Route::get('inventory', Admin\Inventory\StockIndex::class)->middleware('permission:inventory.view')->name('inventory.index');
Route::get('inventory/movements', Admin\Inventory\MovementIndex::class)->middleware('permission:inventory.view')->name('inventory.movements');
Route::get('inventory/planning', Admin\Inventory\StockPlanningIndex::class)->middleware('permission:inventory.view')->name('stock-planning.index');
Route::get('adjustments', Admin\Inventory\AdjustmentIndex::class)->middleware('permission:inventory.create,inventory.approve')->name('adjustments.index');
Route::get('transfers', Admin\Inventory\TransferIndex::class)->middleware('permission:transfers.view')->name('transfers.index');
Route::get('transfers/{transfer}', Admin\Inventory\TransferShow::class)->middleware('permission:transfers.view')->name('transfers.show');
Route::get('stocktaking', Admin\Inventory\StocktakingIndex::class)->middleware('permission:stocktaking.view')->name('stocktaking.index');
Route::get('stocktaking/{session}', Admin\Inventory\StocktakingShow::class)->middleware('permission:stocktaking.view')->name('stocktaking.show');
Route::get('purchase-orders', Admin\Inventory\PurchaseOrderIndex::class)->middleware('permission:purchasing.view')->name('purchase-orders.index');
Route::get('purchase-orders/{po}', Admin\Inventory\PurchaseOrderShow::class)->middleware('permission:purchasing.view')->name('purchase-orders.show');
Route::get('suppliers', Admin\Inventory\SupplierIndex::class)->middleware('permission:suppliers.view')->name('suppliers.index');

// ── Sales ─────────────────────────────────────────────────────────────────────
Route::get('orders', Admin\Sales\OrderIndex::class)->middleware('permission:orders.view')->name('orders.index');
Route::get('orders/create', Admin\Sales\OrderCreate::class)->middleware('permission:orders.create')->name('orders.create');
Route::get('orders/{order}', Admin\Sales\OrderShow::class)->middleware('permission:orders.view')->name('orders.show');
Route::get('orders/{order}/invoice', [DocumentController::class, 'invoice'])->middleware('permission:orders.view')->name('orders.invoice');
// Printed picking list and delivery note of a branch part, or of a batch of parts, as a PDF (docs/guides/PICKING_LIST_AND_DELIVERY_NOTE.md). Same access as viewing the order.
Route::get('print/picking-list/{fulfillment}', [PrintDocumentController::class, 'pickingPart'])->middleware(['permission:orders.view', 'throttle:60,1,print-part'])->name('print.picking.part');
Route::get('print/delivery-note/{fulfillment}', [PrintDocumentController::class, 'notePart'])->middleware(['permission:orders.view', 'throttle:60,1,print-part'])->name('print.note.part');
Route::get('print/picking-lists', [PrintDocumentController::class, 'pickingBatch'])->middleware(['permission:orders.view', 'throttle:20,1,print-batch'])->name('print.picking.batch');
Route::get('print/delivery-notes', [PrintDocumentController::class, 'noteBatch'])->middleware(['permission:orders.view', 'throttle:20,1,print-batch'])->name('print.note.batch');
Route::get('abandoned-orders', Admin\Sales\AbandonedCartsIndex::class)->middleware('permission:orders.view')->name('sales.abandoned');
Route::get('repeat-orders', Admin\Sales\RepeatOrdersIndex::class)->middleware('permission:orders.view')->name('sales.repeat-orders');
Route::get('pickup', Admin\Sales\PickupIndex::class)->middleware('permission:pickup.view')->name('pickup.index');
Route::get('pickup/scan', Admin\Sales\PickupScanner::class)->middleware('permission:pickup.view')->name('pickup.scan');
Route::get('deliveries', Admin\Sales\DeliveryIndex::class)->middleware('permission:deliveries.view')->name('deliveries.index');
Route::get('deliveries/{delivery}/route', [DeliveryRouteController::class, 'show'])->middleware('permission:deliveries.view')->name('deliveries.route');
Route::get('fleet', Admin\Sales\FleetMap::class)->middleware('permission:deliveries.view')->name('fleet');
Route::get('driver', Admin\Sales\DriverConsole::class)->middleware('permission:deliveries.edit')->name('driver');
Route::get('customers', Admin\Sales\CustomerIndex::class)->middleware('permission:customers.view')->name('customers.index');
// Customer value: top customers, repeat buyers, who has gone quiet (docs/guides/OWNER_PACK_AND_CUSTOMER_VALUE.md). Before customers/{customer}, which would take "value" for an id.
Route::get('customers/value', Admin\Sales\CustomerValuePage::class)->middleware('permission:customers.view')->name('customer-value.index');
Route::get('customers/{customer}', Admin\Sales\CustomerShow::class)->middleware('permission:customers.view')->name('customers.show');
// Company accounts (docs/api/COMPANY_ACCOUNTS.md): applications, companies, their prices, members and account. Before companies/{company}.
Route::get('companies', Admin\Sales\CompanyIndex::class)->middleware('permission:companies.view')->name('companies.index');
Route::get('companies/applications/{application}', Admin\Sales\CompanyApplicationShow::class)->middleware('permission:companies.view')->name('companies.application');
Route::get('companies/applications/{application}/document', [CompanyFileController::class, 'document'])->middleware(['signed', 'permission:companies.view', 'throttle:30,1'])->name('companies.document');
Route::get('companies/{company}/statement.pdf', [CompanyFileController::class, 'statement'])->middleware(['permission:companies.view', 'throttle:20,1'])->name('companies.statement');
Route::get('companies/{company}', Admin\Sales\CompanyShow::class)->middleware('permission:companies.view')->name('companies.show');
Route::get('returns', Admin\Sales\ReturnIndex::class)->middleware('permission:orders.view')->name('returns.index');

// ── Finance ───────────────────────────────────────────────────────────────────
Route::get('payments', Admin\Finance\PaymentIndex::class)->middleware('permission:payments.view')->name('payments.index');
Route::get('payments/{payment}', Admin\Finance\PaymentShow::class)->middleware('permission:payments.view')->name('payments.show');
Route::get('cash', Admin\Finance\CashIndex::class)->middleware('permission:payments.view')->name('cash.index');
// The printable Z-report of a closed cash shift (docs/guides/CASH_SHIFT.md).
Route::get('cash/shifts/{shift}/z-report', [CashShiftReportController::class, 'show'])->middleware('permission:payments.view')->name('cash.shifts.report');
// The same Z-report as a PDF file, and the private receipt photo of a petty-cash payout (docs/guides/ASSEMBLY_SALES_AND_PETTY_CASH.md).
Route::get('cash/shifts/{shift}/z-report.pdf', [CashShiftReportController::class, 'pdf'])->middleware('permission:payments.view')->name('cash.shifts.report.pdf');
Route::get('cash/payouts/{payout}/receipt', [CashPayoutReceiptController::class, 'show'])->middleware('permission:payments.view')->name('cash.payouts.receipt');
Route::get('refunds', Admin\Finance\RefundIndex::class)->middleware('permission:refunds.view')->name('refunds.index');
// Fawran bank transfers to verify (docs/api/FAWRAN.md), and the page's settings tab; the receipt only through a short-lived signed link.
Route::get('fawran-transfers', Admin\Finance\FawranTransferIndex::class)->middleware('permission:payments.verify_transfer,settings.view')->name('fawran.index');
Route::get('fawran-transfers/{transfer}/receipt', [FawranReceiptController::class, 'show'])->middleware('signed')->name('fawran.receipt');
// Matching the bank statement with the Fawran transfers (docs/api/FAWRAN.md, "Bank statement matching"): upload, columns, suggestions, confirm.
Route::get('fawran-transfers/statements', Admin\Finance\BankStatementIndex::class)->middleware('permission:payments.verify_transfer')->name('fawran.statements');
Route::get('fawran-transfers/statements/{statement}', Admin\Finance\BankStatementShow::class)->middleware('permission:payments.verify_transfer')->name('fawran.statements.show');
Route::get('wallet', Admin\Wallet\WalletIndex::class)->middleware('permission:wallet.view')->name('wallet.index'); // customer wallets: docs/api/WALLET.md
Route::get('payment-alerts', Admin\Finance\PaymentAlertIndex::class)->middleware('permission:payments.view')->name('payment-alerts.index');
Route::get('reconciliation', Admin\Finance\ReconciliationIndex::class)->middleware('permission:reconciliation.view')->name('reconciliation.index');

// ── Auctions ──────────────────────────────────────────────────────────────────
Route::get('auctions', Admin\Auctions\AuctionIndex::class)->middleware('permission:auctions.view')->name('auctions.index');
Route::get('auctions/create', Admin\Auctions\AuctionEditor::class)->middleware('permission:auctions.create')->name('auctions.create');
Route::get('auctions/{auction}', Admin\Auctions\AuctionEditor::class)->middleware('permission:auctions.view')->name('auctions.edit');
Route::get('auction-lots/{lot}/console', Admin\Auctions\AuctionConsole::class)->middleware('permission:auctions.view')->name('auctions.console');

// ── Marketing ─────────────────────────────────────────────────────────────────
Route::get('promotions', Admin\Marketing\PromotionIndex::class)->middleware('permission:marketing.view')->name('promotions.index');
Route::get('offer-return', Admin\Marketing\OfferReturnPage::class)->middleware('permission:marketing.view')->name('offer-return.index');
Route::get('deals', Admin\Marketing\DealIndex::class)->middleware('permission:marketing.view')->name('deals.index');
Route::get('kits', Admin\Kits\KitIndex::class)->middleware('permission:kits.view')->name('kits.index');
Route::get('journeys', Admin\Marketing\JourneyIndex::class)->middleware('permission:marketing.view')->name('journeys.index');
Route::get('running-low', Admin\Marketing\RunningLowPage::class)->middleware('permission:marketing.view')->name('running-low.index');
Route::get('messages', Admin\Messaging\MessageHistory::class)->middleware('permission:notifications.view')->name('messages.index');
Route::get('referrals', Admin\Marketing\ReferralIndex::class)->middleware('permission:marketing.view')->name('referrals.index');
Route::get('campaigns', Admin\Marketing\CampaignIndex::class)->middleware('permission:marketing.view')->name('campaigns.index');
Route::get('loyalty', Admin\Marketing\LoyaltyIndex::class)->middleware('permission:loyalty.view')->name('loyalty.index');
Route::get('reviews', Admin\Marketing\ReviewIndex::class)->middleware('permission:reviews.view')->name('reviews.index');
Route::get('support', Admin\Marketing\SupportIndex::class)->middleware('permission:support.view')->name('support.index');

// ── Content ───────────────────────────────────────────────────────────────────
Route::get('homepage', Admin\Content\HomepageIndex::class)->middleware('permission:cms.view')->name('homepage.index');
Route::get('banners', Admin\Content\BannerIndex::class)->middleware('permission:cms.view')->name('banners.index');
Route::get('rooms', Admin\Content\RoomIndex::class)->middleware('permission:cms.view')->name('rooms.index');
Route::get('appearance', Admin\Content\ThemeIndex::class)->middleware('permission:cms.view')->name('appearance.index');
Route::get('appearance/designs', Admin\Content\DesignIndex::class)->middleware('permission:cms.view')->name('appearance.designs');
Route::get('appearance/footer', Admin\Content\AppFooterIndex::class)->middleware('permission:cms.view')->name('appearance.footer');
Route::get('appearance/background', Admin\Content\BackdropIndex::class)->middleware('permission:cms.view')->name('appearance.background');
Route::get('pages', Admin\Content\PageIndex::class)->middleware('permission:cms.view')->name('pages.index');
Route::get('notification-templates', Admin\Content\NotificationTemplateIndex::class)->middleware('permission:notifications.view')->name('notification-templates.index');
Route::get('notification-rules', Admin\Content\NotificationRulesIndex::class)->middleware('permission:notifications.view')->name('notification-rules');
// WhatsApp order updates: the switch, the templates per event, their status and a test send (docs/api/WHATSAPP_UPDATES.md).
Route::get('whatsapp-updates', Admin\Content\WhatsAppUpdatesPage::class)->middleware('permission:notifications.view')->name('whatsapp-updates');

// ── Insights ──────────────────────────────────────────────────────────────────
Route::get('app-updates', Admin\Organization\AppUpdatesPage::class)->middleware('permission:settings.view')->name('app-updates.index');
Route::get('issues', Admin\Insights\IssueIndex::class)->middleware('permission:orders.view')->name('issues.index');
Route::get('partners', Admin\Insights\PartnerAccessPage::class)->middleware('permission:settings.view')->name('partners.index');
Route::get('reports', Admin\Insights\ReportIndex::class)->middleware('permission:reports.view')->name('reports.index');
// The owner's pack: the daily close per branch (with a printable page) and the weekly owner pack (docs/guides/OWNER_PACK_AND_CUSTOMER_VALUE.md).
Route::get('daily-close', Admin\Insights\DailyClosePage::class)->middleware('permission:reports.view')->name('daily-close.index');
Route::get('daily-close/print', [DailyClosePrintController::class, 'show'])->middleware('permission:reports.view')->name('daily-close.print');
Route::get('owner-pack', Admin\Insights\OwnerPackPage::class)->middleware('permission:settings.view')->name('owner-pack.index');
// The branch and driver scorecard (docs/guides/BRANCH_AND_DRIVER_SCORECARD.md): reports.view, limited on the server to the viewer's own branches.
Route::get('scorecard', Admin\Insights\ScorecardPage::class)->middleware('permission:reports.view')->name('scorecard.index');
Route::get('ratings', Admin\Ratings\RatingIndex::class)->middleware('permission:ratings.view')->name('ratings.index');
Route::get('exports', Admin\Insights\ExportIndex::class)->middleware('permission:reports.export')->name('exports.index');
Route::get('exports/{export}/download', [DocumentController::class, 'export'])->middleware('permission:reports.export')->name('exports.download');
