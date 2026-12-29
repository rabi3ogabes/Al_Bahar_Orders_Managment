import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, get, patch, post } from './api';
import { useAuth } from './auth';
import { DEFAULT_REPEAT_CONFIG, type RepeatConfig, type RepeatDraft, type RepeatPlan, type RepeatPreview } from './repeatOrdersCore';

/** What the store offers (cached for a few minutes; off until the server says otherwise). */
export function useRepeatConfig(): RepeatConfig {
  const q = useQuery({ queryKey: ['repeat-orders-config'], staleTime: 5 * 60_000, queryFn: async () => (await get<{ data: RepeatConfig }>('/repeat-orders/config')).data });
  return q.data ?? DEFAULT_REPEAT_CONFIG;
}

/** The customer's repeat orders, newest first, and the actions on them. Every change refreshes the list (and the plan's own page). */
export function useRepeatPlans() {
  const { user } = useAuth();
  const cfg = useRepeatConfig();
  const qc = useQueryClient();
  const list = useQuery({
    queryKey: ['repeat-orders', user?.id], enabled: !!user && cfg.enabled,
    queryFn: async () => (await get<{ data: RepeatPlan[] }>('/me/repeat-orders')).data,
  });
  const done = () => qc.invalidateQueries({ queryKey: ['repeat-orders'] });
  const act = useMutation({
    mutationFn: ({ id, action }: { id: string; action: 'skip' | 'pause' | 'resume' | 'cancel' }) => post<{ data: RepeatPlan }>(`/me/repeat-orders/${id}/${action}`, {}),
    onSettled: done,
  });
  return { cfg, list, act, refresh: done };
}

/** One plan with its last dates. */
export function useRepeatPlan(id: string | null) {
  const { user } = useAuth();
  return useQuery({ queryKey: ['repeat-orders', 'one', id], enabled: !!user && !!id, queryFn: async () => (await get<{ data: RepeatPlan }>(`/me/repeat-orders/${id}`)).data });
}

export type DraftSource = { orderId: string } | { cart: true } | { items: { variant_id: string; quantity: number }[] };

/** The set-up sheet filled from a past order, the cart or a few chosen items. */
export async function fetchDraft(src: DraftSource): Promise<RepeatDraft> {
  const query: Record<string, unknown> = 'orderId' in src ? { order_id: src.orderId } : 'cart' in src ? { source: 'cart' } : { source: 'items' };
  // items[0][variant_id]=…&items[0][quantity]=…, the form the server reads lists of objects in.
  if ('items' in src) src.items.forEach((it, i) => { query[`items[${i}][variant_id]`] = it.variant_id; query[`items[${i}][quantity]`] = it.quantity; });
  return (await get<{ data: RepeatDraft }>('/me/repeat-orders/draft', query)).data;
}

export async function fetchPreview(body: Record<string, unknown>): Promise<RepeatPreview> {
  return (await post<{ data: RepeatPreview }>('/me/repeat-orders/preview', body)).data;
}

export function useSavePlan() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ id, body }: { id?: string; body: Record<string, unknown> }) =>
      id ? patch<{ data: RepeatPlan }>(`/me/repeat-orders/${id}`, body) : post<{ data: RepeatPlan }>('/me/repeat-orders', body),
    onSettled: () => qc.invalidateQueries({ queryKey: ['repeat-orders'] }),
  });
}

/** The server's own plain sentence for a refused request, or the store's general one. */
export const repeatError = (e: unknown, fallback: string): string => (e instanceof ApiError && e.status < 500 ? e.message : fallback);
