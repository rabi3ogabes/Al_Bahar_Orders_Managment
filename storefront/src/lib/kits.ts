import { useQuery } from '@tanstack/react-query';
import { get } from './api';
import { useAuth } from './auth';
import { useBranch } from './branch';
import type { Kit } from './kitsCore';

/** Kits for a place in the store: the home page, a category, a product's page, or all of them. Priced and checked at the chosen branch. */
export function useKits(where: { home?: boolean; category?: string | null; productId?: string | null; limit?: number } = {}, enabled = true) {
  const { branchId } = useBranch();
  const { user } = useAuth();
  return useQuery({
    queryKey: ['kits', branchId, user?.id ?? null, where.home ?? false, where.category ?? null, where.productId ?? null, where.limit ?? null],
    enabled, staleTime: 60_000,
    queryFn: async () => (await get<{ data: Kit[] }>('/kits', { branch_id: branchId, home: where.home ? 1 : undefined, category: where.category || undefined, product_id: where.productId || undefined, limit: where.limit })).data,
  });
}

export function useKit(slug: string) {
  const { branchId } = useBranch();
  const { user } = useAuth();
  return useQuery({ queryKey: ['kit', slug, branchId, user?.id ?? null], enabled: !!slug, queryFn: async () => (await get<{ data: Kit }>(`/kits/${encodeURIComponent(slug)}`, { branch_id: branchId })).data });
}
