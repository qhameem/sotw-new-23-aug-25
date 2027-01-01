<template>
  <div class="min-h-screen bg-white text-gray-900 font-sans pb-20">
    <!-- Main Content Area -->
    <div class="w-full pt-6 md:pt-8" :class="{
      'max-w-[720px]': !isSubmissionPage,
      'mx-auto px-4': !isSubmissionPage && (isEditMode || showAdminSandboxControls)
    }">
      
      <transition name="fade-slide" mode="out-in">
        <!-- Landing View -->
        <div v-if="!showForm" key="landing">
          <!-- Left Column: Entry Options -->
          <div class="space-y-6">
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
              <h1 class="text-2xl font-bold text-gray-800">
                <span v-if="isEditMode" class="inline-flex items-center gap-3">
                  <span class="font-medium text-gray-500">Edit</span>
                  <img
                    v-if="headingLogoUrl"
                    :src="headingLogoUrl"
                    :alt="`${editProductName} logo`"
                    class="h-8 w-8 rounded-md border border-slate-200 object-cover"
                  >
                  <span>{{ editProductName }}</span>
                </span>
                <span v-else>{{ formHeading }}</span>
              </h1>
              <div v-if="showAdminSandboxControls" class="md:max-w-sm md:flex-shrink-0">
                <AdminSandboxBanner
                  :modelValue="form"
                  :sandboxNotice="sandboxNotice"
                  :isLoading="isLoading"
                  @update:modelValue="handleFormDetailUpdate"
                />
              </div>
            </div>
            
            <!-- URL Input Block -->
            <ProductURLInput
              :modelValue="form.link"
              @update:modelValue="handleUrlInputUpdate"
              @validate-field="handleFieldValidationRequest"
              :isLoading="isLoading"
              :isUrlChecking="urlCheckPending"
              :urlCheckFailed="urlCheckFailed"
              :isUrlUnique="urlCheckedValue === form.link && !!urlCheckedValue && !urlExistsError"
              :isSandboxMode="showAdminSandboxControls && form.sandbox_mode"
              :loadingProgress="loadingProgress"
              :showPhaseTimings="isAdmin"
              :loadingMessage="loadingMessage"
              :isUrlInvalid="isUrlInvalid"
              :urlExistsError="urlExistsError"
              :urlMatchesDraft="urlMatchesDraft"
              :existingProduct="existingProduct"
              :fieldError="validationErrors.link"
              @getStarted="handleUrlFetch"
              @clear="clearForm"
              @manual="openManualMode"
            >
              <template #details>
                <AutofillStatus
                  v-if="isLoading || (isAdmin && extractionReport.length)"
                  :isLoading="isLoading"
                  :autofillProgress="autofillProgress"
                  :aiFilledCount="aiFilledCount"
                  :aiFieldCount="aiFieldCount"
                  :reviewRemaining="reviewRemaining"
                  :extractionIssues="extractionIssues"
                  :isAdmin="isAdmin"
                  :report="extractionReport"
                  :canStop="submitState !== 'loading'"
                  :reviewFieldsLabel="reviewFieldsLabel"
                  :draftAutosaveState="draftAutosaveState"
                  :displayProgress="displayProgress"
                  :currentAutofillFields="currentAutofillFields"
                  :nextAutofillFields="nextAutofillFields"
                  @regenerate="handleUrlFetch(form.link)"
                  @stop="handleStopFetching"
                />
              </template>
            </ProductURLInput>

            <Transition name="draft-list-fade">
              <div v-if="showDraftList" class="!mt-12 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <h2 class="text-sm font-semibold text-slate-900">Your unfinished submissions</h2>
                    <p class="text-xs text-slate-500">Resume an earlier product draft.</p>
                  </div>
                  <span class="rounded-full bg-white px-2.5 py-1 text-xs font-medium text-slate-600">
                    {{ submissionDrafts.length }}
                  </span>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                  <a
                    v-for="draft in submissionDrafts"
                    :key="draft.uuid"
                    :href="draft.resume_url"
                    class="rounded-xl border border-slate-200 bg-white p-3 text-left transition hover:border-sky-300 hover:bg-sky-50/40"
                  >
                    <p class="text-sm font-semibold text-slate-900">{{ draft.title }}</p>
                    <p v-if="draft.owner_name || draft.owner_email" class="mt-1 text-xs font-medium text-slate-600">
                      {{ draft.owner_name || draft.owner_email }}
                      <span v-if="draft.owner_name && draft.owner_email">({{ draft.owner_email }})</span>
                    </p>
                    <p v-if="draft.link" class="mt-1 line-clamp-2 text-xs text-slate-500">{{ draft.link }}</p>
                    <p class="mt-3 text-xs text-slate-400">Saved {{ draft.updated_at_label || 'recently' }}</p>
                  </a>
                </div>
              </div>
            </Transition>
          </div>

        </div>

        <!-- Full Form View -->
        <div v-else key="form">
          <!-- Left Main Column (Form Fields) -->
          <div class="space-y-10">
            <div>
              <div class="mb-6 flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <h1 class="text-3xl font-bold text-gray-900">
                  <span v-if="isEditMode" class="inline-flex items-center gap-3">
                    <span class="font-medium text-gray-500">Edit</span>
                    <img
                      v-if="headingLogoUrl"
                      :src="headingLogoUrl"
                      :alt="`${editProductName} logo`"
                      class="h-9 w-9 rounded-md border border-slate-200 object-cover"
                    >
                    <span>{{ editProductName }}</span>
                  </span>
                  <span v-else>{{ formHeading }}</span>
                </h1>
                <div v-if="showAdminSandboxControls" class="md:max-w-sm md:flex-shrink-0">
                  <AdminSandboxBanner
                    :modelValue="form"
                    :sandboxNotice="sandboxNotice"
                    :isLoading="isLoading"
                    :isUrlChecking="urlCheckPending"
                    :urlCheckFailed="urlCheckFailed"
                    @update:modelValue="handleFormDetailUpdate"
                  />
                </div>
              </div>

              <div
                class="pointer-events-none fixed bottom-4 right-4 z-40 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2"
                aria-live="polite"
                aria-atomic="false"
              >
                <transition name="fade">
                  <div
                    v-if="autofillReveal.active && !autofillNoticeDismissed"
                    class="pointer-events-auto flex items-start gap-3 rounded-xl border border-sky-100 bg-sky-50 px-4 py-3 text-xs text-sky-700 shadow-lg"
                  >
                    <span class="min-w-0 flex-1">
                      We’re filling this out step by step. Fields unlock as each piece of product info is ready.
                    </span>
                    <button
                      type="button"
                      class="-mr-1 -mt-1 rounded-md p-1 text-sky-500 transition hover:bg-sky-100 hover:text-sky-800 focus:outline-none focus:ring-2 focus:ring-sky-500"
                      aria-label="Dismiss autofill notification"
                      @click="autofillNoticeDismissed = true"
                    >
                      <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M5.22 5.22a.75.75 0 0 1 1.06 0L10 8.94l3.72-3.72a.75.75 0 1 1 1.06 1.06L11.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06L10 11.06l-3.72 3.72a.75.75 0 0 1-1.06-1.06L8.94 10 5.22 6.28a.75.75 0 0 1 0-1.06Z" />
                      </svg>
                    </button>
                  </div>
                </transition>

                <transition name="fade">
                  <div
                    v-if="draftStatusMessage && !draftNoticeDismissed"
                    class="pointer-events-auto flex items-start gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600 shadow-lg"
                  >
                    <span class="min-w-0 flex-1">{{ draftStatusMessage }}</span>
                    <button
                      type="button"
                      class="-mr-1 -mt-1 rounded-md p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-slate-500"
                      aria-label="Dismiss autosave notification"
                      @click="draftNoticeDismissed = true"
                    >
                      <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M5.22 5.22a.75.75 0 0 1 1.06 0L10 8.94l3.72-3.72a.75.75 0 1 1 1.06 1.06L11.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06L10 11.06l-3.72 3.72a.75.75 0 0 1-1.06-1.06L8.94 10 5.22 6.28a.75.75 0 0 1 0-1.06Z" />
                      </svg>
                    </button>
                  </div>
                </transition>
              </div>

              <!-- Submission Error Message -->
              <transition name="fade">
                <div v-if="showErrorMessage" class="mb-6 p-4 bg-red-50 border-l-4 border-red-500 rounded-r-lg flex items-start">
                  <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                  </div>
                  <div class="ml-3">
                    <p class="text-sm text-red-700 font-medium">
                      {{ errorMessage }}
                    </p>
                  </div>
                  <div class="ml-auto pl-3">
                    <div class="-mx-1.5 -my-1.5">
                      <button @click="showErrorMessage = false" type="button" class="inline-flex bg-red-50 rounded-md p-1.5 text-red-500 hover:bg-red-100 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                        <span class="sr-only">Dismiss</span>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                      </button>
                    </div>
                  </div>
                </div>
              </transition>
              
              <form @submit.prevent="handleSubmit" class="space-y-8">
                <div id="url-section" class="scroll-mt-6">
                  <ProductURLInput
                    :modelValue="form.link"
                    @update:modelValue="handleUrlInputUpdate"
                    @validate-field="handleFieldValidationRequest"
                    :isLoading="isLoading"
                    :isSandboxMode="showAdminSandboxControls && form.sandbox_mode"
                    :loadingProgress="loadingProgress"
                    :showPhaseTimings="isAdmin"
                    :loadingMessage="loadingMessage"
                    :isUrlInvalid="isUrlInvalid"
                    :urlExistsError="urlExistsError"
              :urlMatchesDraft="urlMatchesDraft"
                    :existingProduct="existingProduct"
                    :fieldError="validationErrors.link"
                    :reviewMode="!manualMode"
                    :isUrlChecking="urlCheckPending"
                    :urlCheckFailed="urlCheckFailed"
                    :isUrlUnique="urlCheckedValue === form.link && !!urlCheckedValue && !urlExistsError"
                    @manual="openManualMode"
                    @getStarted="handleUrlFetch"
                    @clear="clearForm"
                  >
                    <template #details>
                      <AutofillStatus
                        v-if="(!manualMode && !fetchingStopped && extractionTimer.timing.started) || (isAdmin && extractionReport.length)"
                        :isLoading="isLoading"
                        :autofillProgress="autofillProgress"
                        :aiFilledCount="aiFilledCount"
                        :aiFieldCount="aiFieldCount"
                        :reviewRemaining="reviewRemaining"
                  :extractionIssues="extractionIssues"
                  :isAdmin="isAdmin"
                  :report="extractionReport"
                  :canStop="submitState !== 'loading'"
                  :reviewFieldsLabel="reviewFieldsLabel"
                        :draftAutosaveState="draftAutosaveState"
                        :displayProgress="displayProgress"
                        :currentAutofillFields="currentAutofillFields"
                        :nextAutofillFields="nextAutofillFields"
                        @regenerate="handleUrlFetch(form.link)"
                  @stop="handleStopFetching"
                      />
                    </template>
                  </ProductURLInput>
                </div>

                <div id="details-section" class="scroll-mt-6">
                  <ProductDetailsForm
                    :modelValue="form"
                    @update:modelValue="handleFormDetailUpdate"
                    @rewrite-description="handleDescriptionRewrite"
                    @regenerate-tagline="handleTaglineRegeneration"
                    @regenerate-description="handleDescriptionRewrite"
                    :allTechStacks="allTechStacks"
                    :curatedSubmission="curatedSubmission"
                    :allCategories="allCategories"
                    :allUseCases="allUseCases"
                    :allPlatforms="allPlatforms"
                    :allBestFor="allBestFor"
                    :allPricing="allPricing"
                    :loadingStates="loadingStates"
                    :extractionErrors="extractionErrors"
                    :validationErrors="validationErrors"
                    :autofillReveal="autofillReveal"
                    :isAdmin="isAdmin"
                    :reviewMode="!manualMode"
                    :imagePreviews="galleryPreviews"
                    :imageUploadError="imageUploadError"
                    :isUploadingImage="isUploadingImage"
                    :isLoading="isLoading"
                    @upload-image="uploadProductImage"
                    :sourceSnippet="sourceSnippet"
                    :logoPreview="logoPreview || form.favicon || ''"
                    :showLogoError="submitAttempted && Boolean(validationErrors.logo)"
                    :regenerationRemaining="regenerationRemaining"
                    :aiModelOptions="aiModelOptions"
                    @open-logo-picker="openLogoPicker"
                  />
                </div>

                <div id="launch-section" class="scroll-mt-6 pt-8">
                  <h2 class="text-xl font-bold text-gray-800 mb-4">Submission</h2>
                  <div
                    class="transition-all duration-300"
                    :class="{ 'autofill-locked-section': autofillReveal.active && !autofillReveal.unlocked.launch }"
                  >
                    <LaunchChecklistForm
                      :curatedSubmission="curatedSubmission"
                      :modelValue="form"
                      @update:modelValue="handleFormDetailUpdate"
                      :logoPreview="logoPreview"
                      :premiumLaunchPriceCents="premiumLaunchPriceCents"
                      :freeLaunchQueueMonths="freeLaunchQueueMonths"
                      :productPublishTime="productPublishTime"
                      :isAdmin="isAdmin"
                      :adminSandboxEnabled="adminSandboxEnabled"
                      :isLoading="isLoading"
                      :submitState="submitState"
                      :validationErrors="validationErrors"
                      :validationSummary="validationSummary"
                      :generalErrorMessage="showErrorMessage ? errorMessage : ''"
                      @focus-field="handleFocusField"
                      @submit="handleSubmit"
                    />
                  </div>
                </div>
              </form>
            </div>
            
          </div>

         </div>
       </transition>

      <LogoPickerModal
        :show="isLogoPickerOpen"
        :currentLogo="logoPreview || form.favicon"
        :logos="logoChoices"
        :favicon="form.favicon || originalFavicon"
        :productName="form.name || 'your product'"
        :isLoading="isSearchingLogos"
        :searchMessage="logoSearchMessage"
        @close="closeLogoPicker"
        @select-logo="applySelectedLogo"
        @upload-logo="uploadLogoFile"
        @refresh-logos="extractLogos"
        @restore-favicon="restoreFaviconLogo"
      />
    </div>
   </div>
 </template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import axios from 'axios';
