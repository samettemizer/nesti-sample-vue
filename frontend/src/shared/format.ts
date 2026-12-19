import type { TransactionDirection } from '@/types/api';

const moneyFormatter = new Intl.NumberFormat('en-US', {
  style: 'currency',
  currency: 'TRY',
  minimumFractionDigits: 2,
  maximumFractionDigits: 2
});

const dateFormatter = new Intl.DateTimeFormat('en-US', {
  day: '2-digit',
  month: '2-digit',
  year: '2-digit'
});

const dateTimeFormatter = new Intl.DateTimeFormat('en-US', {
  day: '2-digit',
  month: '2-digit',
  year: '2-digit',
  hour: '2-digit',
  minute: '2-digit'
});

export function formatMoney(amount: number | null | undefined): string {
  return moneyFormatter.format(amount ?? 0);
}

/** The API represents DateOnly fields as "yyyy-MM-dd" strings. */
export function formatDate(date: string | null | undefined): string {
  if (!date) {
    return '-';
  }

  const [year, month, day] = date.split('-').map(Number);
  if (!year || !month || !day) {
    return '-';
  }

  return dateFormatter.format(new Date(year, month - 1, day));
}

export function formatDateTime(time: string | null | undefined): string {
  return time ? dateTimeFormatter.format(new Date(time)) : '-';
}

export function formatPeriod(year: number | null | undefined, month: number | null | undefined): string {
  if (!year || !month) {
    return '-';
  }

  return `${String(month).padStart(2, '0')}.${year}`;
}

/** Converts a Date object to the local "yyyy-MM-dd" string expected by the API (without a UTC shift). */
export function toDateText(date: Date | null | undefined): string | null {
  if (!date) {
    return null;
  }

  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
}

/** An accrual is overdue when its date-only due date is before the user's local today. */
export function isOverdue(
  dueDate: string | null | undefined,
  direction: TransactionDirection,
  today: Date = new Date()
): boolean {
  if (direction !== 'Accrual' || !dueDate) {
    return false;
  }

  // Both sides are local "yyyy-MM-dd" strings, so string order equals date order.
  return dueDate.slice(0, 10) < (toDateText(today) as string);
}

/** Converts a "yyyy-MM-dd" string to the Date object expected by DatePicker. */
export function parseDateText(date: string | null | undefined): Date | null {
  if (!date) {
    return null;
  }

  const [year, month, day] = date.split('-').map(Number);
  return year && month && day ? new Date(year, month - 1, day) : null;
}

/** Displays a 10-digit number as "532 123 45 67". */
export function formatPhone(number: string | null | undefined): string {
  if (!number || number.length !== 10) {
    return number || '-';
  }

  return `${number.slice(0, 3)} ${number.slice(3, 6)} ${number.slice(6, 8)} ${number.slice(8)}`;
}
