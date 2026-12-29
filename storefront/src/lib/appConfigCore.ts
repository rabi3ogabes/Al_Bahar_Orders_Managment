// The public settings the store reads from `GET /app-config` before anyone signs in. Pure (no imports) so it runs in plain node tests (tests/app-config.test.mjs).

export interface AppConfig { alternate_phone_enabled?: boolean; returns_enabled?: boolean; /** Company accounts (docs/api/COMPANY_ACCOUNTS.md), off by default. */ company_accounts_enabled?: boolean }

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
    if (typeof v.company_accounts_enabled === 'boolean') out.company_accounts_enabled = v.company_accounts_enabled;
    return out;
  } catch { return {}; }
}
