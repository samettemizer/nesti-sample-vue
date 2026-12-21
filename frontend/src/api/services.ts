import { client, queryParameters } from '@/api/client';
import type {
  ApartmentDetailResponse,
  UpdateApartmentRequest,
  UpdateApartmentResponse,
  ApartmentListRow,
  CreateApartmentRequest,
  CreateApartmentResponse,
  WhoAmIResponse,
  ExportFormat,
  UpdateAnnouncementRequest,
  AnnouncementListQuery,
  CreateAnnouncementRequest,
  AnnouncementRow,
  OverdueBalance,
  UpdateExpenseSettingsRequest,
  ExpenseSettingsResponse,
  SignInRequest,
  SignInResponse,
  ChangePasswordRequest,
  TransactionListQuery,
  TransactionListResponse,
  CreateTransactionRequest,
  CreateTransactionResponse,
  DeleteTransactionResponse,
  UpdateUserRequest,
  UpdateUserResponse,
  UserListRow,
  UserListQuery,
  CreateUserRequest,
  CreateUserResponse,
  DeactivateUserResponse,
  ResetPasswordResponse,
  Role,
  PaginatedResult,
  CreateAccrualRequest,
  CreateAccrualResponse,
  MemberDetailResponse,
  UpdateMemberRequest,
  UpdateMemberResponse,
  MemberListQuery,
  MemberListResponse,
  CreateMemberRequest,
  CreateMemberResponse,
  DeactivateMemberResponse
} from '@/types/api';
import type { WithCurrency } from '@/types/currency';

/** Extracts the file name from the Content-Disposition header. */
function resolveFileName(title: string | undefined, fallback: string): string {
  if (!title) {
    return fallback;
  }

  const utf8Match = /filename\*=UTF-8''([^;]+)/i.exec(title);
  if (utf8Match?.[1]) {
    return decodeURIComponent(utf8Match[1]);
  }

  const exactMatch = /filename="?([^";]+)"?/i.exec(title);
  return exactMatch?.[1] ?? fallback;
}

export const authService = {
  async signIn(request: SignInRequest): Promise<SignInResponse> {
    const { data } = await client.post<SignInResponse>('/auth/login', request);
    return data;
  },

  async whoAmI(): Promise<WhoAmIResponse> {
    const { data } = await client.get<WhoAmIResponse>('/auth/me');
    return data;
  },

  async signOut(refreshToken: string | null): Promise<void> {
    await client.post('/auth/logout', { refreshToken: refreshToken });
  },

  async changePassword(request: ChangePasswordRequest): Promise<void> {
    await client.post('/auth/change-password', request);
  }
};

export const apartmentService = {
  async list(): Promise<ApartmentListRow[]> {
    const { data } = await client.get<ApartmentListRow[]>('/apartments');
    return data;
  },

  async detail(apartmentId: string): Promise<ApartmentDetailResponse> {
    const { data } = await client.get<ApartmentDetailResponse>(`/apartments/${apartmentId}`);
    return data;
  },

  async create(request: WithCurrency<CreateApartmentRequest>): Promise<CreateApartmentResponse> {
    const { data } = await client.post<CreateApartmentResponse>('/apartments', request);
    return data;
  },

  async update(
    apartmentId: string,
    request: WithCurrency<UpdateApartmentRequest>
  ): Promise<UpdateApartmentResponse> {
    const { data } = await client.put<UpdateApartmentResponse>(`/apartments/${apartmentId}`, request);
    return data;
  },

  async expenseSettings(apartmentId: string): Promise<ExpenseSettingsResponse> {
    const { data } = await client.get<ExpenseSettingsResponse>(`/apartments/${apartmentId}/expense-settings`);
    return data;
  },

  async updateExpenseSettings(
    apartmentId: string,
    request: UpdateExpenseSettingsRequest
  ): Promise<ExpenseSettingsResponse> {
    const { data } = await client.put<ExpenseSettingsResponse>(
      `/apartments/${apartmentId}/expense-settings`,
      request
    );
    return data;
  }
};