import AdminSandboxBanner from './AdminSandboxBanner.vue';
import ProductURLInput from './ProductURLInput.vue';
import AutofillStatus from './AutofillStatus.vue';
import ProductDetailsForm from './ProductDetailsForm.vue';
import LaunchChecklistForm from './LaunchChecklistForm.vue';
import LogoPickerModal from './LogoPickerModal.vue';
import { useExtractionTimer } from '../../composables/useExtractionTimer';
import { useProductForm } from '../../composables/useProductForm';

const isSubmissionPage = document.body.dataset.routeName === 'products.create';
const extractionTimer = useExtractionTimer();
onUnmounted(extractionTimer.stop);

const props = defineProps({
  initialProduct: {
    type: Object,
    default: null
  },
  // Removed props that are now fetched via useProductForm
});

const hasSubmissionDetails = (product) => Boolean(product && (
  product.id || product.draft_uuid || product.name || product.tagline || product.description
));
const showForm = ref(hasSubmissionDetails(props.initialProduct));
const manualMode = ref(false);
const submitAttempted = ref(false);
const isLogoPickerOpen = ref(false);
const isSearchingLogos = ref(false);
const logoSearchMessage = ref('');
const discoveredLogos = ref(null);
let urlExistsCheckTimeout = null;
const urlCheckPending = ref(false);
const urlCheckFailed = ref(false);
const urlCheckedValue = ref('');
const aiModelOptions = ref([]);

