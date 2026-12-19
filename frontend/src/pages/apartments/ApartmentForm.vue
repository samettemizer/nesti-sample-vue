<script setup lang="ts">
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Divider from 'primevue/divider';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import Message from 'primevue/message';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { computed, reactive, ref, watch } from 'vue';
import { apartmentService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import { CURRENCY_OPTIONS, DEFAULT_CURRENCY, heatingTypeOptions } from '@/shared/constants';
import type { ApartmentListRow, HeatingType } from '@/types/api';
import type { Currency, WithCurrency } from '@/types/currency';

/**
 * Form for creating an apartment or editing its settings.
 * Expense amounts are entered only during creation; afterward, they are managed on the "Expense Settings" screen.
 */
const visible = defineModel<boolean>('visible', { required: true });

const { edited = null } = defineProps<{
  edited?: WithCurrency<ApartmentListRow> | null;
}>();

const emit = defineEmits<{
  (e: 'saved'): void;
}>();

const toast = useToast();
const apartmentStore = useApartmentStore();

const PHONE_PATTERN = /^[1-9][0-9]{9}$/;

const form = reactive({
  name: '',
  address: '',
  heatingType: 'CentralHeating' as HeatingType,
  whatsAppNumber: '',
  paymentDueDay: 10 as number | null,
  isActive: true,
  currency: DEFAULT_CURRENCY as Currency
});

const expenseAmounts = reactive({
  dues: 0 as number | null,
  fuel: 0 as number | null,
  buildingRepairs: 0 as number | null,
  otherExpenses: 0 as number | null
});

const errors = ref<Record<string, string>>({});
const saving = ref(false);

const editMode = computed(() => edited !== null);
const isIndividualBoiler = computed(() => form.heatingType === 'IndividualBoiler');
const title = computed(() => (editMode.value ? 'Apartment Settings' : 'Create Apartment'));

function initializeForm(): void {
  errors.value = {};

  form.name = edited?.name ?? '';
  form.address = edited?.address ?? '';
  form.heatingType = edited?.heatingType ?? 'CentralHeating';
  form.whatsAppNumber = edited?.whatsAppNumber ?? '';
  form.paymentDueDay = edited?.paymentDueDay ?? 10;
  form.isActive = edited?.isActive ?? true;
  form.currency = edited?.currency ?? DEFAULT_CURRENCY;

  expenseAmounts.dues = 0;
  expenseAmounts.fuel = 0;
  expenseAmounts.buildingRepairs = 0;
  expenseAmounts.otherExpenses = 0;
}

watch(
  () => [visible.value, edited] as const,
  ([isOpen]) => {
    if (isOpen) {
      initializeForm();
    }
  },
  { immediate: true }
);

// With individual boilers, the fuel accrual is $0 per member; the field is locked.
watch(isIndividualBoiler, (isBoiler) => {
  if (isBoiler) {
    expenseAmounts.fuel = 0;
  }
});

function validate(): boolean {
  const next: Record<string, string> = {};
  const label = form.name.trim();

  if (!label) {
    next.name = 'Apartment name is required.';
  } else if (label.length > 160) {
    next.name = 'Apartment name must not exceed 160 characters.';
  }

  if (form.address.trim().length > 400) {
    next.address = 'Address must not exceed 400 characters.';
  }

  const number = form.whatsAppNumber.trim();
  if (number && !PHONE_PATTERN.test(number)) {
    next.whatsAppNumber = 'The number must contain 10 digits without a leading zero.';
  }

  const day = form.paymentDueDay;
  if (!day || !Number.isInteger(day) || day < 1 || day > 28) {
    next.paymentDueDay = 'Payment due day must be between 1 and 28.';
  }

  errors.value = next;
  return Object.keys(next).length === 0;
}

function currencyText(code: string): string {
  const option = CURRENCY_OPTIONS.find((item) => item.code === code);
  return option ? `${option.flag} ${option.code}` : code;
}

function emptyToNull(value: string): string | null {
  const trimmed = value.trim();
  return trimmed.length > 0 ? trimmed : null;
}

async function save(): Promise<void> {
  if (!validate()) {
    return;
  }

  saving.value = true;

  try {
    if (edited) {
      const response = await apartmentService.update(edited.id, {
        name: form.name.trim(),
        address: emptyToNull(form.address),
        heatingType: form.heatingType,
        whatsAppNumber: emptyToNull(form.whatsAppNumber),
        paymentDueDay: form.paymentDueDay ?? 0,
        isActive: form.isActive,
        currency: form.currency
      });

      toast.add({
        severity: 'success',
        summary: 'Saved',
        detail: `${response.name} updated.`,
        life: 4000
      });

      if (response.fuelAmountReset) {
        toast.add({
          severity: 'warn',
          summary: 'Fuel amount reset',
          detail: 'The default fuel amount was reset to zero because the heating type is individual boiler.',
          life: 7000
        });
      }

      await apartmentStore.loadList();
    } else {
      const response = await apartmentService.create({
        name: form.name.trim(),
        address: emptyToNull(form.address),
        heatingType: form.heatingType,
        whatsAppNumber: emptyToNull(form.whatsAppNumber),
        paymentDueDay: form.paymentDueDay ?? 0,
        currency: form.currency,
        expenseAmounts: {
          dues: expenseAmounts.dues ?? 0,
          fuel: isIndividualBoiler.value ? 0 : (expenseAmounts.fuel ?? 0),
          buildingRepairs: expenseAmounts.buildingRepairs ?? 0,
          otherExpenses: expenseAmounts.otherExpenses ?? 0
        }
      });

      toast.add({
        severity: 'success',
        summary: 'Created',
        detail: `${response.name} added and set as the selected apartment.`,
        life: 4000
      });

      await apartmentStore.loadList();
      apartmentStore.select(response.id);
    }

    emit('saved');
    visible.value = false;
  } catch (error) {
    errors.value = fieldErrors(error);
    toast.add({
      severity: 'error',
      summary: 'Error',
      detail: errorMessage(error),
      life: 6000
    });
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
    :header="title"
    :style="{ width: '42rem' }"
    :breakpoints="{ '48rem': '95vw' }"
  >
    <div class="form-grid">
      <div class="form-field full-width">
        <label class="required" for="apartment-label">Apartment Name</label>
        <InputText
          id="apartment-label"
          v-model="form.name"
          maxlength="160"
          :invalid="Boolean(errors.name)"
          placeholder="e.g. Maple Apartments"
        />
        <small v-if="errors.name" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.name }}
        </small>
      </div>

      <div class="form-field full-width">
        <label for="apartment-address">Address</label>
        <Textarea
          id="apartment-address"
          v-model="form.address"
          class="full-width"
          rows="2"
          maxlength="400"
          auto-resize
          :invalid="Boolean(errors.address)"
          placeholder="Neighborhood, street, number / district / province"
        />
        <small v-if="errors.address" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.address }}
        </small>
      </div>

      <div class="form-field">
        <label class="required" for="apartment-heating">Heating Type</label>
        <Select
          id="apartment-heating"
          v-model="form.heatingType"
          :options="heatingTypeOptions"
          option-label="label"
          option-value="value"
          :invalid="Boolean(errors.heatingType)"
          class="full"
        />
        <small v-if="errors.heatingType" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.heatingType }}
        </small>
      </div>

      <div class="form-field">
        <label class="required" for="apartment-currency">Currency</label>
        <Select
          v-model="form.currency"
          input-id="apartment-currency"
          aria-label="Currency"
          data-testid="apartment-currency"
          :options="CURRENCY_OPTIONS"
          option-label="code"
          option-value="code"
          :invalid="Boolean(errors.currency)"
          class="full"
        >
          <template #value="{ value, placeholder }">
            <span v-if="value">{{ currencyText(value) }}</span>
            <span v-else>{{ placeholder }}</span>
          </template>
          <template #option="{ option }">
            <span>{{ option.flag }} {{ option.code }}</span>
          </template>
        </Select>
        <small v-if="errors.currency" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.currency }}
        </small>
      </div>

      <div class="form-field">
        <label for="apartment-payment-due" class="required">Payment Due Day</label>
        <InputNumber
          id="apartment-payment-due"
          v-model="form.paymentDueDay"
          :min="1"
          :max="28"
          :use-grouping="false"
          show-buttons
          :invalid="Boolean(errors.paymentDueDay)"
          class="full"
        />
        <small class="field-hint">Day of the month when payment is due (1-28).</small>
        <small v-if="errors.paymentDueDay" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.paymentDueDay }}
        </small>
      </div>

      <div class="form-field">
        <label for="apartment-whatsapp">WhatsApp Number</label>
        <InputText
          id="apartment-whatsapp"
          v-model="form.whatsAppNumber"
          maxlength="10"
          inputmode="numeric"
          :invalid="Boolean(errors.whatsAppNumber)"
          placeholder="5321234567"
        />
        <small class="field-hint">
          The number members will send bot commands to. Enter 10 digits without a leading zero.
        </small>
        <small v-if="errors.whatsAppNumber" class="field-hint" style="color: var(--p-red-500)">
          {{ errors.whatsAppNumber }}
        </small>
      </div>

      <div v-if="editMode" class="form-field">
        <label for="apartment-active">Status</label>
        <div class="row">
          <ToggleSwitch id="apartment-active" v-model="form.isActive" />
          <span class="faded">Apartment is active</span>
        </div>
        <small class="field-hint">Inactive apartments cannot be used for operations in the panel.</small>
      </div>
    </div>

    <template v-if="editMode">
      <Divider />
      <Message severity="info" :closable="false">
        Expense amounts are updated on the "Expense Settings" screen.
      </Message>
    </template>

    <template v-else>
      <Divider align="left"><span class="bold">Monthly Expense Amounts</span></Divider>

      <div class="form-grid">
        <div class="form-field">
          <label for="expense-dues">Dues</label>
          <InputNumber
            id="expense-dues"
            v-model="expenseAmounts.dues"
            mode="currency"
            currency="USD"
            locale="en-US"
            :min="0"
            :max="1000000"
            class="full"
          />
        </div>

        <div class="form-field">
          <label for="expense-fuel">Fuel</label>
          <InputNumber
            id="expense-fuel"
            v-model="expenseAmounts.fuel"
            mode="currency"
            currency="USD"
            locale="en-US"
            :min="0"
            :max="1000000"
            :disabled="isIndividualBoiler"
            class="full"
          />
          <small v-if="isIndividualBoiler" class="field-hint">
            With individual boilers, the fuel accrual is $0 per member.
          </small>
        </div>

        <div class="form-field">
          <label for="expense-repairs">Building Repairs</label>
          <InputNumber
            id="expense-repairs"
            v-model="expenseAmounts.buildingRepairs"
            mode="currency"
            currency="USD"
            locale="en-US"
            :min="0"
            :max="1000000"
            class="full"
          />
          <small class="field-hint">Building repairs are not charged to tenants.</small>
        </div>

        <div class="form-field">
          <label for="expense-other">Other Expenses</label>
          <InputNumber
            id="expense-other"
            v-model="expenseAmounts.otherExpenses"
            mode="currency"
            currency="USD"
            locale="en-US"
            :min="0"
            :max="1000000"
            class="full"
          />
        </div>
      </div>
    </template>

    <template #footer>
      <Button label="Cancel" severity="secondary" text :disabled="saving" @click="close" />
      <Button
        :label="editMode ? 'Save' : 'Create'"
        icon="pi pi-check"
        :loading="saving"
        @click="save"
      />
    </template>
  </Dialog>
</template>
