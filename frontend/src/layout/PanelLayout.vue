<script setup lang="ts">
import Button from 'primevue/button';
import Menu from 'primevue/menu';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RouterLink, RouterView, useRouter } from 'vue-router';
import ApartmentSelector from '@/layout/ApartmentSelector.vue';
import { transactionService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { errorMessage } from '@/shared/errorMessage';
import { roleLabels } from '@/shared/constants';
import { formatMoney, formatDate } from '@/shared/format';
import type { Policy } from '@/shared/permission';
import type { MenuItem } from 'primevue/menuitem';

interface MenuEntry {
  label: string;
  icon: string;
  target: string;
  policy: Policy;
}

const auth = useAuthStore();
const apartmentStore = useApartmentStore();
const router = useRouter();
const toast = useToast();

const userMenu = ref<InstanceType<typeof Menu> | null>(null);
const apartmentError = ref<string | null>(null);

const menuEntries: MenuEntry[] = [
  { label: 'Dashboard', icon: 'pi pi-home', target: '/', policy: 'Read' },
  { label: 'Members', icon: 'pi pi-users', target: '/members', policy: 'Read' },
  { label: 'Transactions', icon: 'pi pi-wallet', target: '/transactions', policy: 'Read' },
  { label: 'Announcements', icon: 'pi pi-megaphone', target: '/announcements', policy: 'Read' },
  { label: 'Apartments', icon: 'pi pi-building', target: '/apartments', policy: 'Read' },
  {
    label: 'Expense Settings',
    icon: 'pi pi-sliders-h',
    target: '/apartments/expense-settings',
    policy: 'ApartmentManagement'
  },
  {
    label: 'Panel Users',
    icon: 'pi pi-id-card',
    target: '/panel-users',
    policy: 'UserManagement'
  }
];

const visibleMenu = computed(() => menuEntries.filter((input) => auth.isAuthorized(input.policy)));

const roleText = computed(() => auth.roles.map((role) => roleLabels[role]).join(', '));

const userMenuItems = computed<MenuItem[]>(() => [
  { label: auth.email, disabled: true },
  { separator: true },
  {
    label: 'Change Password',
    icon: 'pi pi-key',
    command: () => router.push({ name: 'change-password' })
  },
  {
    label: 'Sign Out',
    icon: 'pi pi-sign-out',
    command: async () => {
      await auth.signOut();
      apartmentStore.clear();
      await router.replace({ name: 'sign-in' });
    }
  }
]);

let warningTimer: ReturnType<typeof setTimeout> | undefined;
let unmounted = false;

/** Displays a toast warning for overdue balances 3 seconds after startup. */
async function warnAboutOverdueBalances(apartmentId: string): Promise<void> {
  clearTimeout(warningTimer);
  try {
    const overdueItems = await transactionService.getOverdueBalances(apartmentId);
    // Do not display a stale warning if the user left the panel or changed apartments during the request.
    if (overdueItems.length === 0 || unmounted || apartmentId !== apartmentStore.selectedId) {
      return;
    }

    const firstItems = overdueItems.slice(0, 5);
    const remaining = overdueItems.length - firstItems.length;
    const rows = firstItems.map(
      (record) =>
        `${record.unitNumber} · ${record.fullName}: ${formatMoney(record.balance)} (due ${formatDate(record.dueDate)}, ${record.daysOverdue} days overdue)`
    );

    if (remaining > 0) {
      rows.push(`and ${remaining} more members…`);
    }

    warningTimer = setTimeout(() => {
      toast.add({
        severity: 'warn',
        summary: `There are ${overdueItems.length} overdue payments`,
        detail: rows.join('\n'),
        life: 12_000
      });
    }, 3000);
  } catch {
    // This warning is informational; failure does not interrupt page operation.
  }
}

onBeforeUnmount(() => {
  unmounted = true;
  clearTimeout(warningTimer);
});

onMounted(async () => {
  if (!apartmentStore.isLoaded) {
    try {
      await apartmentStore.loadList();
    } catch (error) {
      apartmentError.value = errorMessage(error, 'Could not retrieve the apartment list.');
    }
  }

  if (apartmentStore.selectedId) {
    await warnAboutOverdueBalances(apartmentStore.selectedId);
  }
});

// Show overdue balance warnings for the newly selected apartment.
watch(
  () => apartmentStore.selectedId,
  async (newId, oldId) => {
    if (newId && oldId && newId !== oldId) {
      await warnAboutOverdueBalances(newId);
    }
  }
);
</script>

<template>
  <div class="panel-shell">
    <aside class="panel-side">
      <div class="brand">
        <i class="pi pi-building-columns" />
        <span>UncleFuat</span>
      </div>

      <div class="menu-title">Management</div>

      <nav class="column" style="gap: 0.125rem">
        <RouterLink
          v-for="input in visibleMenu"
          :key="input.target"
          :to="input.target"
          class="menu-link"
          active-class="active"
          :exact-active-class="input.target === '/' ? 'active' : ''"
        >
          <i :class="input.icon" />
          <span>{{ input.label }}</span>
        </RouterLink>
      </nav>
    </aside>

    <div class="panel-body">
      <header class="panel-top">
        <ApartmentSelector />

        <div class="push-right row">
          <div class="column" style="gap: 0; text-align: right">
            <span class="bold">{{ auth.fullName }}</span>
            <span class="field-hint">{{ roleText }}</span>
          </div>

          <Button
            icon="pi pi-user"
            severity="secondary"
            text
            rounded
            aria-label="User menu"
            @click="userMenu?.toggle($event)"
          />
          <Menu ref="userMenu" :model="userMenuItems" popup />
        </div>
      </header>

      <main class="panel-content">
        <Message v-if="apartmentError" severity="error" class="full" style="margin-bottom: 1rem">
          {{ apartmentError }}
        </Message>

        <Message
          v-else-if="apartmentStore.isLoaded && apartmentStore.apartments.length === 0"
          severity="info"
          class="full"
          style="margin-bottom: 1rem"
        >
          No apartments have been registered yet. To get started,
          <RouterLink to="/apartments">create an apartment</RouterLink> first.
        </Message>

        <RouterView />
      </main>
    </div>
  </div>
</template>
