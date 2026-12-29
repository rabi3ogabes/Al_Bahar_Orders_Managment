<?php

namespace App\Support;

use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use Illuminate\Support\Facades\Route;

/**
 * Role-aware admin navigation. Visibility is a UX convenience only — every route and action
 * is independently authorized server-side.
 */
final class AdminNavigation
{
    /** @return list<array{label: string, items: list<array>}> */
    public static function for(User $user): array
    {
        $acl = app(AccessControl::class);
        $groups = [
            ['label' => 'nav.overview', 'items' => [
                ['label' => 'nav.dashboard', 'route' => 'admin.dashboard', 'icon' => 'dashboard', 'permission' => 'dashboard.view'],
            ]],
            // Live Operations Control: whatever waits for a person. Anyone who can see orders, deliveries, payments or pickups gets it ('any' = one of these is enough).
            ['label' => 'ops_live.page.eyebrow', 'items' => [
                ['label' => 'ops_live.nav_attention', 'route' => 'admin.operations.attention', 'icon' => 'bell-ring', 'permission' => 'orders.view', 'any' => ['deliveries.view', 'payments.view', 'pickup.view'], 'badge' => 'attention'],
                ['label' => 'ops_board.nav', 'route' => 'admin.operations.board', 'icon' => 'columns', 'permission' => 'orders.view'],
            ]],
            ['label' => 'nav.sales', 'items' => [
                ['label' => 'nav.new_order', 'route' => 'admin.orders.create', 'icon' => 'plus', 'permission' => 'orders.create'],
                ['label' => 'nav.orders', 'route' => 'admin.orders.index', 'icon' => 'bag', 'permission' => 'orders.view'],
                ['label' => 'nav.abandoned', 'route' => 'admin.sales.abandoned', 'icon' => 'cart', 'permission' => 'orders.view', 'badge' => 'abandoned'],
                ['label' => 'repeat_orders.admin.nav', 'route' => 'admin.sales.repeat-orders', 'icon' => 'refresh', 'permission' => 'orders.view'],
                ['label' => 'nav.pickup', 'route' => 'admin.pickup.index', 'icon' => 'qr', 'permission' => 'pickup.view'],
                ['label' => 'nav.deliveries', 'route' => 'admin.deliveries.index', 'icon' => 'truck', 'permission' => 'deliveries.view'],
                ['label' => 'nav.fleet', 'route' => 'admin.fleet', 'icon' => 'map-pin', 'permission' => 'deliveries.view'],
                ['label' => 'nav.driver', 'route' => 'admin.driver', 'icon' => 'phone', 'permission' => 'deliveries.edit', 'drivers_only' => true],
                ['label' => 'nav.customers', 'route' => 'admin.customers.index', 'icon' => 'users', 'permission' => 'customers.view'],
                ['label' => 'customer_value.nav', 'route' => 'admin.customer-value.index', 'icon' => 'crown', 'permission' => 'customers.view'],
                ['label' => 'nav.companies', 'route' => 'admin.companies.index', 'icon' => 'building', 'permission' => 'companies.view'],
                ['label' => 'nav.returns', 'route' => 'admin.returns.index', 'icon' => 'refund', 'permission' => 'orders.view'],
            ]],
            ['label' => 'nav.catalog', 'items' => [
                ['label' => 'nav.products', 'route' => 'admin.products.index', 'icon' => 'sofa', 'permission' => 'catalog.view'],
                ['label' => 'nav.categories', 'route' => 'admin.categories.index', 'icon' => 'layers', 'permission' => 'catalog.view'],
                ['label' => 'nav.brands', 'route' => 'admin.brands.index', 'icon' => 'crown', 'permission' => 'catalog.view'],
                ['label' => 'nav.attributes', 'route' => 'admin.attributes.index', 'icon' => 'tag', 'permission' => 'catalog.view'],
                ['label' => 'nav.imports', 'route' => 'admin.imports.index', 'icon' => 'upload', 'permission' => 'catalog.create'],
            ]],
            ['label' => 'nav.inventory', 'items' => [
                ['label' => 'nav.stock', 'route' => 'admin.inventory.index', 'icon' => 'boxes', 'permission' => 'inventory.view'],
                ['label' => 'nav.stock_planning', 'route' => 'admin.stock-planning.index', 'icon' => 'clipboard', 'permission' => 'inventory.view'],
                ['label' => 'nav.movements', 'route' => 'admin.inventory.movements', 'icon' => 'history', 'permission' => 'inventory.view'],
                ['label' => 'nav.adjustments', 'route' => 'admin.adjustments.index', 'icon' => 'scale', 'permission' => 'inventory.create'],
                ['label' => 'nav.transfers', 'route' => 'admin.transfers.index', 'icon' => 'transfer', 'permission' => 'transfers.view'],
                ['label' => 'nav.stocktaking', 'route' => 'admin.stocktaking.index', 'icon' => 'clipboard', 'permission' => 'stocktaking.view'],
                ['label' => 'nav.purchase_orders', 'route' => 'admin.purchase-orders.index', 'icon' => 'receipt', 'permission' => 'purchasing.view'],
                ['label' => 'nav.suppliers', 'route' => 'admin.suppliers.index', 'icon' => 'building', 'permission' => 'suppliers.view'],
            ]],
            ['label' => 'nav.finance', 'items' => [
                ['label' => 'nav.payments', 'route' => 'admin.payments.index', 'icon' => 'credit-card', 'permission' => 'payments.view'],
                ['label' => 'nav.cash', 'route' => 'admin.cash.index', 'icon' => 'cash', 'permission' => 'payments.view'],
                ['label' => 'fawran.nav', 'route' => 'admin.fawran.index', 'icon' => 'wallet', 'permission' => 'payments.verify_transfer', 'any' => ['settings.view'], 'badge' => 'fawran'],
                ['label' => 'nav.refunds', 'route' => 'admin.refunds.index', 'icon' => 'refund', 'permission' => 'refunds.view'],
                ['label' => 'wallet.admin.nav', 'route' => 'admin.wallet.index', 'icon' => 'wallet', 'permission' => 'wallet.view'],
                ['label' => 'payment_alerts.nav', 'route' => 'admin.payment-alerts.index', 'icon' => 'alert', 'permission' => 'payments.view'],
                ['label' => 'nav.reconciliation', 'route' => 'admin.reconciliation.index', 'icon' => 'scale', 'permission' => 'reconciliation.view'],
            ]],
            ['label' => 'nav.auctions', 'items' => [
                ['label' => 'nav.auctions_all', 'route' => 'admin.auctions.index', 'icon' => 'gavel', 'permission' => 'auctions.view'],
            ]],
            ['label' => 'nav.marketing', 'items' => [
                ['label' => 'nav.promotions', 'route' => 'admin.promotions.index', 'icon' => 'percent', 'permission' => 'marketing.view'],
                ['label' => 'offer_return.nav', 'route' => 'admin.offer-return.index', 'icon' => 'scale', 'permission' => 'marketing.view'],
                ['label' => 'nav.deals', 'route' => 'admin.deals.index', 'icon' => 'flame', 'permission' => 'marketing.view'],
                ['label' => 'kits.nav', 'route' => 'admin.kits.index', 'icon' => 'gift', 'permission' => 'kits.view'],
                ['label' => 'nav.campaigns', 'route' => 'admin.campaigns.index', 'icon' => 'megaphone', 'permission' => 'marketing.view'],
                ['label' => 'nav.journeys', 'route' => 'admin.journeys.index', 'icon' => 'gift', 'permission' => 'marketing.view'],
                ['label' => 'reminders.admin.nav', 'route' => 'admin.running-low.index', 'icon' => 'bell-ring', 'permission' => 'marketing.view'],
                ['label' => 'nav.customer_messages', 'route' => 'admin.messages.index', 'icon' => 'megaphone', 'permission' => 'notifications.view'],
                ['label' => 'nav.referrals', 'route' => 'admin.referrals.index', 'icon' => 'users', 'permission' => 'marketing.view'],
                ['label' => 'nav.loyalty', 'route' => 'admin.loyalty.index', 'icon' => 'gift', 'permission' => 'loyalty.view'],
                ['label' => 'nav.reviews', 'route' => 'admin.reviews.index', 'icon' => 'star', 'permission' => 'reviews.view'],
                ['label' => 'nav.support', 'route' => 'admin.support.index', 'icon' => 'life-buoy', 'permission' => 'support.view'],
            ]],
            ['label' => 'nav.content', 'items' => [
                ['label' => 'nav.homepage', 'route' => 'admin.homepage.index', 'icon' => 'sparkles', 'permission' => 'cms.view'],
                ['label' => 'nav.banners', 'route' => 'admin.banners.index', 'icon' => 'image', 'permission' => 'cms.view'],
                ['label' => 'nav.rooms', 'route' => 'admin.rooms.index', 'icon' => 'home', 'permission' => 'cms.view'],
                ['label' => 'nav.appearance', 'route' => 'admin.appearance.index', 'icon' => 'sparkles', 'permission' => 'cms.view'],
                ['label' => 'nav.store_design', 'route' => 'admin.appearance.designs', 'icon' => 'layers', 'permission' => 'cms.view'],
                ['label' => 'nav.app_footer', 'route' => 'admin.appearance.footer', 'icon' => 'menu', 'permission' => 'cms.view'],
                ['label' => 'nav.page_background', 'route' => 'admin.appearance.background', 'icon' => 'building', 'permission' => 'cms.view'],
                ['label' => 'nav.pages', 'route' => 'admin.pages.index', 'icon' => 'file-text', 'permission' => 'cms.view'],
                ['label' => 'nav.notification_templates', 'route' => 'admin.notification-templates.index', 'icon' => 'bell', 'permission' => 'notifications.view'],
                ['label' => 'nav.notification_rules', 'route' => 'admin.notification-rules', 'icon' => 'sliders', 'permission' => 'notifications.view'],
                ['label' => 'nav.whatsapp_updates', 'route' => 'admin.whatsapp-updates', 'icon' => 'whatsapp', 'permission' => 'notifications.view'],
            ]],
            ['label' => 'nav.insights', 'items' => [
                ['label' => 'nav.issues', 'route' => 'admin.issues.index', 'icon' => 'alert', 'permission' => 'orders.view'],
                ['label' => 'nav.partners', 'route' => 'admin.partners.index', 'icon' => 'users', 'permission' => 'settings.view'],
                ['label' => 'nav.reports', 'route' => 'admin.reports.index', 'icon' => 'chart', 'permission' => 'reports.view'],
                ['label' => 'daily_close.title', 'route' => 'admin.daily-close.index', 'icon' => 'clipboard', 'permission' => 'reports.view'],
                ['label' => 'owner_pack.nav', 'route' => 'admin.owner-pack.index', 'icon' => 'mail', 'permission' => 'settings.view'],
                ['label' => 'scorecard.nav', 'route' => 'admin.scorecard.index', 'icon' => 'timer', 'permission' => 'reports.view'],
                ['label' => 'ratings.nav', 'route' => 'admin.ratings.index', 'icon' => 'star', 'permission' => 'ratings.view'],
                ['label' => 'nav.exports', 'route' => 'admin.exports.index', 'icon' => 'download', 'permission' => 'reports.export'],
                ['label' => 'nav.audit', 'route' => 'admin.audit.index', 'icon' => 'history', 'permission' => 'audit.view'],
            ]],
            ['label' => 'nav.organization', 'items' => [
                ['label' => 'nav.branches', 'route' => 'admin.branches.index', 'icon' => 'store', 'permission' => 'branches.view'],
                ['label' => 'nav.zones', 'route' => 'admin.zones.index', 'icon' => 'map', 'permission' => 'zones.view'],
                ['label' => 'nav.employees', 'route' => 'admin.employees.index', 'icon' => 'user', 'permission' => 'employees.view'],
                ['label' => 'nav.roles', 'route' => 'admin.roles.index', 'icon' => 'shield', 'permission' => 'roles.view'],
                ['label' => 'nav.delivery_providers', 'route' => 'admin.delivery-providers.index', 'icon' => 'truck', 'permission' => 'settings.view'],
                ['label' => 'nav.intro_welcome', 'route' => 'admin.intro-welcome', 'icon' => 'sparkles', 'permission' => 'settings.view'],
                ['label' => 'nav.app_updates', 'route' => 'admin.app-updates.index', 'icon' => 'phone', 'permission' => 'settings.view'],
                ['label' => 'nav.push', 'route' => 'admin.push.index', 'icon' => 'bell-ring', 'permission' => 'settings.view'],
                ['label' => 'nav.providers', 'route' => 'admin.providers.index', 'icon' => 'message', 'permission' => 'settings.view'],
                ['label' => 'nav.site_icon', 'route' => 'admin.site-icon', 'icon' => 'image', 'permission' => 'settings.view', 'super_admin_only' => true],
                ['label' => 'nav.settings', 'route' => 'admin.settings.index', 'icon' => 'settings', 'permission' => 'settings.view'],
            ]],
        ];

        $isDriver = BranchEmployee::where('user_id', $user->id)->where('is_active', true)->where('is_delivery_driver', true)->exists();
        $out = [];
        foreach ($groups as $group) {
            $items = array_values(array_filter($group['items'], fn ($i) => Route::has($i['route']) && collect([$i['permission'], ...($i['any'] ?? [])])->contains(fn ($p) => $acl->allows($user, $p)) && (empty($i['super_admin_only']) || $user->isSuperAdmin()) && (empty($i['drivers_only']) || $isDriver)));
            if ($items) {
                $out[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $out;
    }
}
