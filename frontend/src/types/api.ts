/**
 * TypeScript representation of the FuatAmca API contract.
 * Field names match the API's camelCase JSON output exactly; enums
 * are serialized as strings using JsonStringEnumConverter.
 */

export type HeatingType = 'CentralHeating' | 'IndividualBoiler';

export type ResidentType = 'Owner' | 'Tenant';

export type ExpenseType = 'Dues' | 'Fuel' | 'BuildingRepairs' | 'OtherExpenses';

export type TransactionDirection = 'Accrual' | 'Payment';

export type BalanceStatus = 'Balanced' | 'InDebt' | 'InCredit';

export type RoleName = 'Admin' | 'AssistantAdmin' | 'Auditor' | 'Treasurer';

/** The API's paginated list envelope. */
export interface PaginatedResult<TRecord> {
  items: TRecord[];
  totalCount: number;
  page: number;
  pageSize: number;
  totalPages: number;
}

/** RFC 9457 ProblemDetails; the "errors" field is populated for validation errors. */
export interface ProblemDetail {
  type?: string;
  title?: string;
  status?: number;
  detail?: string;
  instance?: string;
  code?: string;
  errors?: Record<string, string[]>;
  traceId?: string;
}

// ---------------------------------------------------------------- Auth

export interface SignInRequest {
  email: string;
  password: string;
}

export interface ApartmentOption {
  id: string;
  name: string;
}

export interface SignInResponse {
  accessToken: string;
  accessTokenExpiresAt: string;
  refreshToken: string;
  refreshTokenExpiresAt: string;
  userId: string;
  fullName: string;
  email: string;
  roles: RoleName[];
  apartments: ApartmentOption[];
}

export interface ChangePasswordRequest {
  currentPassword: string;
  newPassword: string;
}

export interface RefreshTokenResponse {
  accessToken: string;
  accessTokenExpiresAt: string;
  refreshToken: string;
  refreshTokenExpiresAt: string;
}

export interface AuthorizedApartment {
  id: string;
  name: string;
  isActive: boolean;
}

export interface WhoAmIResponse {
  userId: string;
  fullName: string;
  email: string;
  roles: RoleName[];
  apartments: AuthorizedApartment[];
}

// ------------------------------------------------------------- Apartments

export interface ApartmentListRow {
  id: string;
  name: string;
  address?: string | null;
  heatingType: HeatingType;
  whatsAppNumber?: string | null;
  paymentDueDay: number;
  isActive: boolean;
  memberCount: number;
  totalDebt: number;
  totalCredit: number;
}

export interface ExpenseAmountsRequest {
  dues: number;
  fuel: number;
  buildingRepairs: number;
  otherExpenses: number;
}

export interface CreateApartmentRequest {
  name: string;
  address?: string | null;
  heatingType: HeatingType;
  whatsAppNumber?: string | null;
  paymentDueDay: number;
  expenseAmounts?: ExpenseAmountsRequest | null;
}

export interface CreateApartmentResponse {
  id: string;
  name: string;
  heatingType: HeatingType;
  paymentDueDay: number;
  createdAt: string;
}

export interface UpdateApartmentRequest {
  name: string;
  address?: string | null;
  heatingType: HeatingType;
  whatsAppNumber?: string | null;
  paymentDueDay: number;
  isActive: boolean;
}

export interface UpdateApartmentResponse {
  id: string;
  name: string;
  heatingType: HeatingType;
  whatsAppNumber?: string | null;
  paymentDueDay: number;
  isActive: boolean;
  /** The fuel amount is reset to zero if the heating type is changed to an individual boiler. */
  fuelAmountReset: boolean;
}

export interface ApartmentExpenseSetting {
  expenseType: ExpenseType;
  defaultAmount: number;
  chargeTenant: boolean;
  isActive: boolean;
}

export interface ApartmentDetailResponse {
  id: string;
  name: string;
  address?: string | null;
  heatingType: HeatingType;
  whatsAppNumber?: string | null;
  paymentDueDay: number;
  isActive: boolean;
  createdAt: string;
  memberCount: number;
  totalDebt: number;
  expenseSettings: ApartmentExpenseSetting[];
}