const {
  form,
  loadingStates,
  extractionErrors,
  urlExistsError,
  existingProduct,
  urlMatchesDraft,
  logoPreview,
  galleryPreviews,
  markManualScreenshotChosen,
  submitProduct,
  missingRequiredInputs,
  requiredInputFields,
  extractionIssues,
  fetchInitialData,
  stopAutofill,
  simulateSandboxAutofill,
  checkUrlExists,
  rewriteProductDescription,
  regenerateProductTagline,
  curatedSubmission,
  allCategories,
  allUseCases,
  allPlatforms,
  allBestFor,
  allPricing,
  allTechStacks,
  premiumLaunchPriceCents,
  freeLaunchQueueMonths,
  productPublishTime,
  isAdmin,
  adminSandboxEnabled,
  canSaveDrafts,
  activeDraftId,
  submissionDrafts,
  draftAutosaveState,
  draftAutosavedAtLabel,
  regenerationRemaining,
  isUrlInvalid,
  initializeFormData,
  isLoading,
  submitState,
  sandboxNotice,
  loadingProgress,
  loadingMessage,
  autofillNextMessage,
  extractionReport,
  startExtractionReport,
  autofillReveal,
  errorMessage,
  showErrorMessage,
  validationErrors,
  validationSummary,
  isRestored,
  draftAutosaveSignature,
  scheduleDraftAutosave,
  cancelDraftAutosave,
  saveFormData,
  touchField,
  validateField,
  resetValidationState,
  focusField,
  markManualLogoChosen,
  resetManualMediaChoices
} = useProductForm(props.initialProduct);

