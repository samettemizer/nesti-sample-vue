<script setup lang="ts">
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { computed, ref, watch } from 'vue';
import { memberService } from '@/api/services';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import { residentTypeOptions } from '@/shared/constants';
import type { ResidentType, MemberDetailResponse, CreateMemberRequest } from '@/types/api';

const visible = defineModel<boolean>('visible', { required: true });

const { apartmentId, edited = null } = defineProps<{
  apartmentId: string;
  edited?: MemberDetailResponse | null;
}>();

const publish = defineEmits<{
  (e: 'saved'): void;
}>();

const toast = useToast();

interface MemberFormState {
  firstName: string;
  lastName: string;
  unitNumber: string;
  phoneNumber: string;
  residentType: ResidentType;
  ownerFullName: string;
  ownerPhoneNumber: string;
  email: string;
  notes: string;
  isActive: boolean;
}

function emptyForm(): MemberFormState {
  return {
    firstName: '',
    lastName: '',
    unitNumber: '',
    phoneNumber: '',
    residentType: 'Owner',
    ownerFullName: '',
    ownerPhoneNumber: '',
    email: '',
    notes: '',
    isActive: true
  };
}

const form = ref<MemberFormState>(emptyForm());
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const isEditing = computed(() => edited !== null);
const isTenant = computed(() => form.value.residentType === 'Tenant');

const phonePattern = /^[1-9][0-9]{9}$/;
const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function prepareForm(): void {
  errors.value = {};

  if (!edited) {
    form.value = emptyForm();
    return;
  }

  form.value = {
    firstName: edited.firstName,
    lastName: edited.lastName,
    unitNumber: edited.unitNumber,
    phoneNumber: edited.phoneNumber,
    residentType: edited.residentType,
    ownerFullName: edited.ownerFullName ?? '',
    ownerPhoneNumber: edited.ownerPhoneNumber ?? '',
    email: edited.email ?? '',
    notes: edited.notes ?? '',
    isActive: edited.isActive
  };
}

watch(visible, (open) => {
  if (open) {
    prepareForm();
  }
});

/** Immediately removes non-digit characters from phone inputs. */
function phoneEntered(event: Event, field: 'phoneNumber' | 'ownerPhoneNumber'): void {
  const target = event.target as HTMLInputElement;
  const clean = target.value.replace(/\D/g, '').slice(0, 10);

  if (target.value !== clean) {
    target.value = clean;
  }

  form.value[field] = clean;
  delete errors.value[field];
}

function emptyToNull(value: string): string | null {
  const trimmed = value.trim();
  return trimmed.length > 0 ? trimmed : null;
}

function validate(): boolean {
  const found: Record<string, string> = {};
  const status = form.value;

  if (!status.firstName.trim()) {
    found.firstName = 'First name is required.';
  }

  if (!status.lastName.trim()) {
    found.lastName = 'Last name is required.';
  }

  if (!status.unitNumber.trim()) {
    found.unitNumber = 'Unit number is required.';
  }

  if (!status.phoneNumber) {
    found.phoneNumber = 'Mobile phone is required.';
  } else if (!phonePattern.test(status.phoneNumber)) {
    found.phoneNumber = 'Phone number must be exactly 10 digits without a leading zero.';
  }

  if (!status.residentType) {
    found.residentType = 'Resident type is required.';
  }

  if (status.residentType === 'Tenant' && !status.ownerFullName.trim()) {
    found.ownerFullName = 'Owner full name is required for tenant records.';
  }

  if (status.ownerPhoneNumber && !phonePattern.test(status.ownerPhoneNumber)) {
    found.ownerPhoneNumber = 'Phone number must be exactly 10 digits without a leading zero.';
  }

  if (status.email.trim() && !emailPattern.test(status.email.trim())) {
    found.email = 'Enter a valid email address.';
  }

  errors.value = found;
  return Object.keys(found).length === 0;
}

function requestBody(): CreateMemberRequest {
  const status = form.value;

  return {
    apartmentId,
    firstName: status.firstName.trim(),
    lastName: status.lastName.trim(),
    unitNumber: status.unitNumber.trim(),
    phoneNumber: status.phoneNumber,
    residentType: status.residentType,
    ownerFullName: emptyToNull(status.ownerFullName),
    ownerPhoneNumber: emptyToNull(status.ownerPhoneNumber),
    email: emptyToNull(status.email),
    notes: emptyToNull(status.notes)
  };
}

