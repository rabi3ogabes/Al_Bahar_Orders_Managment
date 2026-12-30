// Home page grids: pure helpers (tests/homeGrid.test.mjs). No imports, so they run in plain node.
// Class names are written out in full so Tailwind finds them when it builds the CSS.

const SMALL: Record<number, string> = { 1: 'lg:grid-cols-2', 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4' };

/**
 * Columns for the "Shop by category" tiles, so the last row is never one tile on its own:
 * up to four fill one row; six make two rows of three on a laptop and one row of six on a wide screen;
 * five, or more than six, keep rows of five.
 */
export const categoryColumns = (n: number): string => SMALL[n] ?? (n === 6 ? 'lg:grid-cols-3 xl:grid-cols-6' : 'lg:grid-cols-5');
