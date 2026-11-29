<script setup lang="ts">
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import MultiSelect from 'primevue/multiselect';
import Password from 'primevue/password';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { panelUserService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import { roleLabels } from '@/shared/constants';
import type { UserListRow, RoleName } from '@/types/api';

/** Dialog for creating/editing panel users. Email is entered only when creating a user. */
const visible = defineModel<boolean>('visible', { required: true });

const { edited = null } = defineProps<{
  edited?: UserListRow | null;
}>();

const emit = defineEmits<{ (e: 'saved'): void }>();

const apartmentStore = useApartmentStore();
const toast = useToast();

const minimumPasswordLength = 10;

interface RoleOption {
  name: RoleName;
  label: string;
  description: string;
}

interface UserForm {
  fullName: string;
  email: string;
  password: string;
  roles: RoleName[];
  apartmentIds: string[];
  isActive: boolean;
}

function emptyForm(): UserForm {
  return {
    fullName: '',
    email: '',
    password: '',
    roles: [],
    apartmentIds: [],
    isActive: true
  };
}

const form = reactive<UserForm>(emptyForm());
const roleOptions = ref<RoleOption[]>([]);
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const editMode = computed(() => edited !== null);
const title = computed(() => (editMode.value ? 'Edit User' : 'New User'));

async function loadRoles(): Promise<void> {
  if (roleOptions.value.length > 0) {
    return;
  }

  try {
    const roles = await panelUserService.roles();
    roleOptions.value = roles.map((role) => ({
      name: role.name,
      label: roleLabels[role.name] ?? role.name,
      description: role.description
    }));
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  }
}

function prepareForm(): void {
  errors.value = {};

  if (!edited) {
    Object.assign(form, emptyForm());
    return;
  }

  Object.assign(form, {
    fullName: edited.fullName,
    email: edited.email,
    password: '',
    roles: [...edited.roles],
    apartmentIds: edited.apartments.map((apartment) => apartment.apartmentId),
    isActive: edited.isActive
  });
}

watch(visible, (open) => {
  if (open) {
    prepareForm();
    void loadRoles();
  }
});

onMounted(() => {
  if (!apartmentStore.isLoaded) {
    void apartmentStore.loadList();
  }
});

function validate(): boolean {
  const found: Record<string, string> = {};

  if (!form.fullName.trim()) {
    found.fullName = 'Full name is required.';
  } else if (form.fullName.trim().length > 160) {
    found.fullName = 'Full name must be no more than 160 characters.';
  }

  if (!editMode.value) {
    const email = form.email.trim();

    if (!email) {
      found.email = 'Email is required.';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      found.email = 'Enter a valid email address.';
    }

    if (!form.password) {
      found.password = 'Password is required.';
    } else if (form.password.length < minimumPasswordLength) {
      found.password = `Password must be at least ${minimumPasswordLength} characters.`;
    }
  }

  if (form.roles.length === 0) {
    found.roles = 'Select at least one role.';
  }

  if (form.apartmentIds.length === 0) {
    found.apartmentIds = 'Access to at least one apartment must be granted.';
  }

  errors.value = found;
  return Object.keys(found).length === 0;
}

async function save(): Promise<void> {
  if (!validate()) {
    return;
  }

  saving.value = true;

  try {
    if (edited) {
      await panelUserService.update(edited.userId, {
        fullName: form.fullName.trim(),
        isActive: form.isActive,
        roles: form.roles,
        apartmentIds: form.apartmentIds
      });
    } else {
      await panelUserService.create({
        fullName: form.fullName.trim(),
        email: form.email.trim(),
        password: form.password,
        roles: form.roles,
        apartmentIds: form.apartmentIds
      });
    }

    toast.add({
      severity: 'success',
      summary: 'Saved',
      detail: edited ? 'User updated.' : 'User created.',
      life: 4000
    });

    emit('saved');
    visible.value = false;
  } catch (error) {
    errors.value = fieldErrors(error);
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    saving.value = false;
  }
}

function close(): void {
  visible.value = false;
}
</script>

<template>
  <Dialog v-model:visible="visible" modal :header="title" :style="{ width: '40rem' }">
    <div class="form-grid">
      <div class="form-field full-width">
        <label for="user-label" class="required">Full Name</label>
        <InputText
          id="user-label"
          v-model="form.fullName"
          maxlength="160"
          autocomplete="off"
          :invalid="Boolean(errors.fullName)"
        />
        <small v-if="errors.fullName" class="field-hint">{{ errors.fullName }}</small>
      </div>

      <div class="form-field">
        <label for="user-email" class="required">Email</label>
        <InputText
          id="user-email"
          v-model="form.email"
          type="email"
          autocomplete="off"
          :disabled="editMode"
          :invalid="Boolean(errors.email)"
        />
        <small v-if="editMode" class="field-hint">The email address cannot be changed later.</small>
        <small v-if="errors.email" class="field-hint">{{ errors.email }}</small>
      </div>

      <div v-if="!editMode" class="form-field">
        <label for="user-password" class="required">Password</label>
        <Password
          id="user-password"
          v-model="form.password"
          toggle-mask
          :feedback="false"
          input-class="full"
          class="full"
          :invalid="Boolean(errors.password)"
        />
        <small class="field-hint">At least {{ minimumPasswordLength }} characters.</small>
        <small v-if="errors.password" class="field-hint">{{ errors.password }}</small>
      </div>

      <div class="form-field full-width">
        <label for="user-roles" class="required">Roles</label>
        <MultiSelect
          id="user-roles"
          v-model="form.roles"
          :options="roleOptions"
          option-label="label"
          option-value="name"
          display="chip"
          placeholder="Select roles"
          class="full"
          :invalid="Boolean(errors.roles)"
        >
          <template #option="{ option }">
            <div class="column" style="gap: 0.125rem">
              <span class="bold">{{ option.label }}</span>
              <span class="field-hint">{{ option.description }}</span>
            </div>
          </template>
        </MultiSelect>
        <small v-if="errors.roles" class="field-hint">{{ errors.roles }}</small>
      </div>

      <div class="form-field full-width">
        <label for="user-apartments" class="required">Authorized Apartments</label>
        <MultiSelect
          id="user-apartments"
          v-model="form.apartmentIds"
          :options="apartmentStore.apartments"
          option-label="name"
          option-value="id"
          display="chip"
          filter
          placeholder="Select apartments"
          class="full"
          :invalid="Boolean(errors.apartmentIds)"
        />
        <small class="field-hint">You can only assign apartments you have access to.</small>
        <small v-if="errors.apartmentIds" class="field-hint">{{ errors.apartmentIds }}</small>
      </div>

      <div v-if="editMode" class="form-field full-width">
        <label for="user-active">User is active</label>
        <div class="row">
          <ToggleSwitch id="user-active" v-model="form.isActive" />
          <span class="faded">{{ form.isActive ? 'Can sign in to the panel' : 'Sign-in disabled' }}</span>
        </div>
      </div>

      <div class="form-field full-width">
        <Message severity="info" :closable="false">
          Administrator: all permissions · Assistant administrator: member and announcement management · Treasurer: transactions
          and accruals · Auditor: read-only access.
        </Message>
      </div>
    </div>

    <template #footer>
      <Button label="Cancel" severity="secondary" text :disabled="saving" @click="close" />
      <Button label="Save" icon="pi pi-check" :loading="saving" @click="save" />
    </template>
  </Dialog>
</template>
