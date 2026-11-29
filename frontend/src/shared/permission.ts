import type { RoleName } from '@/types/api';

/**
 * Panel equivalents of the API's authorization policies.
 * The server still performs its own checks; these checks only simplify the interface.
 */
export const policyRoles = {
  UserManagement: ['Admin'],
  ApartmentManagement: ['Admin'],
  MemberManagement: ['Admin', 'AssistantAdmin'],
  TransactionManagement: ['Admin', 'Treasurer'],
  Read: ['Admin', 'AssistantAdmin', 'Auditor', 'Treasurer']
} as const satisfies Record<string, readonly RoleName[]>;

export type Policy = keyof typeof policyRoles;
