<script setup lang="ts">
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Message from 'primevue/message';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Textarea from 'primevue/textarea';
import { useToast } from 'primevue/usetoast';
import { computed, ref, watch } from 'vue';
import { transactionService } from '@/api/services';
import { formatMoney, toDateText } from '@/shared/format';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import {
  monthOptions,
  balanceStatusLabels,
  expenseTypeOptions,
  transactionDirectionOptions
} from '@/shared/constants';
import MemberSelector from '@/shared/MemberSelector.vue';
import type {
  ExpenseType,
  CreateTransactionResponse,
  TransactionDirection,
  MemberListRow
} from '@/types/api';

/**
 * Enter a transaction (accrual/payment) for a single member.
 * The member list and transaction ledger use the same component.
 */
const visible = defineModel<boolean>('visible', { required: true });

const { apartmentId, preselectedMember = null } = defineProps<{
  apartmentId: string;
  preselectedMember?: MemberListRow | null;
}>();

const emit = defineEmits<{
  (e: 'saved', response: CreateTransactionResponse): void;
}>();

const toast = useToast();

const member = ref<MemberListRow | null>(null);
const direction = ref<TransactionDirection>('Payment');
const expenseType = ref<ExpenseType | null>('Dues');
const amount = ref<number | null>(null);
const transactionDate = ref<Date | null>(new Date());
const periodYear = ref<number | null>(null);
const periodMonth = ref<number | null>(null);
const dueDate = ref<Date | null>(null);
const description = ref('');

const saving = ref(false);
const errors = ref<Record<string, string>>({});

const isPeriodRequired = computed(() => direction.value === 'Accrual');

const amountLabel = computed(() =>
  direction.value === 'Accrual' ? 'Accrual Amount' : 'Amount Paid'
);

/** Start fresh each time the dialog opens, retaining the externally selected member. */
function prepareForm(): void {
  member.value = preselectedMember ?? null;
  direction.value = 'Payment';
  expenseType.value = 'Dues';
  amount.value = null;
  transactionDate.value = new Date();
  periodYear.value = null;
  periodMonth.value = null;
  dueDate.value = null;
  description.value = '';
  errors.value = {};
}

/** Retain the member and date after saving to make repeated entry easier. */
function resetForm(): void {
  member.value = preselectedMember ?? member.value;
  amount.value = null;
  dueDate.value = null;
  description.value = '';
  errors.value = {};
}

watch(visible, (open) => {
  if (open) {
    prepareForm();
  }
});

watch(
  () => preselectedMember,
  (next) => {
    if (visible.value) {
      member.value = next ?? null;
    }
  }
);

watch(direction, () => {
  delete errors.value.periodYear;
  delete errors.value.periodMonth;
});

