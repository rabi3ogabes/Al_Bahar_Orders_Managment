import { useQuery } from '@tanstack/react-query';
import { get } from './api';
import { altPhoneEnabled, parseCachedConfig, productBrandVisible, referralsEnabled, walletEnabled, companyAccountsEnabled, whatsappUpdatesEnabled, type AppConfig } from './appConfigCore';

const KEY = 'albahar.app-config';

function cached(): AppConfig {
  try { return parseCachedConfig(localStorage.getItem(KEY)); } catch { return {}; }
}

/**
 * Public store settings from `/app-config`. Never blocks rendering: until the answer arrives the page uses the last value seen on this device,
 * and when there is none every switch is on (the way the store behaved before the switches existed).
 */
export function useAppConfig(): AppConfig {
  const q = useQuery({
    queryKey: ['app-config'],
    queryFn: async () => {
      const data = (await get<{ data: AppConfig }>('/app-config')).data;
      try { localStorage.setItem(KEY, JSON.stringify({ alternate_phone_enabled: data.alternate_phone_enabled, wallet_enabled: data.wallet_enabled, referrals_enabled: data.referrals_enabled, company_accounts_enabled: data.company_accounts_enabled, whatsapp_updates_enabled: data.whatsapp_updates_enabled, show_product_brand: data.show_product_brand })); } catch { /* private mode: the live value still works */ }
      return data;
    },
    placeholderData: cached,
    staleTime: 60_000,
    retry: 1,
  });
  return q.data ?? {};
}

/** Does the dashboard switch "Ask for an alternative phone number" allow the field in the profile and at checkout? */
export const useAltPhoneEnabled = (): boolean => altPhoneEnabled(useAppConfig());

/** Is the Al Bahar wallet switched on in the dashboard (Settings → Wallet)? */
export const useWalletEnabled = (): boolean => walletEnabled(useAppConfig());
/** Is refer-a-friend switched on (Marketing → Refer a friend)? */
export const useReferralsEnabled = (): boolean => referralsEnabled(useAppConfig());
/** Does the dashboard switch "Company accounts" show the company area, the checkout choice and company prices? */
export const useCompanyAccountsEnabled = (): boolean => companyAccountsEnabled(useAppConfig());
/** Are order updates on WhatsApp offered (Content → WhatsApp order updates, and WhatsApp connected)? */
export const useWhatsAppUpdatesEnabled = (): boolean => whatsappUpdatesEnabled(useAppConfig());
/** Does the dashboard switch "Show the brand name on products" show the brand line on product cards and pages? */
export const useProductBrandVisible = (): boolean => productBrandVisible(useAppConfig());
