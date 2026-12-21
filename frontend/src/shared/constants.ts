import type {
  BalanceStatus,
  ExpenseType,
  TransactionDirection,
  HeatingType,
  RoleName,
  ResidentType
} from '@/types/api';
import type { Currency } from '@/types/currency';

export interface Option<TValue> {
  label: string;
  value: TValue;
}

export const expenseTypeLabels: Record<ExpenseType, string> = {
  Dues: 'Dues',
  Fuel: 'Fuel',
  BuildingRepairs: 'Building repairs',
  OtherExpenses: 'Other expenses'
};

export const expenseTypeOptions: Option<ExpenseType>[] = [
  { label: expenseTypeLabels.Dues, value: 'Dues' },
  { label: expenseTypeLabels.Fuel, value: 'Fuel' },
  { label: expenseTypeLabels.BuildingRepairs, value: 'BuildingRepairs' },
  { label: expenseTypeLabels.OtherExpenses, value: 'OtherExpenses' }
];

export const residentTypeLabels: Record<ResidentType, string> = {
  Owner: 'Owner',
  Tenant: 'Tenant'
};

export const residentTypeOptions: Option<ResidentType>[] = [
  { label: residentTypeLabels.Owner, value: 'Owner' },
  { label: residentTypeLabels.Tenant, value: 'Tenant' }
];

export const transactionDirectionLabels: Record<TransactionDirection, string> = {
  Accrual: 'Accrual (debt)',
  Payment: 'Payment'
};

export const transactionDirectionOptions: Option<TransactionDirection>[] = [
  { label: transactionDirectionLabels.Payment, value: 'Payment' },
  { label: transactionDirectionLabels.Accrual, value: 'Accrual' }
];

export const heatingTypeLabels: Record<HeatingType, string> = {
  CentralHeating: 'Central heating',
  IndividualBoiler: 'Individual boiler'
};

export const heatingTypeOptions: Option<HeatingType>[] = [
  { label: heatingTypeLabels.CentralHeating, value: 'CentralHeating' },
  { label: heatingTypeLabels.IndividualBoiler, value: 'IndividualBoiler' }
];

export const balanceStatusLabels: Record<BalanceStatus, string> = {
  Balanced: 'Balanced',
  InDebt: 'In debt',
  InCredit: 'In credit'
};

export const balanceStatusOptions: Option<BalanceStatus>[] = [
  { label: balanceStatusLabels.InDebt, value: 'InDebt' },
  { label: balanceStatusLabels.InCredit, value: 'InCredit' },
  { label: balanceStatusLabels.Balanced, value: 'Balanced' }
];

export const roleLabels: Record<RoleName, string> = {
  Admin: 'Administrator',
  AssistantAdmin: 'Assistant administrator',
  Auditor: 'Auditor',
  Treasurer: 'Treasurer'
};

export const monthOptions: Option<number>[] = [
  { label: 'January', value: 1 },
  { label: 'February', value: 2 },
  { label: 'March', value: 3 },
  { label: 'April', value: 4 },
  { label: 'May', value: 5 },
  { label: 'June', value: 6 },
  { label: 'July', value: 7 },
  { label: 'August', value: 8 },
  { label: 'September', value: 9 },
  { label: 'October', value: 10 },
  { label: 'November', value: 11 },
  { label: 'December', value: 12 }
];

export const pageSizeOptions = [10, 25, 50, 100];

export interface CurrencyOption {
  code: Currency;
  flag: string;
  label: string;
}

export const DEFAULT_CURRENCY: Currency = 'USD';

export const CURRENCY_OPTIONS: CurrencyOption[] = [
  { code: 'USD', flag: '🇺🇸', label: 'US Dollar' },
  { code: 'EUR', flag: '🇪🇺', label: 'Euro' },
  { code: 'TRY', flag: '🇹🇷', label: 'Turkish Lira' },
  { code: 'GBP', flag: '🇬🇧', label: 'Pound Sterling' }
];
