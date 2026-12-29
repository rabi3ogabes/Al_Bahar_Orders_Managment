import { useQuery } from '@tanstack/react-query';
import { ApiError, get, post } from './api';
import { useAuth } from './auth';
import { useCompanyAccountsEnabled } from './appConfig';
import { companyPriceMap, companyView, type CompanyHome, type CompanyPrice } from './company';

/**
 * The signed-in customer's company area (`GET me/company`): their application, their company and role, invitations waiting for them.
 * Asked only while the dashboard switch is on; `null` when the server says the feature is off (the store then shows nothing about companies).
 */
export function useCompanyHome() {
  const { user } = useAuth();
  const on = useCompanyAccountsEnabled();
  return useQuery({
    queryKey: ['company', user?.id],
    enabled: !!user && on,
    staleTime: 60_000,
    retry: false,
    queryFn: async () => {
      try { return (await get<{ data: CompanyHome }>('/me/company')).data; } catch (e) {
        if (e instanceof ApiError && e.code === 'feature_disabled') return null;
        throw e;
      }
    },
  });
}

/** Is the person an active company's member (they can see company prices and order for the company)? */
export function useIsCompanyMember(): boolean {
  const home = useCompanyHome();
  return companyView(home.data) === 'member';
}

/**
 * Company prices for the variants on screen (`POST me/company/prices`), by variant id. Only for an active company's members; nothing is asked
 * otherwise. Display only: the checkout works the price out again on its own.
 */
export function useCompanyPrices(variantIds: (string | null | undefined)[], branchId?: string | null) {
  const home = useCompanyHome();
  const member = companyView(home.data) === 'member';
  const ids = [...new Set(variantIds.filter((v): v is string => !!v))].sort().slice(0, 100);
  return useQuery({
    queryKey: ['company-prices', home.data?.company?.id, ids, branchId ?? null],
    enabled: member && ids.length > 0,
    staleTime: 60_000,
    retry: false,
    queryFn: async () => companyPriceMap((await post<{ data: { prices: CompanyPrice[] } }>('/me/company/prices', { variant_ids: ids, branch_id: branchId || undefined })).data.prices),
  });
}