async function save(): Promise<void> {
  if (!validate()) {
    return;
  }

  saving.value = true;

  try {
    if (edited) {
      await memberService.update(edited.id, {
        ...requestBody(),
        isActive: form.value.isActive
      });
    } else {
      await memberService.create(requestBody());
    }

    toast.add({
      severity: 'success',
      summary: 'Saved',
      detail: edited ? 'Member details updated.' : 'New member added.',
      life: 4000
    });

    publish('saved');
    visible.value = false;
  } catch (error) {
    const serverErrors = fieldErrors(error);

    if (Object.keys(serverErrors).length > 0) {
      errors.value = serverErrors;
    }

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
  <Dialog
    v-model:visible="visible"
    modal
    :header="edited ? 'Edit Member' : 'New Member'"
    :style="{ width: '40rem' }"
    :breakpoints="{ '40rem': '95vw' }"
  >
    <div class="form-grid">
      <div class="form-field">
        <label for="memberLabel" class="required">First Name</label>
        <InputText
          id="memberLabel"
          v-model="form.firstName"
          maxlength="80"
          :invalid="Boolean(errors.firstName)"
          autofocus
        />
        <small v-if="errors.firstName" class="p-error">{{ errors.firstName }}</small>
      </div>

      <div class="form-field">
        <label for="memberLastName" class="required">Last Name</label>
        <InputText id="memberLastName" v-model="form.lastName" maxlength="80" :invalid="Boolean(errors.lastName)" />
        <small v-if="errors.lastName" class="p-error">{{ errors.lastName }}</small>
      </div>

      <div class="form-field">
        <label for="memberUnitNumber" class="required">Unit Number</label>
        <InputText
          id="memberUnitNumber"
          v-model="form.unitNumber"
          maxlength="10"
          :invalid="Boolean(errors.unitNumber)"
        />
        <small v-if="errors.unitNumber" class="p-error">{{ errors.unitNumber }}</small>
      </div>

      <div class="form-field">
        <label for="memberMobilePhone" class="required">Mobile Phone</label>
        <InputText
          id="memberMobilePhone"
          :model-value="form.phoneNumber"
          maxlength="10"
          inputmode="numeric"
          placeholder="5321234567"
          :invalid="Boolean(errors.phoneNumber)"
          @input="phoneEntered($event, 'phoneNumber')"
        />
        <small v-if="errors.phoneNumber" class="p-error">{{ errors.phoneNumber }}</small>
        <small v-else class="field-hint">10 digits without a leading zero (e.g. 5321234567)</small>
      </div>

      <div class="form-field full-width">
        <label class="required">Resident Type</label>
        <SelectButton
          v-model="form.residentType"
          :options="residentTypeOptions"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          :invalid="Boolean(errors.residentType)"
        />
        <small v-if="errors.residentType" class="p-error">{{ errors.residentType }}</small>
      </div>

      <div v-if="isTenant" class="form-field">
        <label for="memberOwnerFullName" class="required">Owner Full Name</label>
        <InputText
          id="memberOwnerFullName"
          v-model="form.ownerFullName"
          maxlength="160"
          :invalid="Boolean(errors.ownerFullName)"
        />
        <small v-if="errors.ownerFullName" class="p-error">{{ errors.ownerFullName }}</small>
      </div>

      <div v-if="isTenant" class="form-field">
        <label for="memberOwnerMobilePhone">Owner Mobile Phone</label>
        <InputText
          id="memberOwnerMobilePhone"
          :model-value="form.ownerPhoneNumber"
          maxlength="10"
          inputmode="numeric"
          placeholder="5321234567"
          :invalid="Boolean(errors.ownerPhoneNumber)"
          @input="phoneEntered($event, 'ownerPhoneNumber')"
        />
        <small v-if="errors.ownerPhoneNumber" class="p-error">
          {{ errors.ownerPhoneNumber }}
        </small>
        <small v-else class="field-hint">Optional · 10 digits without a leading zero</small>
      </div>

      <div class="form-field">
        <label for="memberEmail">Email</label>
        <InputText
          id="memberEmail"
          v-model="form.email"
          maxlength="160"
          :invalid="Boolean(errors.email)"
        />
        <small v-if="errors.email" class="p-error">{{ errors.email }}</small>
        <small v-else class="field-hint">Not currently in use</small>
      </div>

      <div class="form-field full-width">
        <label for="memberNotes">Notes</label>
        <Textarea
          id="memberNotes"
          v-model="form.notes"
          rows="3"
          maxlength="1000"
          auto-resize
          :invalid="Boolean(errors.notes)"
        />
        <small v-if="errors.notes" class="p-error">{{ errors.notes }}</small>
      </div>

      <div v-if="isEditing" class="form-field full-width">
        <div class="row">
          <ToggleSwitch v-model="form.isActive" input-id="isMemberActive" />
          <label for="isMemberActive">Record is active</label>
        </div>
        <small class="field-hint">Inactive records appear faded in the list and do not receive accruals.</small>
      </div>
    </div>

    <template #footer>
      <Button label="Cancel" severity="secondary" text :disabled="saving" @click="close" />
      <Button label="Save" icon="pi pi-check" :loading="saving" @click="save" />
    </template>
  </Dialog>
</template>
