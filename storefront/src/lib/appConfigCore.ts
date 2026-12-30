// The public settings the store reads from `GET /app-config` before anyone signs in. Pure (no imports) so it runs in plain node tests (tests/app-config.test.mjs).

export interface AppConfig { alternate_phone_enabled?: boolean; returns_enabled?: boolean; /** The Al Bahar wallet (docs/api/WALLET.md). */ wallet_enabled?: boolean; /** Refer a friend (docs/api/REFERRALS.md). */ referrals_enabled?: boolean; /** Company accounts (docs/api/COMPANY_ACCOUNTS.md), off by default. */ company_accounts_enabled?: boolean; /** Order updates on WhatsApp (docs/api/WHATSAPP_UPDATES.md): on in the dashboard AND WhatsApp connected. */ whatsapp_updates_enabled?: boolean; /** "Show the brand name on products" (Settings → General & brand), off by default. */ show_product_brand?: boolean }

/** Anything but an explicit `false` means on: an older server, a failed request or a missing value never hides the field. */
export const altPhoneEnabled = (c?: { alternate_phone_enabled?: unknown } | null): boolean => c?.alternate_phone_enabled !== false;

/** Company accounts are a new feature, off until the owner turns it on: only an explicit `true` shows them (an older server never does). */
export const companyAccountsEnabled = (c?: { company_accounts_enabled?: unknown } | null): boolean => c?.company_accounts_enabled === true;

/** The last config seen on this device (so the first paint already follows the dashboard switch), or empty when there is none or it is unreadable. */
export function parseCachedConfig(raw: string | null): AppConfig {
  if (!raw) return {};
  try {
    const v = JSON.parse(raw);
    if (!v || typeof v !== 'object' || Array.isArray(v)) return {};
    const out: AppConfig = { alternate_phone_enabled: typeof v.alternate_phone_enabled === 'boolean' ? v.alternate_phone_enabled : undefined };
    // The wallet and refer-a-friend switches are kept only when known (a value never seen stays absent: both are off until the server says on).
    if (typeof v.wallet_enabled === 'boolean') out.wallet_enabled = v.wallet_enabled;
    if (typeof v.referrals_enabled === 'boolean') out.referrals_enabled = v.referrals_enabled;
    if (typeof v.company_accounts_enabled === 'boolean') out.company_accounts_enabled = v.company_accounts_enabled;
    if (typeof v.whatsapp_updates_enabled === 'boolean') out.whatsapp_updates_enabled = v.whatsapp_updates_enabled;
    if (typeof v.show_product_brand === 'boolean') out.show_product_brand = v.show_product_brand;
    return out;
  } catch { return {}; }
}

/** The wallet and refer-a-friend are off by default: only an explicit `true` from the server shows them. */
export const walletEnabled = (c?: { wallet_enabled?: unknown } | null): boolean => c?.wallet_enabled === true;
export const referralsEnabled = (c?: { referrals_enabled?: unknown } | null): boolean => c?.referrals_enabled === true;
/** WhatsApp order updates are off by default: the account switch and the checkout offer show only after an explicit `true`. */
export const whatsappUpdatesEnabled = (c?: { whatsapp_updates_enabled?: unknown } | null): boolean => c?.whatsapp_updates_enabled === true;
/** The brand line on product cards and pages is off by default (every product name already starts with its brand): only an explicit `true` shows it. */
export const productBrandVisible = (c?: { show_product_brand?: unknown } | null): boolean => c?.show_product_brand === true;