export interface ExpenseItem {
  expenseType: ExpenseType;
  defaultAmount: number;
  chargeTenant: boolean;
  isActive: boolean;
  updatedAt: string;
}

export interface ExpenseSettingsResponse {
  apartmentId: string;
  heatingType: HeatingType;
  items: ExpenseItem[];
}

export interface UpdateExpenseItemRequest {
  expenseType: ExpenseType;
  defaultAmount: number;
  chargeTenant: boolean;
  isActive: boolean;
}

export interface UpdateExpenseSettingsRequest {
  items: UpdateExpenseItemRequest[];
}

// ------------------------------------------------------------------ Members

export type MemberSorting = 'unitNumber' | 'fullName' | 'balance' | 'createdAt';

export type SortDirection = 'asc' | 'desc';

export interface MemberListQuery {
  apartmentId: string;
  search?: string | null;
  residentType?: ResidentType | null;
  balanceStatus?: BalanceStatus | null;
  activeOnly?: boolean | null;
  sortBy?: MemberSorting | null;
  sortDirection?: SortDirection | null;
  page?: number;
  pageSize?: number;
}

export interface MemberListRow {
  id: string;
  firstName: string;
  lastName: string;
  fullName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  ownerFullName?: string | null;
  isActive: boolean;
  accrualTotal: number;
  paymentTotal: number;
  balance: number;
  balanceStatus: BalanceStatus;
  earliestDueDate?: string | null;
  isOverdue: boolean;
}

export interface MemberListResponse {
  page: PaginatedResult<MemberListRow>;
  totalDebt: number;
  totalCredit: number;
  debtorCount: number;
  creditorCount: number;
}

export interface CreateMemberRequest {
  apartmentId: string;
  firstName: string;
  lastName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  ownerFullName?: string | null;
  ownerPhoneNumber?: string | null;
  email?: string | null;
  notes?: string | null;
}

export interface UpdateMemberRequest extends CreateMemberRequest {
  isActive: boolean;
}

export interface CreateMemberResponse {
  id: string;
  firstName: string;
  lastName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  isActive: boolean;
  createdAt: string;
}

export interface UpdateMemberResponse {
  id: string;
  firstName: string;
  lastName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  ownerFullName: string | null;
  ownerPhoneNumber: string | null;
  email: string | null;
  isActive: boolean;
  updatedAt: string | null;
}

export interface MemberBalanceItem {
  expenseType: ExpenseType;
  accrualTotal: number;
  paymentTotal: number;
  balance: number;
}

export interface MemberRecentTransaction {
  transactionDate: string;
  expenseType: ExpenseType;
  direction: TransactionDirection;
  amount: number;
  periodYear?: number | null;
  periodMonth?: number | null;
  dueDate?: string | null;
  description?: string | null;
}

export interface MemberDetailResponse {
  id: string;
  apartmentId: string;
  firstName: string;
  lastName: string;
  fullName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  ownerFullName?: string | null;
  ownerPhoneNumber?: string | null;
  email?: string | null;
  notes?: string | null;
  isActive: boolean;
  createdAt: string;
  updatedAt?: string | null;
  accrualTotal: number;
  paymentTotal: number;
  balance: number;
  balanceStatus: BalanceStatus;
  earliestDueDate?: string | null;
  isOverdue: boolean;
  items: MemberBalanceItem[];
  recentTransactions: MemberRecentTransaction[];
}

export interface DeactivateMemberResponse {
  id: string;
  isActive: boolean;
}

export type ExportFormat = 'xlsx' | 'pdf';

// --------------------------------------------------------- Transactions

export interface TransactionListQuery {
  apartmentId: string;
  memberId?: string | null;
  expenseType?: ExpenseType | null;
  direction?: TransactionDirection | null;
  startDate?: string | null;
  endDate?: string | null;
  periodYear?: number | null;
  periodMonth?: number | null;
  page?: number;
  pageSize?: number;
}

