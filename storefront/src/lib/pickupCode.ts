/**
 * The short code under the pickup QR ("K7M-4QX"), for when the counter cannot scan it. The server derives it with the pass
 * (`manual_code` of GET /orders/{id}/fulfillments/{fid}/pickup-pass) and changes it with the pass; staff type it at the counter.
 */

/** The code as a screen reader should say it: one character at a time ("K 7 M 4 Q X"), not as a word. */
export const spellPickupCode = (code: string): string => code.replace(/[\s-]+/g, '').split('').join(' ');
