import { describe, expect, it } from 'vitest';
import { isOverdue } from '@/shared/format';

describe('isOverdue', () => {
  const today = new Date(2026, 2, 10, 12, 0, 0);

  it('is true for an accrual due yesterday', () => {
    expect(isOverdue('2026-03-09', 'Accrual', today)).toBe(true);
  });

  it('is false for an accrual due today', () => {
    expect(isOverdue('2026-03-10', 'Accrual', today)).toBe(false);
  });

  it('is false for an accrual due tomorrow', () => {
    expect(isOverdue('2026-03-11', 'Accrual', today)).toBe(false);
  });

  it('is false for an accrual without a due date', () => {
    expect(isOverdue(null, 'Accrual', today)).toBe(false);
    expect(isOverdue('', 'Accrual', today)).toBe(false);
  });

  it('is false for a payment with a past due date', () => {
    expect(isOverdue('2026-01-01', 'Payment', today)).toBe(false);
  });

  it('uses the local date just after midnight', () => {
    const justAfterMidnight = new Date(2026, 2, 10, 0, 30, 0);
    expect(isOverdue('2026-03-09', 'Accrual', justAfterMidnight)).toBe(true);
    expect(isOverdue('2026-03-10', 'Accrual', justAfterMidnight)).toBe(false);
  });
});