const formHeading = computed(() => {
  const productName = String(form.name || props.initialProduct?.name || '').trim();

  if (form.id || props.initialProduct?.id) {
    return productName ? `Edit ${productName}` : 'Edit Product';
  }

  return 'Submit a Project';
});

const isEditMode = computed(() => Boolean(form.id || props.initialProduct?.id));
const editProductName = computed(() => String(form.name || props.initialProduct?.name || '').trim() || 'Product');
const headingLogoUrl = computed(() => logoPreview.value || form.favicon || props.initialProduct?.logo_url || null);

const showAdminSandboxControls = computed(() => isAdmin.value && adminSandboxEnabled.value && !form.id);
const draftListDismissed = ref(false);
const showDraftList = computed(() => !draftListDismissed.value && !isEditMode.value && submissionDrafts.value.length > 0);
const reviewRemaining = computed(() => missingRequiredInputs.value.length);
const reviewFieldsLabel = computed(() => missingRequiredInputs.value.map((field) => field.label).join(', '));
const reviewProgress = computed(() => Math.round(((requiredInputFields.value.length - reviewRemaining.value) / requiredInputFields.value.length) * 100));
const aiFields = computed(() => [
  form.name,
  form.tagline,
  form.description,
  logoPreview.value,
  galleryPreviews.value[0],
  form.tech_stack?.length,
  form.categories?.length,
]);
const aiFieldCount = computed(() => aiFields.value.length);
const aiFilledCount = computed(() => aiFields.value.filter(Boolean).length);
const autofillProgress = computed(() => Math.max(0, Math.min(100, Math.round(loadingProgress.value || 0))));
const displayProgress = computed(() => isLoading.value ? autofillProgress.value : reviewProgress.value);
const currentAutofillFields = computed(() => loadingMessage.value || 'Preparing auto-fill...');
const nextAutofillFields = computed(() => autofillNextMessage.value);
const sourceSnippet = computed(() => '');
const openManualMode = () => {
  manualMode.value = true;
  showForm.value = true;
};
const handleSubmit = async () => {
  if (isUploadingImage.value) return;
  submitAttempted.value = true;
  await submitProduct();
};
const autofillNoticeDismissed = ref(false);
const draftNoticeDismissed = ref(false);
const draftStatusMessage = computed(() => {
  if (!canSaveDrafts.value || isEditMode.value) {
    return '';
  }

  if (draftAutosaveState.value === 'saving') {
    return 'Saving unfinished submission...';
  }

  if (draftAutosaveState.value === 'error') {
    return 'Autosave failed. Changes remain in this tab.';
  }

  if (draftAutosaveState.value === 'saved' && draftAutosavedAtLabel.value) {
    return `Saved as unfinished submission ${draftAutosavedAtLabel.value}.`;
  }

  if (activeDraftId.value) {
    return 'This unfinished submission autosaves while you edit.';
  }

  return '';
});