export interface TransactionRow {
  id: string;
  memberId: string;
  fullName: string;
  unitNumber: string;
  expenseType: ExpenseType;
  direction: TransactionDirection;
  amount: number;
  transactionDate: string;
  periodYear?: number | null;
  periodMonth?: number | null;
  dueDate?: string | null;
  description?: string | null;
  recordedAt: string;
}

export interface TransactionListResponse {
  page: PaginatedResult<TransactionRow>;
  totalAccrual: number;
  totalPayment: number;
}

export interface CreateTransactionRequest {
  apartmentId: string;
  memberId: string;
  expenseType: ExpenseType;
  direction: TransactionDirection;
  amount: number;
  transactionDate?: string | null;
  periodYear?: number | null;
  periodMonth?: number | null;
  dueDate?: string | null;
  description?: string | null;
}

export interface CreateTransactionResponse {
  transactionId: string;
  memberId: string;
  fullName: string;
  unitNumber: string;
  expenseType: ExpenseType;
  direction: TransactionDirection;
  amount: number;
  transactionDate: string;
  dueDate?: string | null;
  newBalance: number;
  balanceStatus: BalanceStatus;
  isOverdue: boolean;
}

export interface DeleteTransactionResponse {
  transactionId: string;
  memberId: string;
  newBalance: number;
  balanceStatus: BalanceStatus;
}

export interface CreateAccrualRequest {
  apartmentId: string;
  year: number;
  month: number;
  expenseTypes?: ExpenseType[] | null;
  dueDate?: string | null;
  description?: string | null;
}

export interface AccrualItemSummary {
  expenseType: ExpenseType;
  recordCount: number;
  totalAmount: number;
}

export interface CreateAccrualResponse {
  year: number;
  month: number;
  memberCount: number;
  createdRecordCount: number;
  skippedRecordCount: number;
  totalAmount: number;
  items: AccrualItemSummary[];
}

export interface OverdueBalance {
  memberId: string;
  fullName: string;
  unitNumber: string;
  phoneNumber: string;
  dueDate: string;
  daysOverdue: number;
  balance: number;
}

// --------------------------------------------------------------- Announcements

export interface AnnouncementListQuery {
  apartmentId: string;
  activeOnly?: boolean | null;
  page?: number;
  pageSize?: number;
}

export interface AnnouncementRow {
  id: string;
  apartmentId: string;
  title: string;
  content: string;
  publishedOn: string;
  expiresOn?: string | null;
  isActive: boolean;
  createdAt: string;
}

export interface CreateAnnouncementRequest {
  apartmentId: string;
  title: string;
  content: string;
  publishedOn?: string | null;
  expiresOn?: string | null;
}

export interface UpdateAnnouncementRequest {
  apartmentId: string;
  title: string;
  content: string;
  publishedOn: string;
  expiresOn?: string | null;
  isActive: boolean;
}

// -------------------------------------------------------- Panel users

export interface Role {
  name: RoleName;
  description: string;
}

export interface UserListQuery {
  apartmentId?: string | null;
  activeOnly?: boolean | null;
  search?: string | null;
  page?: number;
  pageSize?: number;
}

export interface UserApartment {
  apartmentId: string;
  name: string;
}

export interface UserListRow {
  userId: string;
  fullName: string;
  email: string;
  isActive: boolean;
  createdAt: string;
  roles: RoleName[];
  apartments: UserApartment[];
}

export interface CreateUserRequest {
  fullName: string;
  email: string;
  password: string;
  roles: RoleName[];
  apartmentIds: string[];
}

export interface UpdateUserRequest {
  fullName: string;
  isActive: boolean;
  roles: RoleName[];
  apartmentIds: string[];
}

export interface CreateUserResponse {
  userId: string;
  fullName: string;
  email: string;
  roles: RoleName[];
  apartmentIds: string[];
  createdAt: string;
}

export interface UpdateUserResponse {
  userId: string;
  fullName: string;
  email: string;
  isActive: boolean;
  roles: RoleName[];
  apartmentIds: string[];
  revokedTokenCount: number;
}

export interface DeactivateUserResponse {
  userId: string;
  isActive: boolean;
  revokedTokenCount: number;
}

export interface ResetPasswordResponse {
  userId: string;
  revokedTokenCount: number;
}
