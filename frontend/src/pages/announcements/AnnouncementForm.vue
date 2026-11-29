<script setup lang="ts">
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { computed, reactive, ref, watch } from 'vue';
import { announcementService } from '@/api/services';
import { toDateText, parseDateText } from '@/shared/format';
import { fieldErrors, errorMessage } from '@/shared/errorMessage';
import type { AnnouncementRow } from '@/types/api';

/**
 * Dialog for creating/editing announcements.
 * Dates are sent to the API as "yyyy-MM-dd" strings; DatePicker holds a Date object.
 */
const visible = defineModel<boolean>('visible', { required: true });

const { apartmentId, edited = null } = defineProps<{
  apartmentId: string;
  edited?: AnnouncementRow | null;
}>();

const emit = defineEmits<{ (e: 'saved'): void }>();

const toast = useToast();

const titleLimit = 200;
const contentLimit = 4000;

interface AnnouncementForm {
  title: string;
  content: string;
  publishedOn: Date | null;
  expiresOn: Date | null;
  isActive: boolean;
}

function emptyForm(): AnnouncementForm {
  return {
    title: '',
    content: '',
    publishedOn: new Date(),
    expiresOn: null,
    isActive: true
  };
}

const form = reactive<AnnouncementForm>(emptyForm());
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const editMode = computed(() => edited !== null);
const title = computed(() => (editMode.value ? 'Edit Announcement' : 'New Announcement'));

function prepareForm(): void {
  errors.value = {};

  if (!edited) {
    Object.assign(form, emptyForm());
    return;
  }

  Object.assign(form, {
    title: edited.title,
    content: edited.content,
    publishedOn: parseDateText(edited.publishedOn),
    expiresOn: parseDateText(edited.expiresOn),
    isActive: edited.isActive
  });
}

watch(visible, (open) => {
  if (open) {
    prepareForm();
  }
});

function validate(): boolean {
  const found: Record<string, string> = {};

  if (!form.title.trim()) {
    found.title = 'Title is required.';
  } else if (form.title.trim().length > titleLimit) {
    found.title = `Title must not exceed ${titleLimit} characters.`;
  }

  if (!form.content.trim()) {
    found.content = 'Content is required.';
  } else if (form.content.trim().length > contentLimit) {
    found.content = `Content must not exceed ${contentLimit} characters.`;
  }

  const publication = form.publishedOn ?? new Date();
  if (form.expiresOn && form.expiresOn < publication) {
    found.expiresOn = 'The end date cannot be before the publication date.';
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
      await announcementService.update(edited.id, {
        apartmentId,
        title: form.title.trim(),
        content: form.content.trim(),
        publishedOn: toDateText(form.publishedOn ?? new Date()) ?? '',
        expiresOn: toDateText(form.expiresOn),
        isActive: form.isActive
      });
    } else {
      await announcementService.create({
        apartmentId,
        title: form.title.trim(),
        content: form.content.trim(),
        publishedOn: toDateText(form.publishedOn),
        expiresOn: toDateText(form.expiresOn)
      });
    }

    toast.add({
      severity: 'success',
      summary: 'Saved',
      detail: edited ? 'Announcement updated.' : 'Announcement created.',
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
        <label for="announcement-title" class="required">Title</label>
        <InputText
          id="announcement-title"
          v-model="form.title"
          :maxlength="titleLimit"
          :invalid="Boolean(errors.title)"
          autocomplete="off"
          placeholder="E.g. Elevator maintenance"
        />
        <small v-if="errors.title" class="field-hint">{{ errors.title }}</small>
      </div>

      <div class="form-field full-width">
        <label for="announcement-content" class="required">Content</label>
        <Textarea
          id="announcement-content"
          v-model="form.content"
          class="full-width"
          rows="6"
          :maxlength="contentLimit"
          :invalid="Boolean(errors.content)"
          placeholder="Enter the announcement text"
        />
        <small class="field-hint">{{ form.content.length }} / {{ contentLimit }} characters</small>
        <small v-if="errors.content" class="field-hint">{{ errors.content }}</small>
      </div>

      <div class="form-field">
        <label for="announcement-publication">Publication Date</label>
        <DatePicker
          id="announcement-publication"
          v-model="form.publishedOn"
          date-format="mm/dd/yy"
          show-icon
          icon-display="input"
          :invalid="Boolean(errors.publishedOn)"
        />
        <small class="field-hint">Defaults to today if left blank.</small>
        <small v-if="errors.publishedOn" class="field-hint">{{ errors.publishedOn }}</small>
      </div>

      <div class="form-field">
        <label for="announcement-end">End Date</label>
        <DatePicker
          id="announcement-end"
          v-model="form.expiresOn"
          date-format="mm/dd/yy"
          show-icon
          icon-display="input"
          show-button-bar
          :invalid="Boolean(errors.expiresOn)"
        />
        <small class="field-hint">No expiration if left blank.</small>
        <small v-if="errors.expiresOn" class="field-hint">{{ errors.expiresOn }}</small>
      </div>

      <div v-if="editMode" class="form-field full-width">
        <label for="announcement-active">Announcement active</label>
        <div class="row">
          <ToggleSwitch id="announcement-active" v-model="form.isActive" />
          <span class="faded">{{ form.isActive ? 'Published' : 'Inactive' }}</span>
        </div>
        <small class="field-hint">Inactive announcements are excluded from the published-only list.</small>
      </div>
    </div>

    <template #footer>
      <Button label="Cancel" severity="secondary" text :disabled="saving" @click="close" />
      <Button label="Save" icon="pi pi-check" :loading="saving" @click="save" />
    </template>
  </Dialog>
</template>
