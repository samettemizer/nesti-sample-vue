import { describe, expect, it } from 'vitest';
import { formatMoney } from './format';

describe('formatMoney', () => {
  it('formats amounts as US dollars without conversion', () => {
    expect(formatMoney(1250)).toBe('$1,250.00');
    expect(formatMoney(null)).toBe('$0.00');
    expect(formatMoney(undefined)).toBe('$0.00');
    expect(formatMoney(-50)).toBe('-$50.00');
  });

  it('never outputs Turkish lira', () => {
    for (const amount of [1250, 0, -50, null]) {
      expect(formatMoney(amount)).not.toContain('TRY');
      expect(formatMoney(amount)).not.toContain('₺');
    }
  });
});
