import { useQueryClient } from '@tanstack/react-query';
import { clockOffset, readMoment } from './fawran';

/** When each order answer (`order id` + its `server_now`) was first seen on this device, so later renders of the same copy keep that moment. */
const firstSeen = new Map<string, number>();

/**
 * The correction to add to `Date.now()` to get the server's time for this order (docs/api/FAWRAN.md, `fawran.server_now`): the server's
 * clock minus the device time when that answer was read. 0 without `server_now` (an older server): the device clock as it is.
 */
export function useServerClockOffset(orderId: string | null | undefined, serverNow: string | null | undefined): number {
  const qc = useQueryClient();
  if (!orderId || !serverNow) return 0;
  const key = `${orderId}|${serverNow}`;
  let seen = firstSeen.get(key);
  if (seen === undefined) {
    seen = Date.now();
    firstSeen.set(key, seen);
    if (firstSeen.size > 50) firstSeen.delete(firstSeen.keys().next().value as string);
  }
  return clockOffset(serverNow, readMoment(seen, qc.getQueryState(['order', orderId])?.dataUpdatedAt) ?? seen);
}
