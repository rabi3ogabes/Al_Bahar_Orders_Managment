import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { del, get, post, put } from './api';
import { useAuth } from './auth';
import { useBranch } from './branch';
import { DEFAULT_LOW_PREFS, type LowPreferences, type LowScreen, type ReorderResult } from './runningLowCore';

/** Whether the store sends "Running low?" reminders at all (off until the owner switches it on). */
export function useRunningLowConfig(): boolean {
  const q = useQuery({ queryKey: ['running-low-config'], staleTime: 5 * 60_000, queryFn: async () => (await get<{ data: { enabled: boolean } }>('/running-low/config')).data });
  return !!q.data?.enabled;
}

/** The "Reorder these" screen: what is probably running low, and the one-tap reorder into the cart. */
export function useRunningLow(reminderId: string | null) {
  const { user } = useAuth();
  const enabled = useRunningLowConfig();
  const qc = useQueryClient();
  // Stock is checked at the customer's chosen branch when there is one (else across the store).
  const { branchId } = useBranch();
  const screen = useQuery({
    queryKey: ['running-low', user?.id, reminderId, branchId], enabled: !!user && enabled,
    queryFn: async () => (await get<{ data: LowScreen }>('/me/running-low', { reminder_id: reminderId ?? undefined, branch_id: branchId ?? undefined })).data,
  });
  const reorder = useMutation({
    mutationFn: async (body: Record<string, unknown>) => (await post<{ data: ReorderResult }>('/me/running-low/reorder', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['cart'] }),
  });
  return { enabled, screen, reorder };
}

/** "Running low?" reminders on or off, and the products the customer asked not to hear about. */
export function useLowPreferences() {
  const { user } = useAuth();
  const enabled = useRunningLowConfig();
  const qc = useQueryClient();
  const key = ['running-low-prefs', user?.id];
  const prefs = useQuery({ queryKey: key, enabled: !!user && enabled, queryFn: async () => (await get<{ data: LowPreferences }>('/me/running-low/preferences')).data });
  const set = (r: { data: LowPreferences }) => { qc.setQueryData(key, r.data); void qc.invalidateQueries({ queryKey: ['running-low'] }); };
  const muteAll = useMutation({ mutationFn: (on: boolean) => put<{ data: LowPreferences }>('/me/running-low/preferences', { all_muted: on }), onSuccess: set });
  const mute = useMutation({ mutationFn: (productId: string) => post<{ data: LowPreferences }>('/me/running-low/mutes', { product_id: productId }), onSuccess: set });
  const unmute = useMutation({ mutationFn: (productId: string) => del<{ data: LowPreferences }>(`/me/running-low/mutes/${productId}`), onSuccess: set });
  return { enabled, prefs: prefs.data ?? DEFAULT_LOW_PREFS, loading: !!user && enabled && prefs.isLoading, muteAll, mute, unmute };
}