function validate(): boolean {
  const found: Record<string, string> = {};

  if (!member.value) {
    found.memberId = 'Select a member.';
  }

  if (!expenseType.value) {
    found.expenseType = 'Select a transaction type.';
  }

  if (amount.value === null || amount.value <= 0) {
    found.amount = 'The amount must be greater than zero.';
  } else if (amount.value > 1000000) {
    found.amount = 'The amount cannot exceed TRY 1,000,000.';
  }

  const hasYear = periodYear.value !== null;
  const hasMonth = periodMonth.value !== null;

  if (isPeriodRequired.value) {
    if (!hasYear) {
      found.periodYear = 'The period year is required for accruals.';
    }

    if (!hasMonth) {
      found.periodMonth = 'The period month is required for accruals.';
    }
  } else if (hasYear !== hasMonth) {
    if (!hasYear) {
      found.periodYear = 'Enter a year when specifying a period month.';
    } else {
      found.periodMonth = 'Enter a month when specifying a period year.';
    }
  }

  if (hasYear && (periodYear.value! < 2000 || periodYear.value! > 2100)) {
    found.periodYear = 'The period year must be between 2000 and 2100.';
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
    const response = await transactionService.create({
      apartmentId,
      memberId: member.value!.id,
      expenseType: expenseType.value!,
      direction: direction.value,
      amount: amount.value!,
      transactionDate: toDateText(transactionDate.value),
      periodYear: periodYear.value,
      periodMonth: periodMonth.value,
      dueDate: toDateText(dueDate.value),
      description: description.value.trim() || null
    });

    toast.add({
      severity: 'success',
      summary: 'Transaction saved',
      detail: `${response.unitNumber} · ${response.fullName} — new balance: ${formatMoney(response.newBalance)} (${balanceStatusLabels[response.balanceStatus]})`,
      life: 6000
    });

    if (response.isOverdue) {
      toast.add({
        severity: 'warn',
        summary: 'Payment overdue',
        detail: 'This member’s due date has passed and they still have an outstanding debt.',
        life: 8000
      });
    }

    emit('saved', response);
    visible.value = false;
    resetForm();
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
    header="Transaction Entry"
    :style="{ width: '38rem' }"
    :breakpoints="{ '48rem': '95vw' }"
  >
    <div class="form-grid">
      <div class="form-field full-width">
        <label class="required" for="transaction-member">Member</label>
        <MemberSelector
          id="transaction-member"
          v-model="member"
          :apartment-id="apartmentId"
          :is-invalid="Boolean(errors.memberId)"
        />
        <Message v-if="errors.memberId" severity="error" size="small" variant="simple">
          {{ errors.memberId }}
        </Message>
        <span v-else-if="member" class="field-hint">
          Current balance: {{ formatMoney(member.balance) }} ({{ balanceStatusLabels[member.balanceStatus] }})
        </span>
      </div>

      <div class="form-field">
        <label class="required" for="transaction-direction">Transaction Direction</label>
        <SelectButton
          id="transaction-direction"
          v-model="direction"
          :options="transactionDirectionOptions"
          option-label="label"
          option-value="value"
          :allow-empty="false"
        />
        <Message v-if="errors.direction" severity="error" size="small" variant="simple">
          {{ errors.direction }}
        </Message>
      </div>

      <div class="form-field">
        <label class="required" for="transaction-type">Transaction Type</label>
        <Select
          id="transaction-type"
          v-model="expenseType"
          :options="expenseTypeOptions"
          option-label="label"
          option-value="value"
          placeholder="Select an expense type"
          :invalid="Boolean(errors.expenseType)"
          class="full"
        />
        <Message v-if="errors.expenseType" severity="error" size="small" variant="simple">
          {{ errors.expenseType }}
        </Message>
      </div>

      <div class="form-field">
        <label class="required" for="transaction-amount">{{ amountLabel }}</label>
        <InputNumber
          id="transaction-amount"
          v-model="amount"
          mode="currency"
          currency="TRY"
          locale="en-US"
          :min="0.01"
          :max="1000000"
          :invalid="Boolean(errors.amount)"
          class="full"
          input-class="full"
        />
        <span class="field-hint">You can also enter an amount less than the payment due.</span>
        <Message v-if="errors.amount" severity="error" size="small" variant="simple">
          {{ errors.amount }}
        </Message>
      </div>

      <div class="form-field">
        <label for="transaction-transaction-date">Transaction Date</label>
        <DatePicker
          id="transaction-transaction-date"
          v-model="transactionDate"
          date-format="mm/dd/yy"
          show-icon
          :invalid="Boolean(errors.transactionDate)"
          class="full"
        />
        <Message v-if="errors.transactionDate" severity="error" size="small" variant="simple">
          {{ errors.transactionDate }}
        </Message>
      </div>

      <div class="form-field">
        <label :class="{ required: isPeriodRequired }" for="transaction-period-year">Period Year</label>
        <InputNumber
          id="transaction-period-year"
          v-model="periodYear"
          :use-grouping="false"
          :min="2000"
          :max="2100"
          placeholder="e.g. 2026"
          :invalid="Boolean(errors.periodYear)"
          class="full"
          input-class="full"
        />
        <Message v-if="errors.periodYear" severity="error" size="small" variant="simple">
          {{ errors.periodYear }}
        </Message>
      </div>

      <div class="form-field">
        <label :class="{ required: isPeriodRequired }" for="transaction-period-month">Period Month</label>
        <Select
          id="transaction-period-month"
          v-model="periodMonth"
          :options="monthOptions"
          option-label="label"
          option-value="value"
          placeholder="Select a month"
          show-clear
          :invalid="Boolean(errors.periodMonth)"
          class="full"
        />
        <span v-if="!isPeriodRequired" class="field-hint">
          The period is optional for payments; if specified, enter both the year and month.
        </span>
        <Message v-if="errors.periodMonth" severity="error" size="small" variant="simple">
          {{ errors.periodMonth }}
        </Message>
      </div>

      <div class="form-field">
        <label for="transaction-due-date">Due Date</label>
        <DatePicker
          id="transaction-due-date"
          v-model="dueDate"
          date-format="mm/dd/yy"
          show-icon
          show-button-bar
          :invalid="Boolean(errors.dueDate)"
          class="full"
        />
        <span class="field-hint">
          The date a member with an overdue payment has promised to pay. Optional.
        </span>
        <Message v-if="errors.dueDate" severity="error" size="small" variant="simple">
          {{ errors.dueDate }}
        </Message>
      </div>

      <div class="form-field full-width">
        <label for="transaction-description">Description</label>
        <Textarea
          id="transaction-description"
          v-model="description"
          rows="3"
          :maxlength="500"
          auto-resize
          class="full-width full"
          :invalid="Boolean(errors.description)"
        />
        <Message v-if="errors.description" severity="error" size="small" variant="simple">
          {{ errors.description }}
        </Message>
      </div>
    </div>

    <template #footer>
      <Button label="Cancel" severity="secondary" text :disabled="saving" @click="close" />
      <Button label="Save" icon="pi pi-check" :loading="saving" @click="save" />
    </template>
  </Dialog>
</template>