// When editing an existing product, show the form once data is loaded
watch(isRestored, (val) => {
  if (val && form.link && (hasSubmissionDetails(form) || activeDraftId.value)) {
    showForm.value = true;
  }
});

watch(
  () => autofillReveal.showFormReady,
  (isReady) => {
    if (isReady && form.link) {
      showForm.value = true;
    }
  }
);

// Store the original fetched favicon so users can restore it after removing
const originalFavicon = ref(null);
watch(() => form.favicon, (newVal) => {
  if (newVal && !originalFavicon.value) {
    originalFavicon.value = newVal;
  }
});

watch(() => form.link, (newVal) => {
  // Reset original favicon when URL changes
  if (!newVal) originalFavicon.value = null;
  scheduleUrlCheck(newVal);
}, { flush: 'sync', immediate: true });

watch(showAdminSandboxControls, (isVisible) => {
  if (!isVisible && form.sandbox_mode) {
    form.sandbox_mode = false;
  }
}, { immediate: true });

watch(draftAutosaveSignature, () => {
  saveFormData();
  scheduleDraftAutosave();
});

// Navigation Steps
const steps = [
  { id: 'url-section', name: 'Start' },
  { id: 'details-section', name: 'Details' },
  { id: 'launch-section', name: 'Launch' },
];