export const memberService = {
  async list(query: MemberListQuery): Promise<MemberListResponse> {
    const { data } = await client.get<MemberListResponse>('/members', {
      params: queryParameters({ ...query })
    });
    return data;
  },

  async detail(apartmentId: string, memberId: string): Promise<MemberDetailResponse> {
    const { data } = await client.get<MemberDetailResponse>(`/members/${memberId}`, { params: { apartmentId } });
    return data;
  },

  async create(request: CreateMemberRequest): Promise<CreateMemberResponse> {
    const { data } = await client.post<CreateMemberResponse>('/members', request);
    return data;
  },

  async update(memberId: string, request: UpdateMemberRequest): Promise<UpdateMemberResponse> {
    const { data } = await client.put<UpdateMemberResponse>(`/members/${memberId}`, request);
    return data;
  },

  async deactivate(apartmentId: string, memberId: string): Promise<DeactivateMemberResponse> {
    const { data } = await client.delete<DeactivateMemberResponse>(`/members/${memberId}`, {
      params: { apartmentId }
    });
    return data;
  },

  /** The API generates the file; this only triggers the download. */
  async exportData(
    query: Omit<MemberListQuery, 'page' | 'pageSize'>,
    format: ExportFormat
  ): Promise<void> {
    const response = await client.get<Blob>('/members/export', {
      params: queryParameters({ ...query, format }),
      responseType: 'blob'
    });

    const address = URL.createObjectURL(response.data);
    const link = document.createElement('a');
    link.href = address;
    link.download = resolveFileName(
      response.headers['content-disposition'] as string | undefined,
      `member-list.${format}`
    );
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(address);
  }
};

export const transactionService = {
  async list(query: TransactionListQuery): Promise<TransactionListResponse> {
    const { data } = await client.get<TransactionListResponse>('/transactions', {
      params: queryParameters({ ...query })
    });
    return data;
  },

  async create(request: CreateTransactionRequest): Promise<CreateTransactionResponse> {
    const { data } = await client.post<CreateTransactionResponse>('/transactions', request);
    return data;
  },

  async remove(apartmentId: string, transactionId: string): Promise<DeleteTransactionResponse> {
    const { data } = await client.delete<DeleteTransactionResponse>(`/transactions/${transactionId}`, {
      params: { apartmentId }
    });
    return data;
  },

  async createAccrual(request: CreateAccrualRequest): Promise<CreateAccrualResponse> {
    const { data } = await client.post<CreateAccrualResponse>('/transactions/accruals', request);
    return data;
  },

  async getOverdueBalances(apartmentId: string): Promise<OverdueBalance[]> {
    const { data } = await client.get<OverdueBalance[]>('/transactions/overdue-balances', {
      params: { apartmentId }
    });
    return data;
  }
};

export const announcementService = {
  async list(query: AnnouncementListQuery): Promise<PaginatedResult<AnnouncementRow>> {
    const { data } = await client.get<PaginatedResult<AnnouncementRow>>('/announcements', {
      params: queryParameters({ ...query })
    });
    return data;
  },

  async create(request: CreateAnnouncementRequest): Promise<AnnouncementRow> {
    const { data } = await client.post<AnnouncementRow>('/announcements', request);
    return data;
  },

  async update(announcementId: string, request: UpdateAnnouncementRequest): Promise<AnnouncementRow> {
    const { data } = await client.put<AnnouncementRow>(`/announcements/${announcementId}`, request);
    return data;
  },

  async remove(apartmentId: string, announcementId: string): Promise<void> {
    await client.delete(`/announcements/${announcementId}`, { params: { apartmentId } });
  }
};

export const panelUserService = {
  async list(query: UserListQuery): Promise<PaginatedResult<UserListRow>> {
    const { data } = await client.get<PaginatedResult<UserListRow>>('/panel-users', {
      params: queryParameters({ ...query })
    });
    return data;
  },

  async roles(): Promise<Role[]> {
    const { data } = await client.get<Role[]>('/roles');
    return data;
  },

  async create(request: CreateUserRequest): Promise<CreateUserResponse> {
    const { data } = await client.post<CreateUserResponse>('/panel-users', request);
    return data;
  },

  async update(userId: string, request: UpdateUserRequest): Promise<UpdateUserResponse> {
    const { data } = await client.put<UpdateUserResponse>(
      `/panel-users/${userId}`,
      request
    );
    return data;
  },

  async deactivate(userId: string): Promise<DeactivateUserResponse> {
    const { data } = await client.delete<DeactivateUserResponse>(`/panel-users/${userId}`);
    return data;
  },

  async resetPassword(userId: string, newPassword: string): Promise<ResetPasswordResponse> {
    const { data } = await client.post<ResetPasswordResponse>(
      `/panel-users/${userId}/reset-password`,
      { newPassword: newPassword }
    );
    return data;
  }
};
