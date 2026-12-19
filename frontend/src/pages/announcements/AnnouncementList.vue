<script setup lang="ts">
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Column from 'primevue/column';
import DataTable, { type DataTablePageEvent } from 'primevue/datatable';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { useConfirm } from 'primevue/useconfirm';
import { useToast } from 'primevue/usetoast';
import { computed, onMounted, ref, watch } from 'vue';
import { announcementService } from '@/api/services';
import { useApartmentStore } from '@/stores/apartmentStore';
import { useAuthStore } from '@/stores/authStore';
import { formatDate, formatDateTime } from '@/shared/format';
import { errorMessage } from '@/shared/errorMessage';
import { pageSizeOptions } from '@/shared/constants';
import type { AnnouncementRow } from '@/types/api';
import AnnouncementForm from '@/pages/announcements/AnnouncementForm.vue';

const apartmentStore = useApartmentStore();
const auth = useAuthStore();
const toast = useToast();
const confirm = useConfirm();

const records = ref<AnnouncementRow[]>([]);
// null = total unknown (no apartment, or last request failed); hides the heading count.
const totalRecords = ref<number | null>(null);
const page = ref(1);
const pageSize = ref(25);
const activeOnly = ref(false);
const loading = ref(false);

const formVisible = ref(false);
const edited = ref<AnnouncementRow | null>(null);

const heading = computed(() =>
  loading.value || totalRecords.value === null
    ? 'Announcements'
    : `Announcements (${totalRecords.value})`
);

async function load(): Promise<void> {
  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId) {
    records.value = [];
    totalRecords.value = null;
    return;
  }

  loading.value = true;

  try {
    const response = await announcementService.list({
      apartmentId,
      activeOnly: activeOnly.value ? true : null,
      page: page.value,
      pageSize: pageSize.value
    });

    records.value = response.items;
    totalRecords.value = response.totalCount;
  } catch (error) {
    totalRecords.value = null;
    toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
  } finally {
    loading.value = false;
  }
}

function pageChanged(event: DataTablePageEvent): void {
  page.value = event.first / event.rows + 1;
  pageSize.value = event.rows;
  void load();
}

function reload(): void {
  page.value = 1;
  void load();
}

function newAnnouncement(): void {
  edited.value = null;
  formVisible.value = true;
}

function edit(row: AnnouncementRow): void {
  edited.value = row;
  formVisible.value = true;
}

function remove(row: AnnouncementRow): void {
  const apartmentId = apartmentStore.selectedId;

  if (!apartmentId) {
    return;
  }

  confirm.require({
    message: `The announcement "${row.title}" will be deleted. Are you sure?`,
    header: 'Delete announcement',
    icon: 'pi pi-exclamation-triangle',
    acceptLabel: 'Yes',
    rejectLabel: 'No',
    acceptProps: { severity: 'danger' },
    accept: async () => {
      try {
        await announcementService.remove(apartmentId, row.id);
        toast.add({
          severity: 'success',
          summary: 'Deleted',
          detail: 'Announcement deleted.',
          life: 4000
        });
        await load();
      } catch (error) {
        toast.add({ severity: 'error', summary: 'Error', detail: errorMessage(error), life: 6000 });
      }
    }
  });
}

function todayText(): string {
  const today = new Date();
  const month = String(today.getMonth() + 1).padStart(2, '0');
  const day = String(today.getDate()).padStart(2, '0');
  return `${today.getFullYear()}-${month}-${day}`;
}

type StatusBadge = { label: string; color: 'success' | 'warn' | 'danger' | 'info' };

function statusBadge(row: AnnouncementRow): StatusBadge {
  if (!row.isActive) {
    return { label: 'Inactive', color: 'danger' };
  }

  const today = todayText();

  if (row.expiresOn && row.expiresOn < today) {
    return { label: 'Expired', color: 'warn' };
  }

  if (row.publishedOn > today) {
    return { label: 'Pending publication', color: 'info' };
  }

  return { label: 'Published', color: 'success' };
}

watch(
  () => apartmentStore.selectedId,
  () => {
    reload();
  }
);

watch(activeOnly, () => {
  reload();
});

onMounted(() => {
  void load();
});
</script>

<template>
  <section class="column">
    <div class="page-title">
      <div>
        <h1>{{ heading }}</h1>
        <p>{{ apartmentStore.selectedName }}</p>
      </div>
      <Button
        v-if="auth.isAuthorized('MemberManagement')"
        label="New Announcement"
        icon="pi pi-plus"
        :disabled="!apartmentStore.selectedId"
        @click="newAnnouncement"
      />
    </div>

    <Message v-if="!apartmentStore.selectedId" severity="info">Select an apartment first.</Message>

    <template v-else>
      <div class="card column">
        <div class="wrapping-row">
          <div class="row">
            <Checkbox v-model="activeOnly" input-id="announcement-only-active" binary />
            <label for="announcement-only-active">Published announcements only</label>
          </div>
        </div>
      </div>

      <div class="card">
        <DataTable
          :value="records"
          lazy
          paginator
          :rows="pageSize"
          :total-records="totalRecords ?? 0"
          :first="(page - 1) * pageSize"
          :loading="loading"
          :rows-per-page-options="pageSizeOptions"
          data-key="id"
          @page="pageChanged"
        >
          <template #empty>
            <span class="faded">No announcements found.</span>
          </template>

          <Column field="title" header="Title">
            <template #body="{ data }">
              <span class="bold">{{ data.title }}</span>
            </template>
          </Column>

          <Column field="content" header="Content">
            <template #body="{ data }">
              <span v-tooltip.top="data.content" class="content-trimmed">{{ data.content }}</span>
            </template>
          </Column>

          <Column field="publishedOn" header="Publication Date" style="width: 9rem">
            <template #body="{ data }">{{ formatDate(data.publishedOn) }}</template>
          </Column>

          <Column field="expiresOn" header="End Date" style="width: 9rem">
            <template #body="{ data }">
              <span v-if="data.expiresOn">{{ formatDate(data.expiresOn) }}</span>
              <span v-else class="faded">No expiration</span>
            </template>
          </Column>

          <Column header="Status" style="width: 9rem">
            <template #body="{ data }">
              <Tag :value="statusBadge(data).label" :severity="statusBadge(data).color" />
            </template>
          </Column>

          <Column field="createdAt" header="Created" style="width: 11rem">
            <template #body="{ data }">
              <span class="faded">{{ formatDateTime(data.createdAt) }}</span>
            </template>
          </Column>

          <Column
            v-if="auth.isAuthorized('MemberManagement')"
            header="Actions"
            style="width: 8rem"
            body-class="right-aligned"
          >
            <template #body="{ data }">
              <div class="row" style="justify-content: flex-end">
                <Button
                  icon="pi pi-pencil"
                  severity="secondary"
                  text
                  rounded
                  aria-label="Edit"
                  v-tooltip.top="'Edit'"
                  @click="edit(data)"
                />
                <Button
                  icon="pi pi-trash"
                  severity="danger"
                  text
                  rounded
                  aria-label="Delete"
                  v-tooltip.top="'Delete'"
                  @click="remove(data)"
                />
              </div>
            </template>
          </Column>
        </DataTable>
      </div>

      <AnnouncementForm
        v-model:visible="formVisible"
        :apartment-id="apartmentStore.selectedId"
        :edited="edited"
        @saved="load"
      />
    </template>
  </section>
</template>

<style scoped>
.content-trimmed {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  max-width: 28rem;
  white-space: pre-line;
}
</style>