const activeSection = ref('url-section');

const scrollToSection = (id) => {
  const element = document.getElementById(id);
  if (element) {
    element.scrollIntoView({ behavior: 'smooth', block: 'start' });
    activeSection.value = id;
  }
};

// Intersection Observer for scroll spying
let observer = null;
onMounted(async () => {
  observer = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        activeSection.value = entry.target.id;
      }
    });
  }, { threshold: 0.5 });

  steps.forEach((step) => {
    const el = document.getElementById(step.id);
    if (el) observer.observe(el);
  });
  
  initializeFormData();
  if (isAdmin.value) {
    try {
      const { data } = await axios.get('/api/ai-model-options');
      aiModelOptions.value = Array.isArray(data?.models) ? data.models : [];
    } catch (error) {
      console.error('Failed to load AI model options:', error);
    }
  }
});

onUnmounted(() => {
  if (urlExistsCheckTimeout) {
    clearTimeout(urlExistsCheckTimeout);
  }
  if (observer) observer.disconnect();
  cancelDraftAutosave();
});

// Handle URL Fetch Action (formerly "Get Started")
let autofillController = null;
const fetchingStopped = ref(false);
const handleStopFetching = () => {
  autofillController?.abort();
  stopAutofill();
  extractionTimer.stop();
  urlCheckPending.value = false;
  fetchingStopped.value = true;
  manualMode.value = false;
  showForm.value = true;
};
onUnmounted(() => autofillController?.abort());

const handleUrlFetch = async (url) => {
  if (autofillController || isLoading.value || extractionTimer.timing.running) {
    return;
  }

  const controller = new AbortController();
  autofillController = controller;
  fetchingStopped.value = false;
  draftListDismissed.value = true;
  startExtractionReport();
  extractionTimer.start();
  try {
    resetManualMediaChoices();

    if (showAdminSandboxControls.value && form.sandbox_mode) {
      await simulateSandboxAutofill(controller.signal);
      if (controller.signal.aborted) return;
      showForm.value = true;
      return;
    }

    form.link = url;
    isLoading.value = true;
    loadingProgress.value = 3;
    loadingMessage.value = 'Checking website URL...';

    const checkStarted = performance.now();
    const duplicateCheck = await checkUrlExists(url, controller.signal);
    if (controller.signal.aborted) return;
    if (isAdmin.value) extractionTimer.record('client', { url_check: (performance.now() - checkStarted) / 1000 });
    if (duplicateCheck?.checkFailed) {
      if (isAdmin.value) extractionReport.value.push({ time: new Date().toISOString(), stage: 'URL check', level: 'error', message: 'URL validation failed. Extraction was not started.' });
      urlCheckPending.value = false;
      urlCheckFailed.value = true;
      isLoading.value = false;
      loadingProgress.value = 0;
      loadingMessage.value = '';
      return;
    }
    urlCheckPending.value = false;
    urlCheckFailed.value = false;
    if (urlExistsError.value) {
      if (isAdmin.value) extractionReport.value.push({ time: new Date().toISOString(), stage: 'URL check', level: 'warning', message: 'Product URL already exists. Extraction was not started.' });
      isLoading.value = false;
      loadingProgress.value = 0;
      loadingMessage.value = '';
      return;
    }

    await fetchInitialData(url, controller.signal);
    if (controller.signal.aborted) return;
    if (showErrorMessage.value) {
      manualMode.value = true;
    }
    showForm.value = true;
  } catch (error) {
    if (!controller.signal.aborted) throw error;
  } finally {
    await nextTick();
    if (autofillController === controller) {
      autofillController = null;
      extractionTimer.stop();
    }
  }
};

