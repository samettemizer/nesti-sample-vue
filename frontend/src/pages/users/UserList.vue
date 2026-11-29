<script setup lang="ts">
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Column from 'primevue/column';
import DataTable, { type DataTablePageEvent } from 'primevue/datatable';
import Dialog from 'primevue/dialog';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { panelUserService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { formatDateTime } from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import { roleLabels, pageSizeOptions } from '@/shared/constants';
import type { UserListRow, RoleName } from '@/types/api';
import UserForm from '@/pages/users/UserForm.vue';

/** Panel user management; accessible only to the Administrator role. */
const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();
const confirm = useConfirm();

const minimumPasswordLength = 10;
const displayedApartmentCount = 3;

const roleColors: Record<RoleName, 'danger' | 'success' | 'info' | 'secondary'> = {
  Admin: 'danger',
  Treasurer: 'success',
  AssistantAdmin: 'info',
  Auditor: 'secondary'
};

const records = ref<UserListRow[]>([]);
const totalRecords = ref(0);
const page = ref(1);
const pageSize = ref(25);
const loading = ref(false);

const search = ref('');
const activeOnly = ref(false);
const apartmentFilter = ref<string | null>(null);

const formVisible = ref(false);
const edited = ref<UserListRow | null>(null);

const passwordDialogVisible = ref(false);
const passwordTarget = ref<UserListRow | null>(null);
const newPassword = ref('');
const passwordError = ref('');
const passwordSubmitting = ref(false);

let searchTimer: number | undefined;

async function load(): Promise<void> {
  loading.value = true;

  try {
    const response = await panelUserService.list({
      apartmentId: apartmentFilter.value,
      activeOnly: activeOnly.value ? true : null,
      search: search.value.trim() || null,
      page: page.value,
      pageSize: pageSize.value
    });

    records.value = response.items;
    totalRecords.value = response.totalCount;
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    loading.value = false;
  }
}

function reload(): void {
  page.value = 1;
  void load();
}

function pageChanged(event: DataTablePageEvent): void {
  page.value = event.first / event.rows + 1;
  pageSize.value = event.rows;
  void load();
}

watch(search, () => {
  window.clearTimeout(searchTimer);
  searchTimer = window.setTimeout(() => {
    reload();
  }, 400);
});

watch([activeOnly, apartmentFilter], () => {
  reload();
});

onMounted(() => {
  if (!apartmentStore.isLoaded) {
    void apartmentStore.loadList();
  }

  void load();
});

onBeforeUnmount(() => {
  window.clearTimeout(searchTimer);
});

function newUser(): void {
  edited.value = null;
  formVisible.value = true;
}

function edit(row: UserListRow): void {
  edited.value = row;
  formVisible.value = true;
}

function openPasswordReset(row: UserListRow): void {
  passwordTarget.value = row;
  newPassword.value = '';
  passwordError.value = '';
  passwordDialogVisible.value = true;
}

async function resetPassword(): Promise<void> {
  const target = passwordTarget.value;

  if (!target) {
    return;
  }

  if (newPassword.value.length < minimumPasswordLength) {
    passwordError.value = `The password must be at least ${minimumPasswordLength} characters long.`;
    return;
  }

  passwordError.value = '';
  passwordSubmitting.value = true;

  try {
    const response = await panelUserService.resetPassword(target.userId, newPassword.value);

    toast.add({
      severity: 'success',
      summary: 'Password reset',
      detail: `A new password has been set for ${target.fullName}. Active sessions terminated: ${response.revokedTokenCount}.`,
      life: 6000
    });

    passwordDialogVisible.value = false;
    newPassword.value = '';
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    passwordSubmitting.value = false;
  }
}

function deactivate(row: UserListRow): void {
  confirm.require({
    message: `${row.fullName} will be deactivated and will no longer be able to sign in to the panel. Do you want to continue?`,
    header: 'Deactivate user',
    icon: 'pi pi-exclamation-triangle',
    acceptLabel: 'Yes',
    rejectLabel: 'No',
    acceptProps: { severity: 'danger' },
    accept: async () => {
      try {
        const response = await panelUserService.deactivate(row.userId);

        toast.add({
          severity: 'success',
          summary: 'Deactivated',
          detail: `${row.fullName} has been deactivated. Active sessions terminated: ${response.revokedTokenCount}.`,
          life: 6000
        });

        await load();
      } catch (error) {
        toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
      }
    }
  });
}

function rowClass(row: UserListRow): string {
  return row.isActive ? '' : 'row-inactive';
}

/** Shows apartments beyond the first three in the "+N" badge tooltip. */
function hiddenApartments(row: UserListRow): string {
  return row.apartments
    .slice(displayedApartmentCount)
    .map((apartment) => apartment.name)
    .join(', ');
}
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>Panel Users</h1>
        <p>Users who can sign in to the panel and their permissions.</p>
      </div>
      <Button
        v-if="auth.isAuthorized('UserManagement')"
        label="New User"
        icon="pi pi-plus"
        @click="newUser"
      />
    </div>

    <div class="card">
      <div class="form-grid">
        <div class="form-field">
          <label for="user-search">Search</label>
          <IconField>
            <InputIcon class="pi pi-search" />
            <InputText
              id="user-search"
              v-model="search"
              class="full"
              placeholder="Full name or email"
            />
          </IconField>
        </div>

        <div class="form-field">
          <label for="user-apartment">Apartment</label>
          <Select
            id="user-apartment"
            v-model="apartmentFilter"
            :options="apartmentStore.apartments"
            option-label="name"
            option-value="id"
            placeholder="All"
            show-clear
            class="full"
          />
          <small class="field-hint">Users authorized for a specific apartment</small>
        </div>

        <div class="form-field">
          <label>Status</label>
          <div class="row">
            <Checkbox v-model="activeOnly" input-id="user-only-active" binary />
            <label for="user-only-active">Active only</label>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <DataTable
        :value="records"
        lazy
        paginator
        :rows="pageSize"
        :total-records="totalRecords"
        :first="(page - 1) * pageSize"
        :loading="loading"
        :rows-per-page-options="pageSizeOptions"
        data-key="userId"
        :row-class="rowClass"
        @page="pageChanged"
      >
        <template #empty>
          <span class="faded">No records found.</span>
        </template>

        <Column field="fullName" header="Full Name">
          <template #body="{ data }">
            <span class="bold">{{ data.fullName }}</span>
          </template>
        </Column>

        <Column field="email" header="Email" />

        <Column header="Roles">
          <template #body="{ data }">
            <div class="wrapping-row" style="gap: 0.25rem">
              <Tag
                v-for="role in data.roles"
                :key="role"
                :value="roleLabels[role as RoleName] ?? role"
                :severity="roleColors[role as RoleName] ?? 'secondary'"
              />
              <span v-if="data.roles.length === 0" class="faded">-</span>
            </div>
          </template>
        </Column>

        <Column header="Authorized Apartments">
          <template #body="{ data }">
            <div class="wrapping-row" style="gap: 0.25rem">
              <Tag
                v-for="apartment in data.apartments.slice(0, displayedApartmentCount)"
                :key="apartment.apartmentId"
                :value="apartment.name"
                severity="secondary"
              />
              <Tag
                v-if="data.apartments.length > displayedApartmentCount"
                v-tooltip.top="hiddenApartments(data)"
                :value="`+${data.apartments.length - displayedApartmentCount}`"
                severity="secondary"
              />
              <span v-if="data.apartments.length === 0" class="faded">-</span>
            </div>
          </template>
        </Column>

        <Column header="Status" style="width: 7rem">
          <template #body="{ data }">
            <Tag
              :value="data.isActive ? 'Active' : 'Inactive'"
              :severity="data.isActive ? 'success' : 'danger'"
            />
          </template>
        </Column>

        <Column field="createdAt" header="Created" style="width: 11rem">
          <template #body="{ data }">
            <span class="faded">{{ formatDateTime(data.createdAt) }}</span>
          </template>
        </Column>

        <Column
          v-if="auth.isAuthorized('UserManagement')"
          header="Actions"
          style="width: 12rem"
          body-class="right-aligned"
        >
          <template #body="{ data }">
            <div class="row" style="justify-content: flex-end">
              <Button
                v-tooltip.top="'Edit'"
                icon="pi pi-pencil"
                severity="secondary"
                text
                rounded
                aria-label="Edit"
                @click="edit(data)"
              />
              <Button
                v-tooltip.top="'Reset password'"
                icon="pi pi-key"
                severity="warn"
                text
                rounded
                aria-label="Reset password"
                @click="openPasswordReset(data)"
              />
              <Button
                v-if="data.isActive && data.userId !== auth.userId"
                v-tooltip.top="'Deactivate'"
                icon="pi pi-trash"
                severity="danger"
                text
                rounded
                aria-label="Deactivate"
                @click="deactivate(data)"
              />
              <span v-else-if="data.userId === auth.userId" class="faded">
                Your own account
              </span>
            </div>
          </template>
        </Column>
      </DataTable>
    </div>

    <UserForm v-model:visible="formVisible" :edited="edited" @saved="load" />

    <Dialog
      v-model:visible="passwordDialogVisible"
      modal
      header="Reset Password"
      :style="{ width: '26rem' }"
    >
      <div class="column">
        <p class="faded">
          Set a new password for <span class="bold">{{ passwordTarget?.fullName }}</span>.
          The user's active sessions will be terminated.
        </p>

        <div class="form-field">
          <label for="next-password" class="required">New Password</label>
          <Password
            id="next-password"
            v-model="newPassword"
            toggle-mask
            :feedback="false"
            input-class="full"
            class="full"
            :invalid="Boolean(passwordError)"
          />
          <small class="field-hint">At least {{ minimumPasswordLength }} characters.</small>
          <small v-if="passwordError" class="field-hint">{{ passwordError }}</small>
        </div>
      </div>

      <template #footer>
        <Button
          label="Cancel"
          severity="secondary"
          text
          :disabled="passwordSubmitting"
          @click="passwordDialogVisible = false"
        />
        <Button
          label="Reset"
          icon="pi pi-key"
          :loading="passwordSubmitting"
          @click="resetPassword"
        />
      </template>
    </Dialog>
  </section>
</template>