const handleUrlInputUpdate = (val) => {
  console.log('[FormWizard] update:modelValue:', val);
  form.link = val;
  touchField('link');
  validateField('link');
};

function scheduleUrlCheck(val) {
  urlCheckedValue.value = '';
  urlCheckPending.value = Boolean(String(val || '').trim()) && !isUrlInvalid.value;
  urlCheckFailed.value = false;
  if (urlExistsCheckTimeout) clearTimeout(urlExistsCheckTimeout);

  if (!urlCheckPending.value) {
    checkUrlExists(val || '');
    return;
  }

  urlExistsCheckTimeout = setTimeout(async () => {
    const result = await checkUrlExists(val);
    if (form.link === val) {
      urlCheckPending.value = false;
      urlCheckFailed.value = Boolean(result?.checkFailed);
      if (result && !result.checkFailed && !result.exists) urlCheckedValue.value = val;
    }
  }, 300);
}

const clearForm = () => {
    draftListDismissed.value = false;
    form.link = '';
    urlCheckPending.value = false;
    urlCheckFailed.value = false;
    checkUrlExists('');
    resetManualMediaChoices();
    resetValidationState();
    // Reset other fields if needed, but keeping it simple for now as per previous logic
};

const handleFormDetailUpdate = (updatedForm) => {
  const changedKeys = Object.keys(updatedForm).filter((key) => JSON.stringify(form[key]) !== JSON.stringify(updatedForm[key]));

  // We must mutate the reactive form object, not replace it
  Object.assign(form, updatedForm);

  const fieldsToValidate = new Set();
  const fieldMap = {
    link: ['link'],
    name: ['name'],
    tagline: ['tagline'],
    description: ['description'],
    categories: ['categories'],
    categories_custom: ['categories'],
    useCases: ['useCases'],
    useCases_custom: ['useCases'],
    pricing: ['pricing'],
    pricing_page_url: ['pricing_page_url'],
    maker_links: ['maker_links'],
    badge_opt_in: ['badge_placement_url', 'badge_verified', 'badge_week_start'],
    badge_placement_url: ['badge_placement_url', 'badge_verified'],
    badge_verified: ['badge_verified', 'badge_week_start'],
    badge_week_start: ['badge_week_start'],
  };

  changedKeys.forEach((key) => {
    const mappedFields = fieldMap[key] || [];
    mappedFields.forEach((fieldKey) => {
      touchField(fieldKey);
      fieldsToValidate.add(fieldKey);
    });
  });

  fieldsToValidate.forEach((fieldKey) => validateField(fieldKey));
};

const handleFieldValidationRequest = (fieldKey) => {
  touchField(fieldKey);
  validateField(fieldKey);
};

const handleFocusField = (fieldKey) => {
  focusField(fieldKey);
};

const handleDescriptionRewrite = async (provider = null) => {
  if (loadingStates.description || isLoading.value) {
    return;
  }

  await rewriteProductDescription(null, provider);
};

const handleTaglineRegeneration = async (provider = null) => {
  if (loadingStates.tagline || isLoading.value) {
    return;
  }

  await regenerateProductTagline(null, provider);
};

const logoChoices = computed(() => {
  const extra = discoveredLogos.value?.url === form.link ? discoveredLogos.value.logos : [];
  return [...new Set([...(form.logos || []), ...extra])];
});

const extractLogos = async () => {
  const url = form.link;
  if (isSearchingLogos.value) return;

  if (!url?.trim()) {
    logoSearchMessage.value = 'Enter the product website to search for logos.';
    return;
  }

  isSearchingLogos.value = true;
  logoSearchMessage.value = '';
  try {
    const { data } = await axios.post('/api/discover-logos', { url }, { timeout: 90000 });
    if (form.link !== url) return;

    const candidates = (data.logos || []).filter(logo => typeof logo === 'string' && logo.trim());
    const previous = discoveredLogos.value?.url === url ? discoveredLogos.value.logos : [];
    discoveredLogos.value = { url, logos: [...new Set([...previous, ...candidates])] };
    if (candidates.length === 0) logoSearchMessage.value = 'No logos found on the product website.';
  } catch {
    if (form.link === url) logoSearchMessage.value = 'Logo search failed. Try again.';
  } finally {
    isSearchingLogos.value = false;
  }
};

const openLogoPicker = async () => {
  isLogoPickerOpen.value = true;
  logoSearchMessage.value = '';

  if (!loadingStates.logos && form.link && logoChoices.value.length === 0) {
    await extractLogos();
  }
};

const closeLogoPicker = () => {
  isLogoPickerOpen.value = false;
};

const applySelectedLogo = (logoUrl) => {
  markManualLogoChosen();
  form.logo = logoUrl;
  logoPreview.value = logoUrl;
  touchField('logo');
  validateField('logo');
  isLogoPickerOpen.value = false;
};

const imageUploadError = ref('');
const isUploadingImage = ref(false);
const uploadProductImage = async ({ index, file }) => {
  if (!file || ![0, 1].includes(index) || isUploadingImage.value || isLoading.value) return;
  imageUploadError.value = '';
  if (!['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'].includes(file.type) || file.size > 20 * 1024 * 1024) {
    imageUploadError.value = 'Choose a supported image smaller than 20 MB.';
    return;
  }
  isUploadingImage.value = true;
  try {
    const preview = await new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(reader.result);
      reader.onerror = () => reject(new Error('Unable to read image.'));
      reader.readAsDataURL(file);
    });
    await new Promise((resolve, reject) => {
      const image = new Image();
      image.onload = resolve;
      image.onerror = reject;
      image.src = preview;
    });
    form.gallery[index] = file;
    galleryPreviews.value[index] = preview;
    if (index === 0) markManualScreenshotChosen();
  } catch {
    imageUploadError.value = 'Unable to read this image. Choose another file.';
  } finally {
    isUploadingImage.value = false;
  }
};

const uploadLogoFile = (file) => {
  markManualLogoChosen();
  form.logo = file;
  touchField('logo');
  validateField('logo');

  const reader = new FileReader();
  reader.onload = (event) => {
    logoPreview.value = event.target.result;
    isLogoPickerOpen.value = false;
  };
  reader.readAsDataURL(file);
};

const restoreFaviconLogo = () => {
  markManualLogoChosen(false);
  const restoredLogo = form.favicon || originalFavicon.value;
  if (!restoredLogo) {
    return;
  }

  form.logo = null;
  form.favicon = restoredLogo;
  logoPreview.value = restoredLogo;
  touchField('logo');
  validateField('logo');
  isLogoPickerOpen.value = false;
};

// Calculate Overall Progress (Simplified for demo)
const overallProgress = computed(() => {
  let filled = 0;
  let total = 0;

  // Basic required fields check (simplified)
  if (form.link) filled++; total++;
  if (form.name) filled++; total++;
  if (form.tagline) filled++; total++;
  if (form.description) filled++; total++;
  if (form.logo || logoPreview.value) filled++; total++;
  
  return (filled / total) * 100;
});

</script>

<style scoped>
.draft-list-fade-enter-active,
.draft-list-fade-leave-active {
  transition: opacity 250ms ease;
}
.draft-list-fade-enter-from,
.draft-list-fade-leave-to {
  opacity: 0;
}
.draft-list-fade-leave-active {
  pointer-events: none;
}
@media (prefers-reduced-motion: reduce) {
  .draft-list-fade-enter-active,
  .draft-list-fade-leave-active {
    transition: none;
  }
}

/* Add any specific overrides here if needed */
.autofill-locked-section {
  filter: blur(1.5px);
  opacity: 0.58;
  pointer-events: none;
  user-select: none;
}

</style>
