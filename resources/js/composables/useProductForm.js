import { reactive, computed, ref, toRefs } from 'vue';
import { productFormService, createProductFormState, getLaunchCalendar, getDefaultFreeScheduleDate, getDefaultPaidScheduleDate } from '../services/productFormService';
import axios from 'axios';
import { useExtractionTimer } from './useExtractionTimer';

// Create a global state for the product form
const globalFormState = createProductFormState();
const curatedSubmission = ref(false);
const urlMatchesDraft = ref(false);
const autofillNextMessage = ref('');
const extractionReport = ref([]);
const reportSeen = new Set();

// Create shared reactive objects to ensure consistency across all components
const sharedForm = reactive({ ...globalFormState.form });
const sharedLoadingStates = reactive({ ...globalFormState.loadingStates });

let loadingAnimationFrameId = null;
let draftAutosaveTimerId = null;
let draftAutosaveInFlight = false;

const IMAGE_COMPRESSION_EXCLUDED_TYPES = ['image/svg+xml', 'image/gif'];

const changeFileExtension = (fileName, extension) => {
  const baseName = String(fileName || 'upload').replace(/\.[^/.]+$/, '');
  return `${baseName}.${extension}`;
};

const extensionFromMimeType = (mimeType) => {
  switch (mimeType) {
    case 'image/jpeg':
      return 'jpg';
    case 'image/png':
      return 'png';
    case 'image/webp':
      return 'webp';
    case 'image/avif':
      return 'avif';
    case 'image/gif':
      return 'gif';
    case 'image/svg+xml':
      return 'svg';
    default:
      return 'img';
  }
};

const decodeBase64ToBytes = (base64Value) => {
  const normalized = String(base64Value || '').replace(/\s/g, '');
  const binary = window.atob(normalized);
  const bytes = new Uint8Array(binary.length);

  for (let index = 0; index < binary.length; index += 1) {
    bytes[index] = binary.charCodeAt(index);
  }

  return bytes;
};

const minifySvgMarkup = (svgMarkup) => String(svgMarkup || '')
  .replace(/<!--[\s\S]*?-->/g, '')
  .replace(/>\s+</g, '><')
  .replace(/\s{2,}/g, ' ')
  .trim();

const fileFromDataUrl = (dataUrl, baseName = 'image') => {
  const match = /^data:([^;,]+)?(;base64)?,(.*)$/s.exec(String(dataUrl || ''));

  if (!match) {
    return null;
  }

  const mimeType = match[1] || 'application/octet-stream';
  const isBase64 = Boolean(match[2]);
  const rawPayload = match[3] || '';
  const extension = extensionFromMimeType(mimeType);

  if (mimeType === 'image/svg+xml') {
    const svgMarkup = isBase64
      ? new TextDecoder().decode(decodeBase64ToBytes(rawPayload))
      : decodeURIComponent(rawPayload);
    const optimizedSvg = minifySvgMarkup(svgMarkup);

    return new File([optimizedSvg], changeFileExtension(baseName, extension), {
      type: mimeType,
      lastModified: Date.now(),
    });
  }

  const bytes = isBase64
    ? decodeBase64ToBytes(rawPayload)
    : new TextEncoder().encode(decodeURIComponent(rawPayload));

  return new File([bytes], changeFileExtension(baseName, extension), {
    type: mimeType,
    lastModified: Date.now(),
  });
};

const loadImageFromFile = (file) => new Promise((resolve, reject) => {
  const reader = new FileReader();

  reader.onload = () => {
    const image = new Image();
    image.onload = () => resolve(image);
    image.onerror = () => reject(new Error('Unable to load image.'));
    image.src = reader.result;
  };

  reader.onerror = () => reject(new Error('Unable to read file.'));
  reader.readAsDataURL(file);
});

const canvasToBlob = (canvas, type, quality) => new Promise((resolve, reject) => {
  canvas.toBlob((blob) => {
    if (!blob) {
      reject(new Error('Unable to encode image.'));
      return;
    }

    resolve(blob);
  }, type, quality);
});

const optimizeImageFile = async (file, options = {}) => {
  if (!(file instanceof File) || !file.type.startsWith('image/')) {
    return file;
  }

  if (IMAGE_COMPRESSION_EXCLUDED_TYPES.includes(file.type)) {
    return file;
  }

  const {
    maxWidth = 1600,
    maxHeight = 1600,
    maxBytes = 1.5 * 1024 * 1024,
    preferredType = 'image/webp',
    fallbackType = 'image/jpeg',
  } = options;

  if (file.size <= maxBytes) {
    return file;
  }

  const image = await loadImageFromFile(file);
  const widthRatio = maxWidth / image.width;
  const heightRatio = maxHeight / image.height;
  const scale = Math.min(1, widthRatio, heightRatio);
  const targetWidth = Math.max(1, Math.round(image.width * scale));
  const targetHeight = Math.max(1, Math.round(image.height * scale));

  const canvas = document.createElement('canvas');
  canvas.width = targetWidth;
  canvas.height = targetHeight;

  const context = canvas.getContext('2d');
  if (!context) {
    return file;
  }

  context.drawImage(image, 0, 0, targetWidth, targetHeight);

  const outputType = preferredType;
  let bestBlob = await canvasToBlob(canvas, outputType, 0.86).catch(() => null);

  if (!bestBlob) {
    bestBlob = await canvasToBlob(canvas, fallbackType, 0.82).catch(() => null);
  }

  if (!bestBlob) {
    return file;
  }

  if (bestBlob.size > maxBytes) {
    const qualitySteps = [0.78, 0.7, 0.62, 0.54];

    for (const quality of qualitySteps) {
      const candidate = await canvasToBlob(canvas, bestBlob.type || outputType, quality).catch(() => null);
      if (candidate) {
        bestBlob = candidate;
      }
      if (bestBlob.size <= maxBytes) {
        break;
      }
    }
  }

  if (bestBlob.size >= file.size) {
    return file;
  }

  const extension = (bestBlob.type || outputType) === 'image/webp' ? 'webp' : 'jpg';
  return new File([bestBlob], changeFileExtension(file.name, extension), {
    type: bestBlob.type || outputType,
    lastModified: Date.now(),
  });
};

const prepareImageSubmissionAsset = async (source, baseName, optimizationOptions) => {
  if (source instanceof File) {
    return optimizeImageFile(source, optimizationOptions);
  }

  if (typeof source === 'string' && source.startsWith('data:image')) {
    const generatedFile = fileFromDataUrl(source, baseName);
    if (!(generatedFile instanceof File)) {
      return null;
    }

    return optimizeImageFile(generatedFile, optimizationOptions);
  }

  return null;
};

const sortDraftSummaries = (drafts = []) => [...drafts].sort((left, right) => {
  const leftTime = left?.updated_at ? new Date(left.updated_at).getTime() : 0;
  const rightTime = right?.updated_at ? new Date(right.updated_at).getTime() : 0;

  return rightTime - leftTime;
});

const normalizeDraftSummary = (draft = {}) => ({
  uuid: draft.uuid || null,
  title: draft.title || 'Untitled unfinished submission',
  link: draft.link || '',
  resume_url: draft.resume_url || '#',
  updated_at: draft.updated_at || null,
  updated_at_label: draft.updated_at_label || '',
  regeneration_counts: draft.regeneration_counts || {},
});

export function useProductForm() {
  const isAdmin = globalFormState.isAdmin;
  const adminSandboxEnabled = globalFormState.adminSandboxEnabled;
  const canSaveDrafts = globalFormState.canSaveDrafts;
  const draftAutosaveUrl = globalFormState.draftAutosaveUrl;
  const activeDraftId = globalFormState.activeDraftId;
  const submissionDrafts = globalFormState.submissionDrafts;
  const draftAutosaveState = globalFormState.draftAutosaveState;
  const draftAutosavedAtLabel = globalFormState.draftAutosavedAtLabel;
  const regenerationRemaining = globalFormState.regenerationRemaining;
  const submissionBgUrl = globalFormState.submissionBgUrl;
  const freeLaunchQueueMonths = globalFormState.freeLaunchQueueMonths;
  const productPublishTime = globalFormState.productPublishTime;
  const extractionErrors = globalFormState.extractionErrors;
  const form = sharedForm;
  const loadingStates = sharedLoadingStates;
  const sidebarSteps = [...globalFormState.sidebarSteps];
  const autofillReveal = globalFormState.autofillReveal;

  const syncAdminDirectSubmissionState = () => {
    if (!globalFormState.isAdmin.value || form.id) {
      return;
    }

    form.submissionOption = 'free';
    form.submission_type = 'free';
    form.badge_opt_in = false;
    form.badge_verified = false;
    form.badge_placement_url = '';
    form.badge_week_start = '';
  };

  // Create local refs for form-specific error messages to avoid conflicts
  const errorMessage = ref('');
  const showErrorMessage = ref(false);
  const submitAttempted = ref(false);
  const validationErrors = reactive({
    link: '',
    name: '',
    tagline: '',
    description: '',
    categories: '',
    useCases: '',
    pricing: '',
    logo: '',
    pricing_page_url: '',
    maker_links: '',
    badge_placement_url: '',
    badge_verified: '',
    badge_week_start: '',
    paid_schedule_date: '',
  });
  const touchedFields = reactive({
    link: false,
    name: false,
    tagline: false,
    description: false,
    categories: false,
    useCases: false,
    pricing: false,
    logo: false,
    pricing_page_url: false,
    maker_links: false,
    badge_placement_url: false,
    badge_verified: false,
    badge_week_start: false,
    paid_schedule_date: false,
  });
  const validationFieldOrder = [
    'link',
    'name',
    'tagline',
    'description',
    'categories',
    'useCases',
    'pricing',
    'logo',
    'pricing_page_url',
    'maker_links',
    'badge_placement_url',
    'badge_verified',
    'badge_week_start',
    'paid_schedule_date',
  ];
  const validationFieldMeta = {
    link: {
      label: 'Website URL',
      anchorId: 'field-link',
      focusSelector: '#product-url',
    },
    name: {
      label: 'Project Name',
      anchorId: 'field-name',
      focusSelector: '#name',
    },
    tagline: {
      label: 'Tagline',
      anchorId: 'field-tagline',
      focusSelector: '#tagline',
    },
    description: {
      label: 'Description',
      anchorId: 'field-description',
      focusSelector: '.prose-editor-wrapper [contenteditable=\"true\"]',
    },
    categories: {
      label: 'Categories',
      anchorId: 'field-categories',
    },
    useCases: {
      label: 'Use Cases',
      anchorId: 'field-use-cases',
    },
    pricing: {
      label: 'Pricing',
      anchorId: 'field-pricing',
    },
    logo: {
      label: 'Logo',
      anchorId: 'field-logo',
      focusSelector: '#field-logo button',
    },
    pricing_page_url: {
      label: 'Pricing Page URL',
      anchorId: 'field-pricing-page-url',
      focusSelector: '#pricing_page_url',
    },
    maker_links: {
      label: 'Other Profile / Store Links',
      anchorId: 'field-maker-links',
      focusSelector: '#field-maker-links input',
    },
    badge_placement_url: {
      label: 'Badge Page URL',
      anchorId: 'field-badge-placement-url',
      focusSelector: '#badge-placement-url',
    },
    badge_verified: {
      label: 'Badge Verification',
      anchorId: 'field-badge-verified',
      focusSelector: '#badge-verify-button',
    },
    badge_week_start: {
      label: 'Launch Week',
      anchorId: 'field-badge-week-start',
      focusSelector: '#badge-week-start',
    },
    paid_schedule_date: {
      label: 'Schedule Date',
      anchorId: 'field-paid-schedule-date',
      focusSelector: '#paid-schedule-date',
    },
  };

  // Computed properties
  const isUrlInvalid = computed(() => {
    return productFormService.isUrlInvalid(form.link);
  });
  const validationSummary = computed(() => validationFieldOrder
    .filter((fieldKey) => validationErrors[fieldKey])
    .map((fieldKey) => ({
      field: fieldKey,
      message: validationErrors[fieldKey],
      ...validationFieldMeta[fieldKey],
    })));

  const isDescriptionBlank = (value) => {
    const normalized = String(value || '')
      .replace(/<br\s*\/?>/gi, ' ')
      .replace(/<\/p>/gi, ' ')
      .replace(/<[^>]+>/g, '')
      .replace(/&nbsp;/gi, ' ')
      .trim();

    return normalized === '';
  };

  const isOptionalUrlInvalid = (value) => {
    if (!value || String(value).trim() === '') {
      return false;
    }

    return productFormService.isUrlInvalid(String(value).trim());
  };

  const resetValidationState = () => {
    submitAttempted.value = false;
    Object.keys(validationErrors).forEach((fieldKey) => {
      validationErrors[fieldKey] = '';
    });
    Object.keys(touchedFields).forEach((fieldKey) => {
      touchedFields[fieldKey] = false;
    });
  };

  const touchField = (fieldKeys) => {
    const keys = Array.isArray(fieldKeys) ? fieldKeys : [fieldKeys];
    keys.forEach((fieldKey) => {
      if (Object.prototype.hasOwnProperty.call(touchedFields, fieldKey)) {
        touchedFields[fieldKey] = true;
      }
    });
    showErrorMessage.value = false;
    errorMessage.value = '';
  };

  const getFieldValidationMessage = (fieldKey) => {
    const validCategories = (form.categories || []).filter((id) => id !== null && id !== undefined && id !== '');
    const customCategories = (form.categories_custom || []).filter((category) => category && category.name && category.name.trim() !== '');
    const validUseCases = (form.useCases || []).filter((id) => id !== null && id !== undefined && id !== '');
    const customUseCases = (form.useCases_custom || []).filter((useCase) => useCase && useCase.name && useCase.name.trim() !== '');
    const actualPricingCategories = (form.pricing || []).filter((id) => id !== null && id !== undefined && id !== '' && !isNaN(id));
    const hasLogo = !!globalFormState.logoPreview.value || !!form.logo || (form.logos && form.logos.length > 0);
    const makerLinks = (form.maker_links || []).filter((link) => String(link || '').trim() !== '');

    switch (fieldKey) {
      case 'link':
        if (!String(form.link || '').trim()) {
          return 'Product URL is required';
        }
        if (productFormService.isUrlInvalid(form.link)) {
          return 'Enter a valid product URL';
        }
        if (globalFormState.urlExistsError.value && globalFormState.existingProduct.value?.name) {
          return `This URL already exists as "${globalFormState.existingProduct.value.name}" and you cannot add the same product twice`;
        }
        return '';
      case 'name':
        return String(form.name || '').trim() ? '' : 'Product name is required';
      case 'tagline':
        return String(form.tagline || '').trim() ? '' : 'Tagline is required';
      case 'description':
        return isDescriptionBlank(form.description) ? 'Description is required' : '';
      case 'categories':
        return (validCategories.length === 0 && customCategories.length === 0)
          ? 'At least one category is required'
          : '';
      case 'useCases':
        return ((!curatedSubmission.value || globalFormState.allUseCases.value.length > 0) && validUseCases.length === 0 && customUseCases.length === 0)
          ? 'At least one use case is required'
          : '';
      case 'pricing':
        return !curatedSubmission.value && actualPricingCategories.length === 0 ? 'At least one pricing model is required' : '';
      case 'logo':
        return hasLogo ? '' : 'A logo is required';
      case 'pricing_page_url':
        return isOptionalUrlInvalid(form.pricing_page_url)
          ? 'Enter a valid pricing page URL'
          : '';
      case 'maker_links':
        return makerLinks.some((link) => isOptionalUrlInvalid(link))
          ? 'Each extra link must be a valid URL'
          : '';
      case 'badge_placement_url':
        if (!form.badge_opt_in) {
          return '';
        }
        if (!String(form.badge_placement_url || '').trim()) {
          return 'Add the page URL where your badge is placed';
        }
        return isOptionalUrlInvalid(form.badge_placement_url)
          ? 'Enter a valid badge page URL'
          : '';
      case 'badge_verified':
        if (!form.badge_opt_in) {
          return '';
        }
        return form.badge_verified ? '' : 'Verify your badge before skipping the queue';
      case 'badge_week_start':
        if (!form.badge_opt_in || !form.badge_verified) {
          return '';
        }
        return String(form.badge_week_start || '').trim() ? '' : 'Choose your launch date after verification';
      case 'paid_schedule_date':
        if (form.submission_type !== 'paid') {
          return '';
        }

        if (!String(form.paid_schedule_date || '').trim()) {
          return 'Choose a schedule date for the premium launch';
        }

        {
          const selectedDate = new Date(`${form.paid_schedule_date}T00:00:00`);
          const minDate = new Date(`${getDefaultPaidScheduleDate()}T00:00:00`);

          const { today } = getLaunchCalendar();
          const maxDate = today ? new Date(`${today}T00:00:00`) : new Date();
          maxDate.setDate(maxDate.getDate() + 60);
          maxDate.setHours(0, 0, 0, 0);

          if (Number.isNaN(selectedDate.getTime())) {
            return 'Choose a valid schedule date';
          }

          if (selectedDate < minDate) {
            return 'Premium launch starts from next Monday';
          }

          if (selectedDate > maxDate) {
            return 'Premium launch date must be within 60 days';
          }
        }

        return '';
      default:
        return '';
    }
  };

  const requiredInputFields = computed(() => [
    'link', 'name', 'tagline', 'description', 'categories', 'logo',
    ...(!curatedSubmission.value || globalFormState.allUseCases.value.length ? ['useCases'] : []),
    ...(curatedSubmission.value ? [] : ['pricing']),
    ...(form.badge_opt_in ? ['badge_placement_url', 'badge_verified'] : []),
    ...(form.badge_opt_in && form.badge_verified ? ['badge_week_start'] : []),
    ...(form.submission_type === 'paid' ? ['paid_schedule_date'] : []),
  ]);
  const missingRequiredInputs = computed(() => requiredInputFields.value
    .filter((field) => getFieldValidationMessage(field))
    .map((field) => ({ field, label: validationFieldMeta[field]?.label || field, message: getFieldValidationMessage(field) })));
  const extractionIssues = computed(() => Object.entries(extractionErrors)
    .filter(([field, message]) => String(message || '').trim()
      && (!curatedSubmission.value || !['pricing', 'bestFor'].includes(field)))
    .map(([field, message]) => ({ field, label: validationFieldMeta[field]?.label || ({ logos: 'Logo options', bestFor: 'Audience tags' }[field]) || field, message })));

  const validateField = (fieldKey, options = {}) => {
    if (!Object.prototype.hasOwnProperty.call(validationErrors, fieldKey)) {
      return true;
    }

    const message = getFieldValidationMessage(fieldKey);
    const shouldShow = options.force === true
      || submitAttempted.value
      || touchedFields[fieldKey]
      || !!validationErrors[fieldKey];

    validationErrors[fieldKey] = shouldShow ? message : '';
    return message === '';
  };

  const validateFields = (fieldKeys, options = {}) => fieldKeys
    .map((fieldKey) => validateField(fieldKey, options))
    .every(Boolean);

  const normalizeServerValidationField = (fieldKey) => {
    const normalized = String(fieldKey || '')
      .replace(/\.\d+\./g, '.')
      .replace(/\.\d+$/g, '');

    if (normalized === 'link') return 'link';
    if (normalized === 'name') return 'name';
    if (normalized === 'tagline' || normalized === 'product_page_tagline') return 'tagline';
    if (normalized === 'description') return 'description';
    if (normalized === 'categories' || normalized.startsWith('custom_categories')) return 'categories';
    if (normalized === 'logo' || normalized === 'logo_url') return 'logo';
    if (normalized === 'pricing_page_url') return 'pricing_page_url';
    if (normalized.startsWith('maker_links')) return 'maker_links';
    if (normalized === 'badge_placement_url') return 'badge_placement_url';
    if (normalized === 'badge_week_start') return 'badge_week_start';
    if (normalized === 'paid_schedule_date') return 'paid_schedule_date';

    return null;
  };

  const applyServerValidationErrors = (errors = {}) => {
    Object.keys(validationErrors).forEach((fieldKey) => {
      validationErrors[fieldKey] = '';
    });

    let appliedAny = false;

    Object.entries(errors).forEach(([serverField, messages]) => {
      const normalizedField = normalizeServerValidationField(serverField);
      if (!normalizedField || !Array.isArray(messages) || messages.length === 0) {
        return;
      }

      touchedFields[normalizedField] = true;
      validationErrors[normalizedField] = messages[0];
      appliedAny = true;
    });

    return appliedAny;
  };

  const focusField = (fieldKey) => {
    const meta = validationFieldMeta[fieldKey];
    if (!meta) {
      return;
    }

    const anchorElement = document.getElementById(meta.anchorId);
    if (anchorElement) {
      const details = anchorElement.closest('details');
      if (details) details.open = true;
      anchorElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    window.setTimeout(() => {
      const focusTarget = meta.focusSelector ? document.querySelector(meta.focusSelector) : null;
      const fallbackTarget = anchorElement?.querySelector('input, textarea, select, button, [contenteditable="true"]');
      const target = focusTarget || fallbackTarget;

      if (target && typeof target.focus === 'function') {
        target.focus({ preventScroll: true });
      }
    }, 150);
  };

  const markManualLogoChosen = (chosen = true) => {
    globalFormState.manualLogoChosen.value = chosen;
  };

  const markManualScreenshotChosen = (chosen = true) => {
    globalFormState.manualScreenshotChosen.value = chosen;
  };

  const resetManualMediaChoices = () => {
    globalFormState.manualLogoChosen.value = false;
    globalFormState.manualScreenshotChosen.value = false;
  };

  const replaceDraftQueryParam = (draftUuid) => {
    if (typeof window === 'undefined') {
      return;
    }

    const url = new URL(window.location.href);

    if (draftUuid) {
      url.searchParams.set('draft', draftUuid);
    } else {
      url.searchParams.delete('draft');
    }

    window.history.replaceState({}, '', url.toString());
  };

  const upsertSubmissionDraftSummary = (draftSummary) => {
    const normalized = normalizeDraftSummary(draftSummary);

    submissionDrafts.value = sortDraftSummaries([
      normalized,
      ...submissionDrafts.value.filter((draft) => draft.uuid !== normalized.uuid),
    ]);
  };

  const syncRegenerationCounts = (draftSummary) => {
    const counts = draftSummary?.regeneration_counts || {};
    ['tagline', 'description'].forEach((field) => {
      regenerationRemaining[field] = Math.max(0, 3 - Number(counts[field] || 0));
    });
  };

  const loadDraftContextFromElement = (element) => {
    if (!element) {
      return;
    }

    canSaveDrafts.value = element.getAttribute('data-can-save-drafts') === 'true';
    draftAutosaveUrl.value = element.getAttribute('data-draft-autosave-url') || '';
    activeDraftId.value = element.getAttribute('data-active-draft-id') || null;

    try {
      submissionDrafts.value = sortDraftSummaries(
        JSON.parse(element.getAttribute('data-submission-drafts') || '[]').map(normalizeDraftSummary)
      );
      syncRegenerationCounts(submissionDrafts.value.find((draft) => draft.uuid === activeDraftId.value));
    } catch (error) {
      console.error('Failed to parse unfinished submissions.', error);
      submissionDrafts.value = [];
    }
  };

  const buildDraftPayload = () => ({
    draft_uuid: activeDraftId.value || null,
    link: form.link || '',
    additional_resources: form.additional_resources || '',
    name: form.name || '',
    slug: form.slug || '',
    tagline: form.tagline || '',
    tagline_detailed: form.tagline_detailed || '',
    description: form.description || '',
    categories: Array.isArray(form.categories) ? [...form.categories] : [],
    categories_custom: Array.isArray(form.categories_custom) ? [...form.categories_custom] : [],
    useCases: Array.isArray(form.useCases) ? [...form.useCases] : [],
    useCases_custom: Array.isArray(form.useCases_custom) ? [...form.useCases_custom] : [],
    platforms: Array.isArray(form.platforms) ? [...form.platforms] : [],
    platforms_custom: Array.isArray(form.platforms_custom) ? [...form.platforms_custom] : [],
    bestFor: Array.isArray(form.bestFor) ? [...form.bestFor] : [],
    bestFor_custom: Array.isArray(form.bestFor_custom) ? [...form.bestFor_custom] : [],
    pricing: Array.isArray(form.pricing) ? [...form.pricing] : [],
    pricing_page_url: form.pricing_page_url || '',
    hosting_provider: form.hosting_provider || '',
    hosting_details: form.hosting_details || null,
    domain_registrar: form.domain_registrar || '',
    tech_stack: Array.isArray(form.tech_stack) ? [...form.tech_stack] : [],
    tech_stack_custom: Array.isArray(form.tech_stack_custom) ? [...form.tech_stack_custom] : [],
    favicon: form.favicon || '',
    logo: typeof form.logo === 'string' ? form.logo : null,
    gallery: Array.isArray(form.gallery)
      ? form.gallery.map((item) => (typeof item === 'string' ? item : null))
      : [null, null],
    video_url: form.video_url || '',
    logos: Array.isArray(form.logos)
      ? form.logos.filter((item) => typeof item === 'string' && item !== '')
      : [],
    maker_links: Array.isArray(form.maker_links) ? [...form.maker_links] : [],
    sell_product: Boolean(form.sell_product),
    asking_price: form.asking_price,
    x_account: form.x_account || '',
    submissionOption: form.submissionOption || '',
    submission_type: form.submission_type || '',
    badge_opt_in: Boolean(form.badge_opt_in),
    badge_placement_url: form.badge_placement_url || '',
    badge_week_start: form.badge_week_start || '',
    badge_verified: Boolean(form.badge_verified),
    free_schedule_date: form.free_schedule_date || '',
    paid_schedule_date: form.paid_schedule_date || '',
    comparison_overrides_input: form.comparison_overrides_input || '',
    alternative_overrides_input: form.alternative_overrides_input || '',
    logoPreview: typeof globalFormState.logoPreview.value === 'string'
      ? globalFormState.logoPreview.value
      : null,
    galleryPreviews: Array.isArray(globalFormState.galleryPreviews.value)
      ? globalFormState.galleryPreviews.value.map((item) => (typeof item === 'string' ? item : null))
      : [null, null],
  });

  const hasMeaningfulDraftContent = (payload) => {
    const textFields = [
      'link',
      'additional_resources',
      'name',
      'tagline',
      'tagline_detailed',
      'description',
      'pricing_page_url',
      'video_url',
      'x_account',
      'badge_placement_url',
      'logo',
      'logoPreview',
    ];

    if (textFields.some((field) => String(payload?.[field] || '').trim() !== '')) {
      return true;
    }

    const arrayFields = [
      'categories',
      'categories_custom',
      'useCases',
      'useCases_custom',
      'platforms',
      'platforms_custom',
      'bestFor',
      'bestFor_custom',
      'pricing',
      'tech_stack',
      'tech_stack_custom',
      'logos',
      'maker_links',
      'gallery',
      'galleryPreviews',
    ];

    return arrayFields.some((field) => Array.isArray(payload?.[field]) && payload[field].some((item) => {
      if (item && typeof item === 'object') {
        return Object.values(item).some((value) => String(value || '').trim() !== '');
      }

      return String(item || '').trim() !== '';
    }));
  };

  const canPersistDraft = () => canSaveDrafts.value
    && !form.id
    && !(globalFormState.isAdmin.value && globalFormState.adminSandboxEnabled.value && form.sandbox_mode)
    && String(draftAutosaveUrl.value || '').trim() !== '';

  const persistSubmissionDraft = async () => {
    if (!canPersistDraft()) {
      return false;
    }

    const payload = buildDraftPayload();

    if (!hasMeaningfulDraftContent(payload)) {
      return false;
    }

    if (globalFormState.isLoading.value) {
      scheduleDraftAutosave();
      return false;
    }

    draftAutosaveInFlight = true;
    draftAutosaveState.value = 'saving';

    try {
      const response = await axios.post(draftAutosaveUrl.value, payload, {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });

      const savedDraft = normalizeDraftSummary(response.data?.draft || {});

      if (savedDraft.uuid) {
        activeDraftId.value = savedDraft.uuid;
        replaceDraftQueryParam(savedDraft.uuid);
        upsertSubmissionDraftSummary(savedDraft);
        syncRegenerationCounts(savedDraft);
      }

      draftAutosaveState.value = 'saved';
      draftAutosavedAtLabel.value = response.data?.autosaved_at_label || savedDraft.updated_at_label || '';

      return true;
    } catch (error) {
      const statusCode = error?.response?.status || null;

      if (statusCode === 403 || statusCode === 422) {
        draftAutosaveState.value = 'idle';
        return false;
      }

      console.error('Failed to autosave unfinished submission.', error);
      draftAutosaveState.value = 'error';
      return false;
    } finally {
      draftAutosaveInFlight = false;
    }
  };

  const ensureRegenerationDraft = async () => {
    if (!activeDraftId.value) {
      await persistSubmissionDraft();
    }

    return activeDraftId.value;
  };

  const applyRegenerationUsage = (field, data) => {
    if (Number.isFinite(Number(data?.regeneration?.remaining))) {
      regenerationRemaining[field] = Number(data.regeneration.remaining);
    }
  };

  const applyRegenerationLimitError = (field, error) => {
    const message = error?.response?.data?.errors?.[field]?.[0] || '';
    if (error?.response?.status === 422 && message.includes('used all')) {
      regenerationRemaining[field] = 0;
    }
  };

  const cancelDraftAutosave = () => {
    if (draftAutosaveTimerId) {
      clearTimeout(draftAutosaveTimerId);
      draftAutosaveTimerId = null;
    }
  };

  const scheduleDraftAutosave = () => {
    cancelDraftAutosave();

    if (!canPersistDraft()) {
      return;
    }

    const payload = buildDraftPayload();
    if (!hasMeaningfulDraftContent(payload)) {
      return;
    }

    draftAutosaveState.value = 'pending';
    draftAutosaveTimerId = window.setTimeout(async () => {
      draftAutosaveTimerId = null;

      if (draftAutosaveInFlight) {
        scheduleDraftAutosave();
        return;
      }

      await persistSubmissionDraft();
    }, 1600);
  };

  const draftAutosaveSignature = computed(() => JSON.stringify(buildDraftPayload()));

  const resetAutofillRevealState = (active = false) => {
    autofillReveal.active = active;
    autofillReveal.showFormReady = false;

    Object.keys(autofillReveal.unlocked).forEach((key) => {
      autofillReveal.unlocked[key] = false;
    });
  };

  const unlockAutofillGroups = (...groups) => {
    groups.forEach((group) => {
      if (Object.prototype.hasOwnProperty.call(autofillReveal.unlocked, group)) {
        autofillReveal.unlocked[group] = true;
      }
    });
  };

  const markAutofillFormReady = () => {
    autofillReveal.showFormReady = true;
  };

  const finishAutofillRevealState = () => {
    autofillReveal.active = false;
    autofillReveal.showFormReady = false;

    Object.keys(autofillReveal.unlocked).forEach((key) => {
      autofillReveal.unlocked[key] = true;
    });
  };

  const syncAdminSandboxAvailability = () => {
    if (!globalFormState.adminSandboxEnabled.value && form.sandbox_mode) {
      form.sandbox_mode = false;
    }
  };

  const mergeAutofillLinks = (existingLinks = [], fetchedLinks = []) => {
    const merged = [];
    const seen = new Set();

    [...existingLinks, ...fetchedLinks].forEach((link) => {
      if (typeof link !== 'string') {
        return;
      }

      const trimmed = link.trim();
      if (!trimmed || seen.has(trimmed)) {
        return;
      }

      seen.add(trimmed);
      merged.push(trimmed);
    });

    return merged.slice(0, 10);
  };

  const delay = (ms) => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
  });

  const createSandboxSvgDataUrl = ({ background, accent, label, textColor = '#ffffff' }) => {
    const svg = `
      <svg xmlns="http://www.w3.org/2000/svg" width="1200" height="630" viewBox="0 0 1200 630">
        <defs>
          <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
            <stop offset="0%" stop-color="${background}" />
            <stop offset="100%" stop-color="${accent}" />
          </linearGradient>
        </defs>
        <rect width="1200" height="630" rx="32" fill="url(#bg)" />
        <circle cx="190" cy="170" r="72" fill="rgba(255,255,255,0.16)" />
        <rect x="310" y="124" width="580" height="82" rx="18" fill="rgba(255,255,255,0.14)" />
        <rect x="310" y="244" width="430" height="28" rx="14" fill="rgba(255,255,255,0.18)" />
        <rect x="310" y="292" width="360" height="28" rx="14" fill="rgba(255,255,255,0.14)" />
        <rect x="310" y="372" width="200" height="64" rx="32" fill="rgba(255,255,255,0.22)" />
        <text x="310" y="176" font-family="Arial, Helvetica, sans-serif" font-size="52" font-weight="700" fill="${textColor}">${label}</text>
        <text x="310" y="420" font-family="Arial, Helvetica, sans-serif" font-size="28" font-weight="600" fill="${textColor}">Sandbox autofill preview</text>
      </svg>
    `;

    return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
  };

  const buildSandboxAutofillPayload = () => {
    const fallbackCategoryId = globalFormState.allCategories.value?.[0]?.id || null;
    const fallbackUseCaseId = globalFormState.allUseCases.value?.[0]?.id || null;
    const fallbackPlatformId = globalFormState.allPlatforms.value?.[0]?.id || null;
    const fallbackBestForId = globalFormState.allBestFor.value?.[0]?.id || null;
    const fallbackPricingId = globalFormState.allPricing.value?.[0]?.id || null;

    return {
      link: 'https://sandbox-preview.test',
      additional_resources: "https://sandbox-preview.test/pricing\nhttps://sandbox-preview.test/docs\nFocus on the API automation and one-time setup workflow.",
      name: 'Sandbox Project',
      tagline: 'Sandbox autofill for testing the submission flow',
      tagline_detailed: 'Preview AI autofill states without submitting a real product',
      description: '<p>This is a sandbox-only autofill result for admins. It simulates a successful AI extraction so you can verify loading states, transitions, and preview behavior without touching production data.</p><p>No URL was fetched, and no submission will be stored while sandbox mode remains active.</p>',
      categories: fallbackCategoryId ? [fallbackCategoryId] : [],
      useCases: fallbackUseCaseId ? [fallbackUseCaseId] : [],
      platforms: fallbackPlatformId ? [fallbackPlatformId] : [],
      bestFor: fallbackBestForId ? [fallbackBestForId] : [],
      pricing: fallbackPricingId ? [fallbackPricingId] : [],
      pricing_page_url: 'https://sandbox-preview.test/pricing',
      x_account: '@sandbox_preview',
      maker_links: ['https://www.linkedin.com/company/sandbox-preview'],
      logos: [
        createSandboxSvgDataUrl({
          background: '#0f172a',
          accent: '#2563eb',
          label: 'Sandbox',
        }),
      ],
      screenshot: createSandboxSvgDataUrl({
        background: '#0f766e',
        accent: '#14b8a6',
        label: 'Sandbox Project',
      }),
    };
  };

  const parseCategoryIdList = (rawValue) => {
    try {
      return JSON.parse(rawValue || '[]').map((item) => parseInt(item.id ?? item, 10)).filter((item) => !Number.isNaN(item));
    } catch (error) {
      console.error('Error parsing category ID list:', error);
      return [];
    }
  };

  const splitSelectedCategoryIds = (allCategoryIds = [], options = {}) => {
    const parsedAllCategoryIds = (allCategoryIds || []).map((id) => parseInt(id, 10)).filter((id) => !Number.isNaN(id));
    const useCaseIds = new Set(parseCategoryIdList(options.useCaseCategories));
    const pricingIds = new Set(parseCategoryIdList(options.pricingCategories));
    const platformIds = new Set(parseCategoryIdList(options.platformCategories));

    let selectedUseCaseIds = [];
    try {
      selectedUseCaseIds = JSON.parse(options.selectedUseCaseCategories || '[]')
        .map((id) => parseInt(id, 10))
        .filter((id) => !Number.isNaN(id));
    } catch (error) {
      console.error('Error parsing selected use-case categories:', error);
    }

    let bestForIds = [];
    try {
      bestForIds = JSON.parse(options.selectedBestForCategories || '[]')
        .map((id) => parseInt(id, 10))
        .filter((id) => !Number.isNaN(id));
    } catch (error) {
      console.error('Error parsing selected best-for categories:', error);
    }

    let selectedPlatformIds = [];
    try {
      selectedPlatformIds = JSON.parse(options.selectedPlatformCategories || '[]')
        .map((id) => parseInt(id, 10))
        .filter((id) => !Number.isNaN(id));
    } catch (error) {
      console.error('Error parsing selected platform categories:', error);
    }

    const selectedUseCaseIdSet = new Set(selectedUseCaseIds);
    const bestForIdSet = new Set(bestForIds);
    const selectedPlatformIdSet = new Set(selectedPlatformIds);

    return {
      pricing: parsedAllCategoryIds.filter((id) => pricingIds.has(id)),
      useCases: parsedAllCategoryIds.filter((id) => useCaseIds.has(id) || selectedUseCaseIdSet.has(id)),
      bestFor: parsedAllCategoryIds.filter((id) => bestForIdSet.has(id)),
      platforms: parsedAllCategoryIds.filter((id) => platformIds.has(id) || selectedPlatformIdSet.has(id)),
      categories: parsedAllCategoryIds.filter((id) => !pricingIds.has(id) && !useCaseIds.has(id) && !selectedUseCaseIdSet.has(id) && !bestForIdSet.has(id) && !platformIds.has(id) && !selectedPlatformIdSet.has(id)),
    };
  };

  const mapStreamProgressToUi = (streamProgress) => {
    const normalizedProgress = Math.max(0, Math.min(Number(streamProgress) || 0, 100));
    return 35 + (normalizedProgress * 0.55);
  };

  const stopLoadingAnimation = () => {
    if (loadingAnimationFrameId !== null) {
      cancelAnimationFrame(loadingAnimationFrameId);
      loadingAnimationFrameId = null;
    }
  };

  const tickLoadingAnimation = () => {
    const target = globalFormState.loadingTargetProgress.value || 0;
    const current = globalFormState.loadingProgress.value || 0;
    const delta = target - current;

    if (Math.abs(delta) <= 0.1) {
      globalFormState.loadingProgress.value = target;
    } else {
      const step = Math.min(Math.max(delta * 0.18, 0.35), 4);
      globalFormState.loadingProgress.value = Math.min(target, current + step);
    }

    const shouldContinue = globalFormState.isLoading.value
      ? globalFormState.loadingProgress.value + 0.1 < target
      : false;

    if (shouldContinue) {
      loadingAnimationFrameId = requestAnimationFrame(tickLoadingAnimation);
      return;
    }

    stopLoadingAnimation();
  };

  const ensureLoadingAnimation = () => {
    if (loadingAnimationFrameId === null) {
      loadingAnimationFrameId = requestAnimationFrame(tickLoadingAnimation);
    }
  };

  const addReport = (message, level = 'info', stage = 'browser', time = new Date().toISOString()) => {
    if (isAdmin.value && message) extractionReport.value.push({ time, stage, level, message });
  };
  const receiveReport = (data, scope) => {
    if (!isAdmin.value) return;
    const entries = data?.report_entry ? [data.report_entry] : (data?.extraction_report || data?.data?.extraction_report || []);
    for (const entry of entries) {
      const key = `${scope}:${entry.id}:${entry.time}`;
      if (reportSeen.has(key)) continue;
      reportSeen.add(key);
      addReport(entry.message, entry.level, entry.stage, entry.time);
    }
  };

  const startExtractionReport = () => {
    extractionReport.value = [];
    reportSeen.clear();
    addReport('Checking product URL before extraction.');
  };

  const beginAutofillProgress = (message, progress = 5, sessionType = 'fullAutofill') => {
    addReport(message);
    globalFormState.isLoading.value = true;
    globalFormState.loadingMessage.value = message;
    autofillNextMessage.value = '';
    globalFormState.loadingSessionType.value = sessionType;
    globalFormState.loadingStartedAt.value = Date.now();
    globalFormState.loadingTargetProgress.value = progress;
    globalFormState.loadingProgress.value = progress;
    ensureLoadingAnimation();
  };

  const updateAutofillProgress = (message, progress, nextMessage = '') => {
    if (extractionReport.value.at(-1)?.message !== message) addReport(message);
    if (!globalFormState.loadingStartedAt.value) {
      beginAutofillProgress(message, progress);
      autofillNextMessage.value = nextMessage;
      return;
    }

    globalFormState.loadingMessage.value = message;
    autofillNextMessage.value = nextMessage;
    globalFormState.loadingTargetProgress.value = Math.max(globalFormState.loadingTargetProgress.value || 0, progress);
    ensureLoadingAnimation();
  };

  const completeAutofillProgress = () => {
    addReport('Process finished. Full report retained below.', Object.values(extractionErrors).some(Boolean) || extractionReport.value.some((entry) => ['error', 'warning'].includes(entry.level)) ? 'warning' : 'success');
    autofillNextMessage.value = '';
    globalFormState.loadingTargetProgress.value = 100;
    globalFormState.loadingProgress.value = 100;
    globalFormState.loadingSessionType.value = null;
    globalFormState.loadingStartedAt.value = null;
    stopLoadingAnimation();
  };

  const applyAutofillLinks = (data) => {
    if (data.pricing_page_url && (!form.pricing_page_url || form.pricing_page_url.trim() === '')) {
      form.pricing_page_url = data.pricing_page_url;
      console.log('Applied autofill pricing page URL:', data.pricing_page_url);
    }

    if (data.x_account && (!form.x_account || form.x_account.trim() === '')) {
      form.x_account = data.x_account;
      console.log('Applied autofill X account:', data.x_account);
    }

    if (Array.isArray(data.maker_links) && data.maker_links.length > 0) {
      const mergedLinks = mergeAutofillLinks(form.maker_links || [], data.maker_links);
      if (JSON.stringify(mergedLinks) !== JSON.stringify(form.maker_links || [])) {
        form.maker_links = mergedLinks;
        console.log('Applied autofill maker links:', mergedLinks);
      }
    }
  };

  const availableCategoryIds = (ids, options) => {
    const available = new Set(options.map(({ id }) => String(id)));
    return (ids || []).filter((id) => available.has(String(id)));
  };

  const applyTaxonomyAutofill = (data) => {
    if (curatedSubmission.value) {
      const categories = availableCategoryIds(data.categories, globalFormState.allCategories.value);
      const dropped = (data.categories || []).filter((id) => !categories.includes(id));
      if (dropped.length) {
        addReport(`Skipped category IDs unavailable in the form: ${dropped.join(', ')}`, 'warning');
      }
      data = {
        ...data,
        categories,
        platforms: availableCategoryIds(data.platforms, globalFormState.allPlatforms.value),
        useCases: availableCategoryIds(data.useCases, globalFormState.allUseCases.value),
        bestFor: [],
        pricing: availableCategoryIds(data.pricing, globalFormState.allPricing.value),
      };
    }
    if (data.categories && data.categories.length > 0 && (!form.categories || form.categories.length === 0)) {
      form.categories = data.categories;
      console.log('Applied autofill categories:', data.categories);
      const applied = data.categories.map((id) => {
        const option = globalFormState.allCategories.value.find((category) => String(category.id) === String(id));
        return option ? `${option.name} (#${id})` : `#${id}`;
      });
      addReport(`Applied categories: ${applied.join(', ')}`, 'success');
    }

    if (data.useCases && data.useCases.length > 0 && (!form.useCases || form.useCases.length === 0)) {
      form.useCases = data.useCases;
      console.log('Applied autofill use cases:', data.useCases);
    }

    if (data.bestFor && data.bestFor.length > 0 && (!form.bestFor || form.bestFor.length === 0)) {
      form.bestFor = data.bestFor;
      console.log('Applied autofill bestFor tags:', data.bestFor);
    }

    if (data.platforms && data.platforms.length > 0 && (!form.platforms || form.platforms.length === 0)) {
      form.platforms = data.platforms;
      console.log('Applied autofill platforms:', data.platforms);
    }

    if (data.tech_stacks && data.tech_stacks.length > 0 && (!form.tech_stack || form.tech_stack.length === 0)) {
      form.tech_stack = data.tech_stacks;
      console.log('Applied autofill tech stacks:', data.tech_stacks);
    }

    if (data.pricing && data.pricing.length > 0 && !form.pricing?.length) {
      form.pricing = data.pricing;
      console.log('Applied autofill pricing:', data.pricing);
    }

    if (data.suggestedCategories && data.suggestedCategories.length > 0) {
      const existingCustomNames = (form.categories_custom || []).map((category) => category.name.toLowerCase());
      const newCustomCategories = data.suggestedCategories
        .filter((name) => !existingCustomNames.includes(name.toLowerCase()))
        .slice(0, 3)
        .map((name) => ({
          id: `custom-${Date.now()}-${Math.random().toString(36).substr(2, 5)}`,
          name,
          is_custom: true,
        }));

      if (newCustomCategories.length > 0) {
        form.categories_custom = [...(form.categories_custom || []), ...newCustomCategories].slice(0, 3);
        console.log('Applied suggested custom categories:', newCustomCategories.map((category) => category.name));
      }
    }

    if (data.suggestedUseCases && data.suggestedUseCases.length > 0) {
      const existingCustomNames = (form.useCases_custom || []).map((useCase) => useCase.name.toLowerCase());
      const newCustomUseCases = data.suggestedUseCases
        .filter((name) => !existingCustomNames.includes(name.toLowerCase()))
        .slice(0, 3)
        .map((name) => ({
          id: `custom-${Date.now()}-${Math.random().toString(36).substr(2, 5)}`,
          name,
          is_custom: true,
        }));

      if (newCustomUseCases.length > 0) {
        form.useCases_custom = [...(form.useCases_custom || []), ...newCustomUseCases].slice(0, 3);
        console.log('Applied suggested custom use cases:', newCustomUseCases.map((useCase) => useCase.name));
      }
    }
  };

  const applyAutofillPatch = (data, options = {}) => {
    if (!data || typeof data !== 'object') {
      return;
    }

    if (data.field_errors && typeof data.field_errors === 'object') {
      Object.entries(data.field_errors).forEach(([field, message]) => { extractionErrors[field] = String(message || ''); });
    }
    const forceDescriptionOverwrite = options.forceDescriptionOverwrite === true;
    if (data.generation_status === 'draft' || data.generation_status === 'ready') {
      form.generation_status = data.generation_status;
      if (data.generation_status === 'draft') {
        const issues = Array.isArray(data.generation_issues) ? data.generation_issues : [];
        if (issues.length) {
          const grouped = {};
          issues.forEach((issue) => {
            const field = String(issue.field || 'verification');
            (grouped[field] ||= []).push(String(issue.problem || 'Requires review.'));
          });
          Object.entries(grouped).forEach(([field, reasons]) => {
            extractionErrors[field] = reasons.join(' ');
          });
          extractionErrors.verification = 'Unresolved factual issues. Submission remains a draft for admin review.';
        } else {
          const reason = Array.isArray(data.generation_errors) ? data.generation_errors.map(String).join(' ') : '';
          const isSeoFailure = data.generation_errors?.[0] === 'SEO failed validation';
          extractionErrors[isSeoFailure ? 'seo' : 'verification'] = `${isSeoFailure ? 'SEO metadata generation failed.' : 'Automatic listing validation incomplete.'} ${reason} Submission remains a draft for admin review.`.trim();
        }
      }
    }
    const unlockTagline = options.unlockTagline !== false;

    if (typeof data.name === 'string' && data.name.trim() !== '' && (!options.preserveName || !form.name?.trim())) {
      form.name = data.name.trim();
      unlockAutofillGroups('name');
      markAutofillFormReady();
    }

    if (typeof data.tagline === 'string' && data.tagline.trim() !== '') {
      form.tagline = data.tagline.length > 140 ? `${data.tagline.substring(0, 137)}...` : data.tagline;
      if (unlockTagline) {
        unlockAutofillGroups('tagline');
      }
    }
    if (data.tagline_generation && typeof data.tagline_generation === 'object') {
      form.tagline_generation = { ...data.tagline_generation };
    }

    if (typeof data.tagline_detailed === 'string' && data.tagline_detailed.trim() !== '') {
      const detailed = data.tagline_detailed.length > 160 ? `${data.tagline_detailed.substring(0, 157)}...` : data.tagline_detailed;
      form.tagline_detailed = detailed;
    }

    if (typeof data.tagline_notice === 'string') {
      extractionErrors.tagline = data.tagline_notice.trim();
    }

    if (typeof data.favicon === 'string' && data.favicon.trim() !== '' && !form.favicon) {
      form.favicon = data.favicon.trim();
    }

    applyAutofillLinks(data);
    if (data.pricing_page_url || data.x_account || (Array.isArray(data.maker_links) && data.maker_links.length > 0)) {
      unlockAutofillGroups('links');
    }

    if (
      typeof data.description === 'string'
      && data.description.trim() !== ''
      && (forceDescriptionOverwrite || !form.description || form.description.trim() === '' || form.description === '<p></p>')
    ) {
      form.description = data.description;
      unlockAutofillGroups('description');
    }
    if (data.description_generation && typeof data.description_generation === 'object') {
      form.description_generation = { ...data.description_generation };
    }

    if (typeof data.description_notice === 'string') {
      extractionErrors.description = data.description_notice.trim();
    }

    if (Array.isArray(data.logos) && data.logos.length > 0) {
      form.logos = data.logos;
      unlockAutofillGroups('media');
    }

    // Select once: later extraction stages may add choices, but never replace the logo.
    if (!globalFormState.manualLogoChosen.value && !form.logo && !globalFormState.logoPreview.value) {
      globalFormState.logoPreview.value = form.favicon
        || form.logos?.find((logo) => typeof logo === 'string' && logo.trim() !== '')
        || null;
    }

    if (typeof data.screenshot_url === 'string' && data.screenshot_url.trim() !== '' && !globalFormState.manualScreenshotChosen.value) {
      globalFormState.galleryPreviews.value[0] = data.screenshot_url;
      unlockAutofillGroups('media');
    }

    const hasTaxonomyData = [
      'categories',
      'useCases',
      'bestFor',
      'pricing',
      'platforms',
      'tech_stacks',
      'suggestedCategories',
      'suggestedUseCases',
    ].some((key) => Object.prototype.hasOwnProperty.call(data, key));

    if (hasTaxonomyData) {
      applyTaxonomyAutofill(data);
      unlockAutofillGroups('taxonomy', 'launch');
    }
  };

  const checkUrlExists = async (urlToCheck = form.link, signal) => {
    urlMatchesDraft.value = false;
    console.log('checkUrlExists called with URL:', urlToCheck, 'and ID:', form.id);
    if (!urlToCheck) {
      globalFormState.urlExistsError.value = false;
      globalFormState.existingProduct.value = null;
      validateField('link');
      return { exists: false };
    }

    if (productFormService.isUrlInvalid(urlToCheck)) {
      globalFormState.urlExistsError.value = false;
      globalFormState.existingProduct.value = null;
      validateField('link');
      return { exists: false };
    }

    try {
      const response = await productFormService.checkUrlExists(urlToCheck, form.id, signal);
      signal?.throwIfAborted();
      console.log('checkUrlExists response:', response);

      if (urlToCheck !== form.link) {
        console.log('Ignoring stale URL check response for:', urlToCheck);
        return response;
      }

      urlMatchesDraft.value = Boolean(response.draft_exists);
      if (response.exists) {
        globalFormState.urlExistsError.value = true;
        globalFormState.existingProduct.value = response.product;
        showErrorMessage.value = false;
        errorMessage.value = '';
      } else {
        globalFormState.urlExistsError.value = false;
        globalFormState.existingProduct.value = null;
        showErrorMessage.value = false;
        errorMessage.value = '';
      }
      validateField('link');
      console.log('Updated state - urlExistsError:', globalFormState.urlExistsError.value, 'existingProduct:', globalFormState.existingProduct.value);
      return response;
    } catch (error) {
      if (signal?.aborted) throw error;
      console.error('Error checking URL existence:', error);
      globalFormState.urlExistsError.value = false;
      globalFormState.existingProduct.value = null;
      validateField('link');
      return { exists: false, checkFailed: true };
    }
  };

  const completionPercentage = computed(() => {
    // Calculate completion based on required fields
    // Check if actual pricing categories are selected (not submission options like 'free' or 'paid')
    const actualPricingCategories = (form.pricing || []).filter(id => !isNaN(id));

    const requiredFields = [
      form.link,
      form.name,
      form.tagline,
      form.tagline_detailed,
      form.description,
      form.categories && form.categories.length > 0,
      ...(curatedSubmission.value ? [] : [
        form.bestFor && form.bestFor.length > 0,
        actualPricingCategories.length > 0,
      ]),
      globalFormState.logoPreview.value || (form.logos && form.logos.length > 0)
    ];

    const completedFields = requiredFields.filter(field => field).length;
    return Math.round((completedFields / requiredFields.length) * 100);
  });

  // Actions
  const getStarted = async () => {
    console.log('getStarted called, form link:', form.link, 'urlExistsError:', globalFormState.urlExistsError.value);
    // First check if URL already exists
    if (form.link) {
      await checkUrlExists();

      // If URL exists, don't proceed
      if (globalFormState.urlExistsError.value) {
        console.log('URL exists, preventing progression');
        // Don't show the general error message since it's now handled in the ProductURLInput component
        showErrorMessage.value = false;
        errorMessage.value = `This URL already exists as "${globalFormState.existingProduct.value.name}" and you cannot add the same product twice`;
        return false;
      }
    }

    console.log('Proceeding to step 2');
    globalFormState.step.value = 2;

    // Dispatch step change event to update checklist visibility
    document.dispatchEvent(new CustomEvent('step-changed', {
      detail: { step: globalFormState.step.value }
    }));

    // Fetch initial data for the entered URL in the background
    if (form.link && !form.name) {
      fetchInitialData();
    }

    return true;
  };

  const clearUrlInput = () => {
    showErrorMessage.value = false;
    form.link = '';
    globalFormState.urlExistsError.value = false;
    globalFormState.existingProduct.value = null;
    resetManualMediaChoices();
    resetValidationState();
    // Also reset any URL-related validation state
    errorMessage.value = '';
  };

  const goBack = () => {
    showErrorMessage.value = false;
    resetValidationState();
    globalFormState.step.value = 1;

    // Dispatch step change event to update checklist visibility
    document.dispatchEvent(new CustomEvent('step-changed', {
      detail: { step: globalFormState.step.value }
    }));

    // Clear form data when going back to URL input to ensure clean state for new URL
    form.name = '';
    form.tagline = '';
    form.tagline_detailed = '';
    form.description = '';
    form.favicon = '';
    form.logos = [];
    form.categories = [];
    form.categories_custom = [];
    form.useCases = [];
    form.useCases_custom = [];
    form.platforms = [];
    form.platforms_custom = [];
    form.bestFor = [];
    form.bestFor_custom = [];
    form.pricing = [];
    form.additional_resources = '';
    form.tech_stack = [];
    form.logo = null;
    form.gallery = [null, null];
    form.video_url = '';
    form.maker_links = [];
    form.sell_product = false;
    form.asking_price = null;
    form.x_account = '';
    form.submissionOption = 'paid';
    form.submission_type = 'paid';
    form.badge_opt_in = false;
    form.badge_placement_url = '';
    form.badge_week_start = '';
    form.badge_verified = false;
    form.free_schedule_date = getDefaultFreeScheduleDate(globalFormState.freeLaunchQueueMonths.value);
    form.paid_schedule_date = getDefaultPaidScheduleDate();
    globalFormState.logoPreview.value = null;
    globalFormState.galleryPreviews.value = [null, null];
    resetManualMediaChoices();
    syncAdminDirectSubmissionState();
  };

  const goToNextStep = (tabId) => {
    showErrorMessage.value = false;
    globalFormState.currentTab.value = tabId;
  };

  const submitProduct = (submissionMode = null) => {
    if (globalFormState.isLoading.value) {
      return false;
    }

    if (!validateForm(submissionMode)) {
      globalFormState.submitState.value = 'idle';
      return false;
    }

    confirmSubmit(submissionMode);
    return true;
  };

  const confirmSubmit = async (submissionMode = null) => {
    if (globalFormState.isLoading.value) {
      return false;
    }

    if (!validateForm(submissionMode)) {
      globalFormState.submitState.value = 'idle';
      return false;
    }

    let didSucceed = false;
    const isSandboxSubmission = globalFormState.isAdmin.value
      && globalFormState.adminSandboxEnabled.value
      && form.sandbox_mode;

    try {
      // Set loading state to show the loader
      globalFormState.isLoading.value = true;
      globalFormState.submitState.value = 'loading';
      if (!isSandboxSubmission) {
        globalFormState.sandboxNotice.value = '';
      }

      // Prepare form data for submission
      const formData = new FormData();

      // If we're updating an existing product, spoof the PUT method for Laravel
      // Logic moved effectively to url determination block to ensure consistency
      // Keeping this comment for clarity that method spoofing is handled below based on URL 


      // Add basic fields
      formData.append('name', form.name);
      if (form.slug) {
        formData.append('slug', form.slug);
      }
      formData.append('tagline', form.tagline);
      formData.append('product_page_tagline', form.tagline);
      formData.append('description', form.description);
      if (form.generation_status) formData.append('generation_status', form.generation_status);
      if (isAdmin.value) {
        formData.append('description_format', form.description_format || 'full');
        (form.product_facts || []).forEach((fact, index) => {
          formData.append(`product_facts[${index}]`, fact);
        });
      }
      formData.append('link', form.link);
      formData.append('hosting_provider', form.hosting_provider || '');
      const appendHostingDetails = (key, value) => {
        if (value && typeof value === 'object') {
          Object.entries(value).forEach(([child, item]) => appendHostingDetails(`${key}[${child}]`, item));
        } else if (value !== null && value !== undefined) {
          formData.append(key, String(value));
        }
      };
      appendHostingDetails('hosting_details', form.hosting_details);

      formData.append('domain_registrar', form.domain_registrar || '');
      // User ID is automatically set by the backend based on the authenticated user

      // Add categories - combine all taxonomy selections into one array as expected by backend
      const allCategories = [];

      // Add regular categories
      if (form.categories && form.categories.length > 0) {
        const validCategories = form.categories.filter(id => id !== null && id !== undefined && id !== '');
        allCategories.push(...validCategories);
      }

      if (form.useCases && form.useCases.length > 0) {
        const validUseCases = form.useCases.filter(id => id !== null && id !== undefined && id !== '');
        allCategories.push(...validUseCases);
      }

      if (form.platforms && form.platforms.length > 0) {
        const validPlatforms = form.platforms.filter(id => id !== null && id !== undefined && id !== '');
        allCategories.push(...validPlatforms);
      }

      // Add bestFor categories
      if (!curatedSubmission.value && form.bestFor && form.bestFor.length > 0) {
        const validBestFor = form.bestFor.filter(id => id !== null && id !== undefined && id !== '');
        allCategories.push(...validBestFor);
      }

      // Add pricing categories - these should be valid category IDs (not submission options like 'free' or 'paid')
      if (form.pricing && form.pricing.length > 0) {
        // Filter out non-numeric values like 'free' or 'paid' which are submission options, not category IDs
        const validPricing = form.pricing.filter(id => id !== null && id !== undefined && id !== '' && !isNaN(id));
        allCategories.push(...validPricing);
      }

      // Append all categories to formData
      allCategories.forEach((categoryId, index) => {
        formData.append(`categories[${index}]`, categoryId);
      });

      // Add custom categories if any
      if (form.categories_custom && form.categories_custom.length > 0) {
        form.categories_custom.forEach((customCat, index) => {
          formData.append(`custom_categories[${index}][name]`, customCat.name);
          formData.append(`custom_categories[${index}][type]`, 'category');
        });
      }

      // Keep pending tags when editing with the curated picker.
      const includeCustomTags = !curatedSubmission.value || Boolean(form.id);
      if (includeCustomTags && form.bestFor_custom && form.bestFor_custom.length > 0) {
        form.bestFor_custom.forEach((customTag, index) => {
          formData.append(`custom_categories[${index + (form.categories_custom ? form.categories_custom.length : 0)}][name]`, customTag.name);
          formData.append(`custom_categories[${index + (form.categories_custom ? form.categories_custom.length : 0)}][type]`, 'best_for');
        });
      }

      if (form.useCases_custom && form.useCases_custom.length > 0) {
        const offset = (form.categories_custom?.length || 0) + (includeCustomTags ? (form.bestFor_custom?.length || 0) : 0);
        form.useCases_custom.forEach((customUseCase, index) => {
          formData.append(`custom_categories[${index + offset}][name]`, customUseCase.name);
          formData.append(`custom_categories[${index + offset}][type]`, 'use_case');
        });
      }

      if (form.platforms_custom && form.platforms_custom.length > 0) {
        const offset = (form.categories_custom ? form.categories_custom.length : 0)
          + (includeCustomTags ? (form.bestFor_custom?.length || 0) : 0)
          + (form.useCases_custom?.length || 0);
        form.platforms_custom.forEach((customPlatform, index) => {
          formData.append(`custom_categories[${index + offset}][name]`, customPlatform.name);
          formData.append(`custom_categories[${index + offset}][type]`, 'platform');
        });
      }

      // Add tech stacks
      if (form.tech_stack && form.tech_stack.length > 0) {
        form.tech_stack.forEach((techStackId, index) => {
          formData.append(`tech_stacks[${index}]`, techStackId);
        });
      }

      // Add custom tech stacks if any
      if (form.tech_stack_custom && form.tech_stack_custom.length > 0) {
        form.tech_stack_custom.forEach((customTech, index) => {
          formData.append(`custom_tech_stacks[${index}][name]`, customTech.name);
        });
      }

      const logoSource = form.logo || globalFormState.logoPreview.value || null;

      const optimizedLogoFile = await prepareImageSubmissionAsset(logoSource, 'logo', {
        maxWidth: 1200,
        maxHeight: 1200,
        maxBytes: 900 * 1024,
      });

      // Add logo if available as file or URL
      if (optimizedLogoFile instanceof File) {
        formData.append('logo', optimizedLogoFile);
      } else if (typeof form.logo === 'string' && form.logo && !form.logo.startsWith('data:image')) {
        // If logo is a string (e.g. from suggested logos), send it as logo_url
        formData.append('logo_url', form.logo);
      } else if (
        typeof globalFormState.logoPreview.value === 'string'
        && globalFormState.logoPreview.value
        && !globalFormState.logoPreview.value.startsWith('data:image')
      ) {
        // If we have a logo preview URL but no form.logo set, use that
        formData.append('logo_url', globalFormState.logoPreview.value);
      }

      for (let index = 0; index < 2; index++) {
        const preview = globalFormState.galleryPreviews.value?.[index];
        const source = form.gallery?.[index] || preview || null;
        const file = await prepareImageSubmissionAsset(source, `screenshot-${index + 1}`, {
          maxWidth: 1920,
          maxHeight: 1920,
          maxBytes: 1800 * 1024,
        });
        if (file instanceof File) {
          formData.append(`media[${index}]`, file);
        } else if (typeof source === 'string' && (source.startsWith('http') || source.startsWith('/storage/'))) {
          formData.append(`media_urls[${index}]`, source);
        }
      }

      // Add video URL if available
      if (form.video_url) {
        formData.append('video_url', form.video_url);
      }

      // Add selling product info - ensure boolean value is sent in Laravel-accepted format
      if (form.sell_product !== undefined && form.sell_product !== null) {
        const sellProductValue = form.sell_product ? '1' : '0';
        formData.append('sell_product', sellProductValue);
        if (form.asking_price && form.sell_product) {
          formData.append('asking_price', form.asking_price);
        }
      } else {
        // If sell_product is undefined or null, default to '0' (false)
        formData.append('sell_product', '0');
      }

      // Add pricing page url if available
      if (form.pricing_page_url) {
        formData.append('pricing_page_url', form.pricing_page_url);
      }

      // Add X account if available
      if (form.x_account) {
        formData.append('x_account', form.x_account);
      }

      if (form.additional_resources) {
        formData.append('additional_resources', form.additional_resources);
      }

      // Add maker links if available
      if (form.maker_links && form.maker_links.length > 0) {
        form.maker_links.forEach((link) => {
          if (link && link.trim() !== '') {  // Only add non-empty links
            formData.append('maker_links[]', link);
          }
        });
      }

      const submissionType = globalFormState.isAdmin.value && !form.id
        ? 'free'
        : form.submission_type;

      if (submissionType) {
        formData.append('submission_type', submissionType);
      }

      if (form.badge_placement_url) {
        formData.append('badge_placement_url', form.badge_placement_url);
      }

      if (form.badge_week_start) {
        formData.append('badge_week_start', form.badge_week_start);
      }

      if (form.paid_schedule_date) {
        formData.append('paid_schedule_date', form.paid_schedule_date);
      }

      if (activeDraftId.value) {
        formData.append('draft_uuid', activeDraftId.value);
      }

      formData.append('sandbox_mode', form.sandbox_mode ? '1' : '0');

      // Admin-only curated related-product overrides
      if (globalFormState.isAdmin.value) {
        formData.append('comparison_overrides_input', form.comparison_overrides_input || '');
        formData.append('alternative_overrides_input', form.alternative_overrides_input || '');
      }

      // Determine submission URL
      // Determine submission URL and method logic
      let url;
      let isUpdate = false;

      if (form.id) {
        if (globalFormState.isAdmin.value) {
          url = `/admin/products/${form.id}`;
          isUpdate = true;
        } else {
          // For regular users potentially updating their own product
          // We should maintain the RESTful convention if existing ID is valid for update
          // check if we are on an edit page or just have a stale ID
          // For now, assuming if we are NOT admin, we might be creating. 
          // But if we truly have an ID and intend to update, we should trust form.id?
          // Actually, the error happens because URL is forced to /products.
          // If we really want to update, it should be /products/{id}.
          // Let's assume if we have an ID we should try to update at /products/{id}
          url = `/products/${form.id}`;
          isUpdate = true;
        }
      } else {
        url = '/products';
      }

      // Safety check: if we are sending to the create endpoint, do NOT spoof PUT
      // This handles cases where form.id might be stale or incorrect for the current action
      if (url === '/products' || url.endsWith('/products')) {
        isUpdate = false;
        if (form.id) {
          console.warn('Form has ID but URL is /products. Ignoring ID for submission method.');
          // Only spoof PUT if we are NOT targeting the create endpoint
        }
      }

      // If we're updating an existing product, spoof the PUT method for Laravel
      if (isUpdate) {
        formData.append('_method', 'PUT');
      }

      // Check if we came from approvals page and add the parameter
      const urlParams = new URLSearchParams(window.location.search);
      const fromParam = urlParams.get('from');
      if (fromParam) {
        formData.append('from', fromParam);
      } else if (form.fromSource) {
        // Use the fromSource that was captured during initialization
        formData.append('from', form.fromSource);
      }

      const isPaidSubmission = !form.id && submissionMode === 'paid';

      if (isPaidSubmission) {
        const response = await axios.post('/stripe/paid-submission/checkout', formData, {
          headers: {
            'Content-Type': 'multipart/form-data',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });

        if (response.data?.checkout_url) {
          didSucceed = true;
          window.location.href = response.data.checkout_url;
          return true;
        }
      }

      // Submit the form
      const response = await axios.post(url, formData, {
        headers: {
          'Content-Type': 'multipart/form-data',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });

      // Clear form data after successful submission
      productFormService.clearFormData();

      if (response.data?.sandbox) {
        didSucceed = true;
        globalFormState.submitState.value = 'success';
        globalFormState.sandboxNotice.value = response.data.message || 'Sandbox submission complete. No product was saved.';
        await new Promise((resolve) => {
          window.setTimeout(resolve, 650);
        });
        globalFormState.isLoading.value = false;
        globalFormState.submitState.value = 'idle';
        return true;
      }

      // Dispatch an event to notify other components of successful submission
      document.dispatchEvent(new CustomEvent('product-submitted', {
        detail: {
          productId: response.data.product_id,
          message: 'Product submitted successfully'
        }
      }));

      didSucceed = true;
      globalFormState.submitState.value = 'success';
      await new Promise((resolve) => {
        window.setTimeout(resolve, 650);
      });

      // Redirect to success page
      if (response.data && typeof response.data === 'object' && response.data.redirect_url) {
        window.location.href = response.data.redirect_url;
      } else if (response.request?.responseURL && response.request.responseURL.includes('/submission-success/')) {
        // If Laravel already redirected and Axios followed it, use that final URL.
        window.location.href = response.request.responseURL;
      } else {
        // Fallback redirect
        const productId = (response.data && typeof response.data === 'object') ? response.data.product_id : null;
        if (productId) {
          window.location.href = `/submission-success/${productId}`;
        } else {
          // Last resort to avoid routing into PUT /products/{product}
          window.location.href = '/my-products';
        }
      }

      return true;
    } catch (error) {
      console.error('Error submitting product:', error);
      globalFormState.submitState.value = 'idle';
      const serverErrors = error.response?.data?.errors || {};
      const hasFieldErrors = applyServerValidationErrors(serverErrors);

      if (hasFieldErrors) {
        submitAttempted.value = true;
        showErrorMessage.value = false;
        errorMessage.value = '';
      } else {
        showErrorMessage.value = true;
        errorMessage.value = error.response?.status === 413
          ? 'Uploaded files are too large. Try a smaller logo or screenshot.'
          : (error.response?.data?.message || 'Failed to submit product. Please try again.');
      }
      return false;
    } finally {
      if (!didSucceed) {
        globalFormState.isLoading.value = false;
      }
      globalFormState.showPreviewModal.value = false;
    }
  };

  const closeModal = () => {
    globalFormState.showPreviewModal.value = false;
  };

  const validateForm = (submissionMode = null) => {
    if (curatedSubmission.value) {
      form.categories = availableCategoryIds(form.categories, globalFormState.allCategories.value);
      form.useCases = availableCategoryIds(form.useCases, globalFormState.allUseCases.value);
      form.platforms = availableCategoryIds(form.platforms, globalFormState.allPlatforms.value);
    }
    if (submissionMode === 'paid') {
      form.submission_type = 'paid';
      form.submissionOption = 'paid';
      form.badge_opt_in = false;
      form.badge_verified = false;
      form.badge_week_start = '';
      form.badge_placement_url = '';
    }

    if (globalFormState.isAdmin.value && globalFormState.adminSandboxEnabled.value && form.sandbox_mode) {
      resetValidationState();
      showErrorMessage.value = false;
      errorMessage.value = '';
      return true;
    }

    syncAdminDirectSubmissionState();

    showErrorMessage.value = false;
    errorMessage.value = '';
    submitAttempted.value = true;

    return validateFields(validationFieldOrder, { force: true });
  };

  const stopAutofill = () => {
    addReport('Fetching stopped by administrator. Partial report retained.', 'warning');
    Object.keys(loadingStates).forEach((key) => { loadingStates[key] = false; });
    globalFormState.isLoading.value = false;
    globalFormState.loadingStartedAt.value = null;
    globalFormState.loadingSessionType.value = null;
    globalFormState.loadingTargetProgress.value = 0;
    stopLoadingAnimation();
    finishAutofillRevealState();
  };

  const fetchInitialData = async (urlOverride, signal) => {
    signal?.throwIfAborted();
    const linkValue = urlOverride || form.link;
    console.log('fetchInitialData called with link:', linkValue);

    if (!linkValue || linkValue.trim() === '') {
      console.log('No link provided to fetchInitialData, returning early');
      return;
    }

    loadingStates.name = true;
    extractionErrors.name = '';
    resetAutofillRevealState(true);
    Object.keys(extractionErrors).forEach((field) => { extractionErrors[field] = ''; });
    beginAutofillProgress('Initializing request...', 5, 'fullAutofill');

    try {
      updateAutofillProgress('Fetching product name, tagline, logo, and screenshot...', 10, 'Detailed website analysis');
      const response = await axios.post('/api/fetch-initial-metadata', {
        url: linkValue,
        additional_resources: form.additional_resources || '',
      }, { signal });
      signal?.throwIfAborted();
      const data = response.data;
      receiveReport(data, 'initial');
      updateAutofillProgress('Basic metadata received. Preparing detailed analysis...', 30);
      if (isAdmin.value) useExtractionTimer().record('initial', data.phase_timings);

      console.log('fetchInitialData response:', data);

      applyAutofillPatch(data, { unlockTagline: false });
      unlockAutofillGroups('name');
      markAutofillFormReady();

      console.log('Form state after fetchInitialData:', {
        name: form.name,
        tagline: form.tagline,
        favicon: form.favicon
      });

      loadingStates.name = false;

      // Ensure form.link is set
      if (!form.link && linkValue) {
        form.link = linkValue;
      }

      // Keep the full auto-fill session active until all results have been applied.
      await fetchRemainingData(linkValue, { signal });

    } catch (error) {
      if (signal?.aborted) return;
      console.error('Error fetching initial metadata:', error);
      loadingStates.name = false;
      receiveReport(error.response?.data, 'initial');
      const message = error.response?.data?.error || 'Failed to fetch product metadata. Fill the missing fields manually.';
      addReport(message, 'error');
      extractionErrors.name = message;
      resetValidationState();
      showErrorMessage.value = true;
      errorMessage.value = message;
      validationErrors.link = 'Unable to reach this website. Check the URL and try Auto-fill again.';
      markAutofillFormReady();
      finishAutofillRevealState();
    } finally {
      if (!Object.values(loadingStates).some((loading) => loading === true)) {
        globalFormState.isLoading.value = false;
        globalFormState.loadingTargetProgress.value = 0;
        globalFormState.loadingSessionType.value = null;
        globalFormState.loadingStartedAt.value = null;
        stopLoadingAnimation();
      }
    }
  };

  const processUrlStreamRequest = async ({ url, name, tagline, fetchContent = true, additionalResources = '', onProgress = null, signal }) => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    const requestPayload = {
      url,
      name,
      tagline,
      fetch_content: fetchContent,
      additional_resources: additionalResources,
    };

    const requestWithoutStreaming = async () => {
      const fallbackResponse = await fetch('/api/process-url', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {})
        },
        signal,
        body: JSON.stringify(requestPayload)
      });

      if (!fallbackResponse.ok) {
        throw new Error(`Fallback HTTP error! status: ${fallbackResponse.status}`);
      }

      const fallbackData = await fallbackResponse.json();
      receiveReport(fallbackData, 'fallback');
      signal?.throwIfAborted();
      if (fallbackData?.error) {
        throw new Error(fallbackData.error);
      }

      onProgress?.({
        timing_scope: 'fallback',
        message: 'Detailed analysis complete.',
        progress: 100,
        data: fallbackData,
      });

      return fallbackData;
    };

    let response;
    try {
      response = await fetch('/api/process-url-stream', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json, application/x-ndjson',
          'X-Requested-With': 'XMLHttpRequest',
          ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {})
        },
        signal,
        body: JSON.stringify(requestPayload)
      });
    } catch (streamError) {
      if (signal?.aborted) throw streamError;
      addReport('Streaming unavailable or interrupted; retrying using non-streaming extraction.', 'warning');
      console.warn('Streaming autofill request failed; retrying without streaming.', streamError);
      return requestWithoutStreaming();
    }

    if (!response.ok) {
      addReport('Streaming unavailable or interrupted; retrying using non-streaming extraction.', 'warning');
      console.warn(`Streaming autofill returned HTTP ${response.status}; retrying without streaming.`);
      return requestWithoutStreaming();
    }

    if (!response.body || typeof response.body.getReader !== 'function') {
      addReport('Streaming unavailable or interrupted; retrying using non-streaming extraction.', 'warning');
      console.warn('Streaming response is unsupported; retrying without streaming.');
      return requestWithoutStreaming();
    }

    const reader = response.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let finalData = {};
    let sawCompletion = false;

    try {
      while (true) {
        const { done, value } = await reader.read();
        signal?.throwIfAborted();
        if (done) break;

        buffer += decoder.decode(value, { stream: true });
        const lines = buffer.split('\n');
        buffer = lines.pop();

        for (const line of lines) {
          if (!line.trim()) {
            continue;
          }

          try {
            const streamData = JSON.parse(line);
            if (Number(streamData.progress) >= 100) sawCompletion = true;

            if (streamData.data) {
              finalData = { ...finalData, ...streamData.data };
            }

            if (onProgress) {
              onProgress(streamData);
            }
          } catch (error) {
            addReport('Unreadable stream event: '+error.message, 'warning');
            console.error('Error parsing stream chunk', error, line);
          }
        }
      }
    } catch (streamError) {
      if (signal?.aborted) throw streamError;
      addReport('Streaming unavailable or interrupted; retrying using non-streaming extraction.', 'warning');
      console.warn('Autofill stream was interrupted; retrying without streaming.', streamError);
      return requestWithoutStreaming();
    }

    if (buffer.trim()) {
      try {
        const streamData = JSON.parse(buffer);
        if (Number(streamData.progress) >= 100) sawCompletion = true;
        if (streamData.data) {
          finalData = { ...finalData, ...streamData.data };
        }
        if (onProgress) {
          onProgress(streamData);
        }
      } catch (error) {
        console.error('Error parsing final stream chunk', error, buffer);
      }
    }

    if (finalData.error) throw new Error(finalData.error);
    if (!sawCompletion) {
      addReport('Stream ended before a completion event; retrying without streaming.', 'warning');
      return requestWithoutStreaming();
    }
    return finalData;
  };

  const fetchRemainingData = async (urlOverride = null, options = {}) => {
    console.log('fetchRemainingData called', {
      urlOverride,
      link: form.link,
      linkType: typeof form.link,
      linkTruthy: !!form.link,
      name: form.name
    });

    const signal = options.signal;
    signal?.throwIfAborted();
    const forceContentFetch = options.forceContentFetch === true;
    const forceDescriptionOverwrite = options.forceDescriptionOverwrite === true;
    const contentOnly = options.contentOnly === true;

    // We should fetch content if description is missing, OR if we don't have a detailed tagline.
    // The previous logic (!tagline && !detailed && !description) was too strict because initial data provides a tagline.
    const shouldFetchContent = forceContentFetch || !form.description || !form.tagline_detailed;

    // Always fetch categories if they are empty
    const shouldFetchCategoriesAndBestFor = !contentOnly && (
      !form.categories || form.categories.length === 0 ||
      !form.useCases || form.useCases.length === 0 ||
      !form.bestFor || form.bestFor.length === 0 ||
      !form.platforms || form.platforms.length === 0 ||
      !form.tech_stack || form.tech_stack.length === 0
    );

    // Use urlOverride if available, otherwise fall back to form.link
    const linkValue = urlOverride || form.link;

    // Always fetch logos if we have a link and name, regardless of other content
    const shouldFetchLogos = !contentOnly && linkValue && (!form.logos || form.logos.length === 0);

    console.log('Should fetch checks:', { shouldFetchContent, shouldFetchCategoriesAndBestFor, shouldFetchLogos });

    // START DEBUG
    console.log('Form state before fetchRemainingData:', {
      tagline: form.tagline,
      tagline_detailed: form.tagline_detailed,
      description: form.description
    });
    // END DEBUG

    // Only proceed if we have a valid link
    if (!linkValue || linkValue.trim() === '') {
      console.log('No link provided or link is empty, returning early');
      Object.keys(loadingStates).forEach(k => loadingStates[k] = false);
      globalFormState.isLoading.value = false;
      return;
    }

    if (shouldFetchContent) {
      loadingStates.description = true;
      extractionErrors.tagline = '';
      extractionErrors.description = '';
      console.log('Setting description loading state to true');
    }
    if (shouldFetchCategoriesAndBestFor) {
      loadingStates.categories = true;
      loadingStates.bestFor = true;
      extractionErrors.categories = '';
      extractionErrors.useCases = '';
      extractionErrors.bestFor = '';
      console.log('Setting categories and bestFor loading states to true');
    }
    if (shouldFetchLogos) {
      loadingStates.logos = true;
      extractionErrors.logos = '';
      console.log('Setting logos loading state to true');
    }

    try {
      if (!globalFormState.loadingStartedAt.value) {
        beginAutofillProgress(
          'Preparing detailed analysis...',
          35,
          'fullAutofill'
        );
      }

      const nameValue = form.name || '';
      const taglineValue = form.tagline || '';

      console.log('Making API call to /api/process-url-stream with:', {
        url: linkValue,
        name: nameValue,
        tagline: taglineValue,
        fetch_content: shouldFetchContent,
      });

      updateAutofillProgress('Connecting for detailed analysis...', 35, 'Reading website content');

      const data = await processUrlStreamRequest({
        url: linkValue,
        name: nameValue,
        tagline: taglineValue,
        fetchContent: shouldFetchContent,
        additionalResources: form.additional_resources || '',
        signal,
        onProgress: (streamData) => {
          if (signal?.aborted) return;
          receiveReport(streamData, streamData.timing_scope || 'details');
          if (isAdmin.value && streamData.report_entry) {
            globalFormState.loadingMessage.value = `${streamData.report_entry.stage}: ${streamData.report_entry.message}`;
            autofillNextMessage.value = '';
          }
          if (streamData.data?.error) addReport(streamData.data.error, 'error');
          if (isAdmin.value) useExtractionTimer().record(streamData.timing_scope || 'details', streamData.phase_timings || streamData.data?.phase_timings);
          if (streamData.data) {
            applyAutofillPatch(streamData.data, { forceDescriptionOverwrite, preserveName: true });

            if ((streamData.data.tagline && streamData.data.tagline.trim() !== '') || (streamData.data.tagline_detailed && streamData.data.tagline_detailed.trim() !== '')) {
              loadingStates.name = false;
            }

            if (streamData.data.description && streamData.data.description.trim() !== '') {
              loadingStates.description = false;
            }

            const hasTaxonomyPatch = [
              'categories',
              'useCases',
              'bestFor',
              'pricing',
              'platforms',
              'tech_stacks',
              'suggestedCategories',
              'suggestedUseCases',
            ].some((key) => Object.prototype.hasOwnProperty.call(streamData.data, key));

            if (hasTaxonomyPatch) {
              loadingStates.categories = false;
              loadingStates.bestFor = false;
            }

            if (
              (Array.isArray(streamData.data.logos) && streamData.data.logos.length > 0)
              || (typeof streamData.data.screenshot_url === 'string' && streamData.data.screenshot_url.trim() !== '')
            ) {
              loadingStates.logos = false;
            }
          }

          if (streamData.progress !== undefined && streamData.progress !== null) {
            const isFinalStreamStep = Number(streamData.progress) >= 100;
            if (streamData.data?.error) {
              globalFormState.loadingMessage.value = streamData.message || streamData.data.error;
              return;
            }
            updateAutofillProgress(
              isFinalStreamStep
                ? 'Applying extracted data to the form...'
                : (isAdmin.value ? globalFormState.loadingMessage.value : (streamData.message || globalFormState.loadingMessage.value || 'Analyzing product website...')),
              isFinalStreamStep ? 90 : mapStreamProgressToUi(streamData.progress),
              isFinalStreamStep || isAdmin.value ? '' : (streamData.next_message || '')
            );
          } else if (streamData.message) {
            globalFormState.loadingMessage.value = streamData.message;
            autofillNextMessage.value = streamData.next_message || '';
          }
        }
      });

      signal?.throwIfAborted();
      console.log('fetchRemainingData: Stream finished. Extracted data object:', data);
      console.log('fetchRemainingData: Extracted data object:', data);

      updateAutofillProgress('Applying extracted data to the form...', 91);
      receiveReport(data, 'details');
      applyAutofillPatch(data, { forceDescriptionOverwrite, preserveName: true });

      if (shouldFetchContent) {
        loadingStates.description = false;
        updateAutofillProgress('Applying extracted product copy...', 94);
      }

      if (shouldFetchCategoriesAndBestFor) {
        loadingStates.categories = false;
        loadingStates.bestFor = false;
        updateAutofillProgress('Applying categories, use cases, and pricing...', 97);
      }

      if (!contentOnly) {
        updateAutofillProgress('Finalizing media, links, and logo suggestions...', 99);
      }

      if (shouldFetchLogos) {
        loadingStates.logos = false;
      }

    } catch (error) {
      if (signal?.aborted) return;
      addReport(error.message || 'Detailed extraction failed.', 'error');
      console.error('Error fetching remaining data:', error);
      // Check if it's a timeout error
      const isTimeoutError = error.code === 'ECONNABORTED' || (error.response && error.response.status === 408);

      // Only show error message if this is during active form filling, not during restoration
      if (shouldFetchContent) {
        if (getFieldValidationMessage('tagline')) extractionErrors.tagline = 'Failed to extract taglines.';
        if (getFieldValidationMessage('description')) extractionErrors.description = 'Failed to extract description.';
      }
      if (shouldFetchCategoriesAndBestFor) {
        if (getFieldValidationMessage('categories')) extractionErrors.categories = 'Failed to extract categories.';
        if (getFieldValidationMessage('useCases')) extractionErrors.useCases = 'Failed to extract use cases.';
        extractionErrors.bestFor = 'Failed to extract "best for" labels.';
      }

      if (shouldFetchContent || shouldFetchCategoriesAndBestFor) {
        showErrorMessage.value = true;
        if (isTimeoutError) {
          errorMessage.value = 'Logo extraction timed out. Please try again later.';
        } else {
          errorMessage.value = error.message || 'Failed to fetch additional product data. You can continue filling the form manually.';
        }
      }
      // Still allow the form to continue working even if data fetching fails
      // Make sure to log any specific error for logo extraction to help with debugging
      if (shouldFetchLogos) {
        extractionErrors.logos = 'Failed to extract logos.';
        console.error('Error during logo extraction:', error.message || error);
      }
      finishAutofillRevealState();
    } finally {
      console.log('In finally block, resetting loading states');
      // Always reset the specific loading states that were requested
      // This ensures that even if the API call fails, the loading state is properly reset
      if (shouldFetchContent) {
        loadingStates.description = false;
        console.log('Resetting description loading state to false');
      }
      if (shouldFetchCategoriesAndBestFor) {
        loadingStates.categories = false;
        loadingStates.bestFor = false;
        console.log('Resetting categories and bestFor loading states to false');
      }
      if (shouldFetchLogos) {
        // Always reset the logos loading state if we attempted to fetch logos
        loadingStates.logos = false;
        console.log('Resetting logos loading state to false');
      }
      // Only set the general isLoading to false if no other loading operations are in progress
      // Check if any other loading states are still active
      const anyLoadingActive = Object.values(loadingStates).some(loading => loading === true);
      if (!anyLoadingActive) {
        if (!signal?.aborted) completeAutofillProgress();
        globalFormState.isLoading.value = false;
        globalFormState.loadingTargetProgress.value = 0;
        globalFormState.loadingStartedAt.value = null;
        finishAutofillRevealState();
        console.log('Resetting general isLoading to false');
      }
    }
  };

  const simulateSandboxAutofill = async (signal) => {
    if (globalFormState.isLoading.value) {
      return false;
    }

    const sandboxPayload = buildSandboxAutofillPayload();
    resetAutofillRevealState(true);
    globalFormState.sandboxNotice.value = '';
    globalFormState.urlExistsError.value = false;
    globalFormState.existingProduct.value = null;
    showErrorMessage.value = false;
    errorMessage.value = '';

    loadingStates.name = true;
    loadingStates.description = true;
    loadingStates.categories = true;
    loadingStates.bestFor = true;
    loadingStates.logos = true;

    beginAutofillProgress('Checking website URL...', 5, 'fullAutofill');

    try {
      await delay(260);
      signal?.throwIfAborted();
      form.link = sandboxPayload.link;
      updateAutofillProgress('Fetching product name, tagline, logo, and screenshot...', 10, 'Detailed website analysis');

      await delay(420);
      signal?.throwIfAborted();
      form.name = sandboxPayload.name;
      unlockAutofillGroups('name');
      markAutofillFormReady();
      loadingStates.name = false;
      updateAutofillProgress('Basic metadata received. Preparing detailed analysis...', 30);

      await delay(520);
      signal?.throwIfAborted();
      updateAutofillProgress('Connecting for detailed analysis...', 35, 'Reading website content');

      await delay(420);
      signal?.throwIfAborted();
      form.tagline = sandboxPayload.tagline;
      form.tagline_detailed = sandboxPayload.tagline_detailed;
      form.favicon = sandboxPayload.logos[0];
      unlockAutofillGroups('tagline', 'links');
      updateAutofillProgress('Reading page content and rewriting product summary...', 56);

      await delay(420);
      signal?.throwIfAborted();
      form.description = sandboxPayload.description;
      unlockAutofillGroups('description');
      loadingStates.description = false;
      updateAutofillProgress('Mapping categories, use cases, pricing, and tags...', 74);

      await delay(420);
      signal?.throwIfAborted();
      form.categories = sandboxPayload.categories;
      form.useCases = sandboxPayload.useCases;
      form.platforms = sandboxPayload.platforms;
      form.bestFor = sandboxPayload.bestFor;
      form.pricing = sandboxPayload.pricing;
      form.pricing_page_url = sandboxPayload.pricing_page_url;
      form.x_account = sandboxPayload.x_account;
      form.maker_links = sandboxPayload.maker_links;
      form.additional_resources = sandboxPayload.additional_resources;
      unlockAutofillGroups('taxonomy', 'launch');
      loadingStates.categories = false;
      loadingStates.bestFor = false;
      updateAutofillProgress('Finishing logo and media suggestions...', 92);

      await delay(360);
      signal?.throwIfAborted();
      form.logos = sandboxPayload.logos;
      if (!globalFormState.manualLogoChosen.value) {
        globalFormState.logoPreview.value = sandboxPayload.logos[0];
      }
      if (!globalFormState.manualScreenshotChosen.value) {
        globalFormState.galleryPreviews.value[0] = sandboxPayload.screenshot;
      }
      unlockAutofillGroups('media');
      loadingStates.logos = false;
      completeAutofillProgress();
      globalFormState.isLoading.value = false;
      globalFormState.loadingTargetProgress.value = 0;
      globalFormState.loadingStartedAt.value = null;
      finishAutofillRevealState();
      return true;
    } catch (error) {
      if (signal?.aborted) return false;
      console.error('Sandbox autofill simulation failed:', error);
      showErrorMessage.value = true;
      errorMessage.value = 'Sandbox autofill failed. Please try again.';
      globalFormState.isLoading.value = false;
      globalFormState.loadingTargetProgress.value = 0;
      globalFormState.loadingStartedAt.value = null;
      markAutofillFormReady();
      finishAutofillRevealState();
      stopLoadingAnimation();
      return false;
    } finally {
      Object.keys(loadingStates).forEach((key) => {
        loadingStates[key] = false;
      });
      globalFormState.loadingMessage.value = '';
      globalFormState.loadingProgress.value = 0;
      globalFormState.loadingSessionType.value = null;
    }
  };

  const rewriteProductDescription = async (urlOverride = null, provider = null) => {
    const linkValue = urlOverride || form.link;

    if (!linkValue || linkValue.trim() === '') {
      extractionErrors.description = 'Product URL is required to rewrite the description.';
      return;
    }

    showErrorMessage.value = false;
    extractionErrors.description = '';
    loadingStates.description = true;
    try {
      const draftUuid = await ensureRegenerationDraft();
      if (!draftUuid) {
        throw new Error('The draft must be saved before regenerating.');
      }
      const { data } = await axios.post('/api/generate-description', {
        url: linkValue,
        name: form.name || '',
        additional_resources: form.additional_resources || '',
        draft_uuid: draftUuid,
        ...(isAdmin.value && provider ? { provider } : {}),
      });

      if (typeof data?.description !== 'string' || data.description.trim() === '') {
        throw new Error('The description response was empty.');
      }

      form.description = data.description;
      if (data.ai_provider && data.ai_model) {
        form.description_generation = {
          provider: data.ai_provider,
          provider_label: data.ai_provider_label || data.ai_provider,
          model: data.ai_model,
        };
      }
      if (data.generation_status === 'draft') {
        form.generation_status = 'draft';
        form.generation_noindex = true;
        form.generation_review_required = true;
      }
      applyRegenerationUsage('description', data);
      extractionErrors.description = typeof data.description_notice === 'string'
        ? data.description_notice.trim()
        : '';
    } catch (error) {
      applyRegenerationLimitError('description', error);
      console.error('Error rewriting product description:', error);
      extractionErrors.description = 'Failed to rewrite description.';
      showErrorMessage.value = true;
      errorMessage.value = 'Failed to rewrite the product description. Please try again.';
    } finally {
      loadingStates.description = false;
    }
  };

  const regenerateProductTagline = async (urlOverride = null, provider = null) => {
    const linkValue = urlOverride || form.link;

    if (!linkValue || linkValue.trim() === '') {
      extractionErrors.tagline = 'Product URL is required to regenerate the tagline.';
      return;
    }

    showErrorMessage.value = false;
    extractionErrors.tagline = '';
    loadingStates.tagline = true;

    try {
      const draftUuid = await ensureRegenerationDraft();
      if (!draftUuid) {
        throw new Error('The draft must be saved before regenerating.');
      }
      const descriptionContainer = document.createElement('div');
      descriptionContainer.innerHTML = String(form.description || '');
      const descriptionText = (descriptionContainer.textContent || '').trim();

      const { data } = await axios.post('/api/generate-tagline', {
        url: linkValue,
        name: form.name || '',
        description: (descriptionText || form.tagline || form.name || 'Product website').slice(0, 5000),
        draft_uuid: draftUuid,
        ...(isAdmin.value && provider ? { provider } : {}),
      });

      if (typeof data?.tagline !== 'string' || data.tagline.trim() === '') {
        throw new Error('The tagline response was empty.');
      }

      form.tagline = data.tagline;
      form.tagline_detailed = data.tagline;
      if (data.ai_provider && data.ai_model) {
        form.tagline_generation = {
          provider: data.ai_provider,
          provider_label: data.ai_provider_label || data.ai_provider,
          model: data.ai_model,
        };
      }
      applyRegenerationUsage('tagline', data);
    } catch (error) {
      applyRegenerationLimitError('tagline', error);
      console.error('Error regenerating product tagline:', error);
      extractionErrors.tagline = 'Failed to regenerate tagline.';
      showErrorMessage.value = true;
      errorMessage.value = 'Failed to regenerate the tagline. Please try again.';
    } finally {
      loadingStates.tagline = false;
    }
  };

  const updateForm = async (field, value) => {
    console.log('updateForm called for field:', field, 'with value:', value);
    // Preserve the fromSource field when updating
    const preservedFromSource = form.fromSource;
    form[field] = value;
    // Restore the fromSource field after updating
    if (preservedFromSource) {
      form.fromSource = preservedFromSource;
    }

    // Check URL existence when the link field is updated
    if (field === 'link') {
      console.log('Link field updated, calling checkUrlExists');
      await checkUrlExists();
    }
  };

  const updateFormMultiple = async (updates) => {
    // Preserve the fromSource field if it exists in the current form
    const preservedFromSource = form.fromSource;

    // Update each field individually to ensure reactivity
    Object.keys(updates).forEach(key => {
      if (form.hasOwnProperty(key)) {
        if (Array.isArray(updates[key])) {
          form[key] = [...updates[key]]; // Create a new array to ensure reactivity
        } else {
          form[key] = updates[key];
        }
      }
    });

    // Restore the fromSource field if it was preserved
    if (preservedFromSource) {
      form.fromSource = preservedFromSource;
    }

    // Check URL existence if the link field was updated
    if (updates.link !== undefined) {
      await checkUrlExists();
    }
  };

  const resetForm = () => {
    // Preserve the fromSource when resetting the form
    const preservedFromSource = form.fromSource;
    Object.assign(form, { ...createProductFormState().form });
    form.fromSource = preservedFromSource;
    resetValidationState();
    resetAutofillRevealState(false);
    globalFormState.logoPreview.value = null;
    globalFormState.galleryPreviews.value = [null, null];
    resetManualMediaChoices();
    // Reset URL validation state when form is reset
    globalFormState.urlExistsError.value = false;
    globalFormState.existingProduct.value = null;
    showErrorMessage.value = false;
    syncAdminDirectSubmissionState();
  };

  // Initialize form data
  const initializeFormData = async () => {
    try {
      const [categoriesResponse, techStackResponse] = await Promise.all([
        axios.get('/api/categories'),
        axios.get('/api/tech-stacks')
      ]);

      const element = document.getElementById('product-submit-app');
      const displayData = JSON.parse(element?.getAttribute('data-display-data') || '{}') || {};
      curatedSubmission.value = displayData.id
        ? element?.getAttribute('data-curated-submission') === 'true'
        : Boolean(categoriesResponse.data.curated);
      const categoryOptions = (group, attribute) => {
        const editOptions = displayData.id ? element?.getAttribute(attribute) : null;

        return editOptions ? JSON.parse(editOptions) : (categoriesResponse.data[group] || []);
      };

      globalFormState.allCategories.value = categoryOptions('categories', 'data-regular-categories');
      globalFormState.allUseCases.value = categoryOptions('useCases', 'data-use-case-categories');
      globalFormState.allPlatforms.value = categoryOptions('platforms', 'data-platform-categories');
      globalFormState.allBestFor.value = categoryOptions('bestFor', 'data-best-for-categories');
      globalFormState.allPricing.value = categoryOptions('pricing', 'data-pricing-categories');
      globalFormState.allTechStacks.value = techStackResponse.data;

      if (element) {
        globalFormState.isAdmin.value = element.getAttribute('data-is-admin') === 'true';
        globalFormState.adminSandboxEnabled.value = element.getAttribute('data-admin-sandbox-enabled') !== 'false';
        globalFormState.submissionBgUrl.value = element.getAttribute('data-submission-bg-url') || '';
        globalFormState.premiumLaunchPriceCents.value = parseInt(element.getAttribute('data-premium-launch-price-cents') || '1200', 10) || 1200;
        globalFormState.freeLaunchQueueMonths.value = parseInt(element.getAttribute('data-free-launch-queue-months') || '6', 10) || 0;
        globalFormState.productPublishTime.value = element.getAttribute('data-product-publish-time') || '07:00';
        const plan = new URLSearchParams(window.location.search).get('plan');
        if (!element.dataset.activeDraftId && ['free', 'premium'].includes(plan)) {
          form.submission_type = plan === 'free' ? 'free' : 'paid';
          form.submissionOption = form.submission_type;
          form.badge_opt_in = plan === 'free';
        }
        loadDraftContextFromElement(element);
        form.free_schedule_date = getDefaultFreeScheduleDate(globalFormState.freeLaunchQueueMonths.value);
        syncAdminSandboxAvailability();
        syncAdminDirectSubmissionState();
      }
    } catch (error) {
      console.error('Failed to fetch initial form data:', error);
      showErrorMessage.value = true;
      errorMessage.value = 'Failed to load form options. Some features may not work properly.';
    }

    // Load initial data from the HTML element attributes first (for editing existing products)
    // This ensures that if we're editing an existing product, we load that data first
    await loadInitialDataFromElement();

    // Then load saved data (from session storage) which might override initial data
    // Only load saved data if we're not editing an existing product (to prevent override)
    const element = document.getElementById('product-submit-app');
    if (element) {
      const displayData = element.getAttribute('data-display-data');
      const isAdmin = element.getAttribute('data-is-admin');
      // If we're editing an existing product (either as admin or regular user), don't load saved data as it may override the loaded product data
      if (!displayData) {
        // When we're on a create page (not editing), we should clear any old saved form data to start fresh
        // This prevents users from seeing old data they were previously editing
        productFormService.clearFormData();
        await loadSavedData();
      }
    } else {
      // If element is not available yet, try loading saved data after a short delay
      setTimeout(async () => {
        // If we are on the create page (no display data attributes found even after delay),
        // we should probably NOT restore the ID to prevent switching to "edit" mode inadvertently.
        // However, verifying absence of attributes entirely via getElementById again is safer.
        const el = document.getElementById('product-submit-app');
        if (el && !el.getAttribute('data-display-data')) {
          // We are likely adding a product. Ensure we don't restore a stale ID.
          const saved = productFormService.loadFormData();
          if (saved && saved.id) {
            console.log('Clearing stale ID from saved data for new submission');
            saved.id = null;
            sessionStorage.setItem('productFormData', JSON.stringify(saved));
          }
        }
        await loadSavedData();
      }, 10);
    }

    // Capture query parameters from URL and store them in form data if applicable
    const urlParams = new URLSearchParams(window.location.search);
    const fromParam = urlParams.get('from');
    if (fromParam) {
      form.fromSource = fromParam;
    }
  };

  // Load initial data from HTML element attributes (for editing existing products)
  const loadInitialDataFromElement = async () => {
    // Try to load immediately
    await tryLoadInitialData();

    // If element is not found, set up a MutationObserver to wait for it to be added to the DOM
    if (!document.getElementById('product-submit-app')) {
      const observer = new MutationObserver(async (mutationsList) => {
        for (const mutation of mutationsList) {
          if (mutation.type === 'childList') {
            const element = document.getElementById('product-submit-app');
            if (element) {
              observer.disconnect(); // Stop observing once we find the element
              await tryLoadInitialData();
              return;
            }
          }
        }
      });

      // Start observing
      observer.observe(document.body, {
        childList: true,
        subtree: true
      });
    }
  };

  // Helper function to try loading initial data
  const tryLoadInitialData = async () => {
    const element = document.getElementById('product-submit-app');
    if (element) {
      console.log('Found product-submit-app element, attempting to load initial data');

      // Get data attributes from the element
      const displayData = element.getAttribute('data-display-data');
      const isAdmin = element.getAttribute('data-is-admin');
      const allUseCases = element.getAttribute('data-use-case-categories');
      const allPricing = element.getAttribute('data-pricing-categories');
      const allPlatforms = element.getAttribute('data-platform-categories');
      const selectedUseCaseCategories = element.getAttribute('data-selected-use-case-categories');
      const selectedBestForCategories = element.getAttribute('data-selected-best-for-categories');
      const selectedPlatformCategories = element.getAttribute('data-selected-platform-categories');

      console.log('Data attributes:', { displayData, isAdmin, allUseCases, allPricing, allPlatforms, selectedUseCaseCategories, selectedBestForCategories, selectedPlatformCategories });

      if (displayData) {
        try {
          const initialData = JSON.parse(displayData);
          if (initialData?.draft_uuid) {
            activeDraftId.value = initialData.draft_uuid;
          }
          console.log('Parsed initial data:', initialData);

          // For admin users, always load the original product data regardless of pending edits
          if (isAdmin === 'true') {
            console.log('Loading data for admin user');

            const separatedCategories = splitSelectedCategoryIds(initialData.current_categories || [], {
              useCaseCategories: allUseCases,
              pricingCategories: allPricing,
              platformCategories: allPlatforms,
              selectedUseCaseCategories,
              selectedBestForCategories,
              selectedPlatformCategories,
            });

            console.log('Category IDs - Regular:', separatedCategories.categories, 'UseCases:', separatedCategories.useCases, 'Pricing:', separatedCategories.pricing, 'BestFor:', separatedCategories.bestFor, 'Platforms:', separatedCategories.platforms);

            // Format the logo preview URL if it's a relative path
            let logoUrl = initialData.logo_url || initialData.logo;
            if (logoUrl && !logoUrl.startsWith('http') && !logoUrl.startsWith('/storage')) {
              logoUrl = `/storage/${logoUrl}`;
            }

            // Parse video URL if it's in JSON format
            let parsedVideoUrl = initialData.video_url;
            if (typeof parsedVideoUrl === 'string' && (parsedVideoUrl.startsWith('{') || parsedVideoUrl.startsWith('"'))) {
              try {
                if (parsedVideoUrl.startsWith('"')) {
                  parsedVideoUrl = JSON.parse(parsedVideoUrl);
                }
                const parsed = typeof parsedVideoUrl === 'string' ? JSON.parse(parsedVideoUrl) : parsedVideoUrl;
                if (parsed && typeof parsed === 'object') {
                  if (parsed.embed_url) {
                    parsedVideoUrl = parsed.embed_url;
                  } else if (parsed.url) {
                    parsedVideoUrl = parsed.url;
                  }
                }
              } catch (e) {
                console.error('Error parsing video URL JSON:', e);
                parsedVideoUrl = initialData.video_url;
              }
            }

            // Capture the from parameter if present in URL
            const urlParams = new URLSearchParams(window.location.search);
            const fromParam = urlParams.get('from');

            console.log('Admin logo path:', initialData.logo, 'Preview URL:', logoUrl);

            await updateFormMultiple({
              name: initialData.name || '',
              slug: initialData.slug || '',
              tagline: initialData.tagline || '',
              tagline_detailed: initialData.product_page_tagline || initialData.tagline_detailed || '',
              description: initialData.description || '',
              description_format: initialData.description_format || 'full',
              product_facts: initialData.product_facts || [],
              link: initialData.link || '',
              categories: separatedCategories.categories,
              useCases: separatedCategories.useCases,
              platforms: separatedCategories.platforms,
              bestFor: separatedCategories.bestFor,
              pricing: separatedCategories.pricing,
              tech_stack: (initialData.current_tech_stacks || []).map(id => parseInt(id)),
              video_url: parsedVideoUrl,
              id: initialData.id, // Set the product ID
              additional_resources: initialData.additional_resources || '',
              maker_links: initialData.maker_links || [],
              sell_product: !!initialData.sell_product,
              asking_price: initialData.asking_price,
              pricing_page_url: initialData.pricing_page_url || '',
              hosting_provider: initialData.hosting_provider || '',
              hosting_details: initialData.hosting_details || null,
              domain_registrar: initialData.domain_registrar || '',
              x_account: initialData.x_account,
              fromSource: fromParam || null,
              comparison_overrides_input: initialData.comparison_overrides_input || '',
              alternative_overrides_input: initialData.alternative_overrides_input || '',
              logo: initialData.logo || null,
              favicon: initialData.logo_url || logoUrl || null,
              logos: initialData.logos || [],
              categories_custom: initialData.categories_custom || [],
              useCases_custom: initialData.useCases_custom || [],
              platforms_custom: initialData.platforms_custom || [],
              bestFor_custom: initialData.bestFor_custom || [],
              tech_stack_custom: initialData.tech_stack_custom || [],
            });

            if (logoUrl) {
              globalFormState.logoPreview.value = logoUrl;
              console.log('Set logoPreview to:', globalFormState.logoPreview.value);
            }

            // Populate gallery previews from initial data
            if (initialData.gallery && Array.isArray(initialData.gallery)) {
              const galleryPreviews = [null, null];
              initialData.gallery.forEach((url, index) => {
                if (index < 2) galleryPreviews[index] = url;
              });
              globalFormState.galleryPreviews.value = galleryPreviews;
              console.log('Set galleryPreviews to:', globalFormState.galleryPreviews.value);
            }

            console.log('Updated form with initial data for admin');

            // Set step to 2 to show the form
            globalFormState.step.value = 2;
            globalFormState.isRestored.value = true;
            globalFormState.isMounted.value = true;
            console.log('Set step to 2 for admin user editing');
          } else {
            console.log('Loading data for regular user');
            console.log('Initial data:', initialData);
            console.log('All use case categories (raw):', allUseCases);
            console.log('All pricing categories (raw):', allPricing);
            console.log('Selected use case categories (raw):', selectedUseCaseCategories);
            console.log('Selected best for categories (raw):', selectedBestForCategories);

            // Format the logo preview URL if it's a relative path
            let logoUrl = initialData.logo_url || initialData.logo;
            if (logoUrl && !logoUrl.startsWith('http') && !logoUrl.startsWith('/storage')) {
              logoUrl = `/storage/${logoUrl}`;
            }

            const separatedCategories = splitSelectedCategoryIds(initialData.current_categories || [], {
              useCaseCategories: allUseCases,
              pricingCategories: allPricing,
              platformCategories: allPlatforms,
              selectedUseCaseCategories,
              selectedBestForCategories,
              selectedPlatformCategories,
            });

            console.log('All category IDs:', initialData.current_categories || []);
            console.log('Separated category IDs:', separatedCategories);

            // Parse video URL if it's in JSON format
            let parsedVideoUrl = initialData.video_url;
            if (typeof parsedVideoUrl === 'string' && (parsedVideoUrl.startsWith('{') || parsedVideoUrl.startsWith('"'))) {
              try {
                if (parsedVideoUrl.startsWith('"')) {
                  parsedVideoUrl = JSON.parse(parsedVideoUrl);
                }
                const parsed = typeof parsedVideoUrl === 'string' ? JSON.parse(parsedVideoUrl) : parsedVideoUrl;
                if (parsed && typeof parsed === 'object') {
                  if (parsed.embed_url) {
                    parsedVideoUrl = parsed.embed_url;
                  } else if (parsed.url) {
                    parsedVideoUrl = parsed.url;
                  }
                }
              } catch (e) {
                console.error('Error parsing video URL JSON:', e);
                parsedVideoUrl = initialData.video_url;
              }
            }

            // Capture the from parameter if present in URL
            const urlParams = new URLSearchParams(window.location.search);
            const fromParam = urlParams.get('from');

            const formUpdates = {
              name: initialData.name || '',
              slug: initialData.slug || '',
              tagline: initialData.tagline || '',
              tagline_detailed: initialData.product_page_tagline || initialData.tagline_detailed || '',
              description: initialData.description || '',
              description_format: initialData.description_format || 'full',
              product_facts: initialData.product_facts || [],
              link: initialData.link || '',
              categories: separatedCategories.categories,
              useCases: separatedCategories.useCases,
              platforms: separatedCategories.platforms,
              bestFor: separatedCategories.bestFor,
              pricing: separatedCategories.pricing,
              tech_stack: (initialData.current_tech_stacks || []).map(id => parseInt(id)),
              video_url: parsedVideoUrl,
              id: initialData.id, // Set the product ID
              additional_resources: initialData.additional_resources || '',
              maker_links: initialData.maker_links || [],
              sell_product: !!initialData.sell_product,
              asking_price: initialData.asking_price,
              pricing_page_url: initialData.pricing_page_url || '',
              hosting_provider: initialData.hosting_provider || '',
              hosting_details: initialData.hosting_details || null,
              domain_registrar: initialData.domain_registrar || '',
              x_account: initialData.x_account,
              fromSource: fromParam || null,
              comparison_overrides_input: initialData.comparison_overrides_input || '',
              alternative_overrides_input: initialData.alternative_overrides_input || '',
              logo: initialData.logo || null,
              favicon: initialData.logo_url || logoUrl || null,
              logos: initialData.logos || [],
              categories_custom: initialData.categories_custom || [],
              useCases_custom: initialData.useCases_custom || [],
              platforms_custom: initialData.platforms_custom || [],
              bestFor_custom: initialData.bestFor_custom || [],
              tech_stack_custom: initialData.tech_stack_custom || [],
            };

            console.log('Form updates:', formUpdates);

            try {
              await updateFormMultiple(formUpdates);
            } catch (e) {
              console.error('Error updating form with initial data:', e);
            }

            if (logoUrl) {
              globalFormState.logoPreview.value = logoUrl;
            }

            // Populate gallery previews from initial data
            if (initialData.gallery && Array.isArray(initialData.gallery)) {
              const galleryPreviews = [null, null];
              initialData.gallery.forEach((url, index) => {
                if (index < 2) galleryPreviews[index] = url;
              });
              globalFormState.galleryPreviews.value = galleryPreviews;
            }

            // Set step to 2 to show the form ONLY if we have a link (meaning we're editing or restoring)
            if (initialData.link) {
              globalFormState.step.value = 2;
            }
            globalFormState.isRestored.value = true;
            globalFormState.isMounted.value = true;
          }
        } catch (error) {
          console.error('Error parsing initial data from element:', error);
          // Fallback: try to initialize with basic data
          const element = document.getElementById('product-submit-app');
          if (element) {
            const displayData = element.getAttribute('data-display-data');
            const isAdmin = element.getAttribute('data-is-admin');
            const allUseCases = element.getAttribute('data-use-case-categories');
            const allPricing = element.getAttribute('data-pricing-categories');
            const allPlatforms = element.getAttribute('data-platform-categories');
            const selectedUseCaseCategories = element.getAttribute('data-selected-use-case-categories');
            const selectedBestForCategories = element.getAttribute('data-selected-best-for-categories');
            const selectedPlatformCategories = element.getAttribute('data-selected-platform-categories');

            if (displayData) {
              try {
                const initialData = JSON.parse(displayData);
                const separatedCategories = splitSelectedCategoryIds(initialData.current_categories || [], {
                  useCaseCategories: allUseCases,
                  pricingCategories: allPricing,
                  platformCategories: allPlatforms,
                  selectedUseCaseCategories,
                  selectedBestForCategories,
                  selectedPlatformCategories,
                });

                if (isAdmin === 'true') {
                  let parsedVideoUrl = initialData.video_url || '';
                  if (typeof parsedVideoUrl === 'string' && (parsedVideoUrl.startsWith('{') || parsedVideoUrl.startsWith('"'))) {
                    try {
                      if (parsedVideoUrl.startsWith('"')) {
                        parsedVideoUrl = JSON.parse(parsedVideoUrl);
                      }
                      const parsed = typeof parsedVideoUrl === 'string' ? JSON.parse(parsedVideoUrl) : parsedVideoUrl;
                      if (parsed && typeof parsed === 'object') {
                        if (parsed.embed_url) {
                          parsedVideoUrl = parsed.embed_url;
                        } else if (parsed.url) {
                          parsedVideoUrl = parsed.url;
                        }
                      }
                    } catch (e) {
                      console.error('Error parsing video URL JSON in fallback:', e);
                      parsedVideoUrl = initialData.video_url || '';
                    }
                  }

                  // Capture the from parameter if present in URL
                  const urlParams = new URLSearchParams(window.location.search);
                  const fromParam = urlParams.get('from');

                  await updateFormMultiple({
                    name: initialData.name || '',
                    tagline: initialData.tagline || '',
                    tagline_detailed: initialData.product_page_tagline || initialData.tagline_detailed || '',
                    description: initialData.description || '',
                    description_format: initialData.description_format || 'full',
                    product_facts: initialData.product_facts || [],
                    link: initialData.link || '',
                    categories: separatedCategories.categories,
                    useCases: separatedCategories.useCases,
                    platforms: separatedCategories.platforms,
                    bestFor: separatedCategories.bestFor,
                    pricing: separatedCategories.pricing,
                    tech_stack: initialData.current_tech_stacks || [],
                    video_url: parsedVideoUrl,
                    additional_resources: initialData.additional_resources || '',
                    fromSource: fromParam || null,
                    comparison_overrides_input: initialData.comparison_overrides_input || '',
                    alternative_overrides_input: initialData.alternative_overrides_input || '',
                    categories_custom: initialData.categories_custom || [],
                    useCases_custom: initialData.useCases_custom || [],
                    platforms_custom: initialData.platforms_custom || [],
                    bestFor_custom: initialData.bestFor_custom || [],
                    tech_stack_custom: initialData.tech_stack_custom || [],
                  });
                } else {
                  // Capture the from parameter if present in URL
                  const urlParams = new URLSearchParams(window.location.search);
                  const fromParam = urlParams.get('from');

                  await updateFormMultiple({
                    name: initialData.name || '',
                    tagline: initialData.tagline || '',
                    tagline_detailed: initialData.product_page_tagline || initialData.tagline_detailed || '',
                    description: initialData.description || '',
                    description_format: initialData.description_format || 'full',
                    product_facts: initialData.product_facts || [],
                    link: initialData.link || '',
                    categories: separatedCategories.categories,
                    useCases: separatedCategories.useCases,
                    platforms: separatedCategories.platforms,
                    bestFor: separatedCategories.bestFor,
                    pricing: separatedCategories.pricing,
                    tech_stack: initialData.current_tech_stacks || [],
                    video_url: initialData.video_url || '',
                    id: initialData.id, // Set the product ID
                    additional_resources: initialData.additional_resources || '',
                    maker_links: initialData.maker_links || [],
                    sell_product: !!initialData.sell_product,
                    asking_price: initialData.asking_price,
                    pricing_page_url: initialData.pricing_page_url || '',
                    hosting_provider: initialData.hosting_provider || '',
                    hosting_details: initialData.hosting_details || null,
                    domain_registrar: initialData.domain_registrar || '',
                    x_account: initialData.x_account,
                    fromSource: fromParam || null,
                    comparison_overrides_input: initialData.comparison_overrides_input || '',
                    alternative_overrides_input: initialData.alternative_overrides_input || '',
                    logo: initialData.logo || null,
                    favicon: initialData.logo_url || null,
                    categories_custom: initialData.categories_custom || [],
                    useCases_custom: initialData.useCases_custom || [],
                    platforms_custom: initialData.platforms_custom || [],
                    bestFor_custom: initialData.bestFor_custom || [],
                    tech_stack_custom: initialData.tech_stack_custom || [],
                  });
                }
                globalFormState.step.value = 2;
                globalFormState.isRestored.value = true;
                globalFormState.isMounted.value = true;
              } catch (innerError) {
                console.error('Error in fallback parsing:', innerError);
              }
            }
          }
        }
      } else {
        console.log('No displayData found in element attributes');
      }
    } else {
      console.log('product-submit-app element not found');
    }
  };

  // Function to clear saved form data from session storage
  const clearSavedData = () => {
    sessionStorage.removeItem('productFormData');
    console.log('Cleared saved form data from session storage');
  };

  // Load saved data from session storage
  const loadSavedData = async () => {
    // Don't load saved data if we're currently editing an existing product (to prevent override)
    const element = document.getElementById('product-submit-app');
    if (element) {
      const displayData = element.getAttribute('data-display-data');

      // If we're editing an existing product (either as admin or regular user), skip loading saved data
      if (displayData) {
        console.log('Skipping loading saved data because we are editing an existing product');
        return;
      }
    }

    const savedData = productFormService.loadFormData();
    if (savedData) {
      if (savedData.link) {
        await updateFormMultiple(savedData);
        syncAdminSandboxAvailability();
        globalFormState.logoPreview.value = savedData.logoPreview || null;
        globalFormState.galleryPreviews.value = savedData.galleryPreviews
          ? savedData.galleryPreviews.slice(0, 2)
          : [null, null];
        if (savedData.name) {
          globalFormState.step.value = 2;
        }
        // Check for URL existence when loading saved data with a link
        await checkUrlExists();
      }
    }
  };

  // Save form data to session storage
  const saveFormData = () => {
    productFormService.saveFormData(form, globalFormState.logoPreview.value, globalFormState.galleryPreviews.value);
  };

  return {
    step: globalFormState.step,
    currentTab: globalFormState.currentTab,
    isRestored: globalFormState.isRestored,
    isMounted: globalFormState.isMounted,
    isLoading: globalFormState.isLoading,
    submitState: globalFormState.submitState,
    urlExistsError: globalFormState.urlExistsError,
    existingProduct: globalFormState.existingProduct,
    urlMatchesDraft,
    sandboxNotice: globalFormState.sandboxNotice,
    showPreviewModal: globalFormState.showPreviewModal,
    submissionBgUrl: globalFormState.submissionBgUrl,
    premiumLaunchPriceCents: globalFormState.premiumLaunchPriceCents,
    freeLaunchQueueMonths: globalFormState.freeLaunchQueueMonths,
    productPublishTime: globalFormState.productPublishTime,
    canSaveDrafts,
    activeDraftId,
    submissionDrafts,
    draftAutosaveState,
    draftAutosavedAtLabel,
    regenerationRemaining,
    extractionErrors: globalFormState.extractionErrors,
    loadingProgress: globalFormState.loadingProgress,
    loadingMessage: globalFormState.loadingMessage,
    autofillNextMessage,
    extractionReport,
    startExtractionReport,
    loadingStates,
    autofillReveal,
    logoPreview: globalFormState.logoPreview,
    galleryPreviews: globalFormState.galleryPreviews,
    curatedSubmission,
    allCategories: globalFormState.allCategories,
    allUseCases: globalFormState.allUseCases,
    allPlatforms: globalFormState.allPlatforms,
    allBestFor: globalFormState.allBestFor,
    allPricing: globalFormState.allPricing,
    allTechStacks: globalFormState.allTechStacks,
    isAdmin,
    adminSandboxEnabled,
    form,
    sidebarSteps,
    errorMessage,
    showErrorMessage,
    validationErrors,
    validationSummary,
    isUrlInvalid,
    completionPercentage,
    getStarted,
    clearUrlInput,
    goBack,
    goToNextStep,
    submitProduct,
    confirmSubmit,
    closeModal,
    validateForm,
    missingRequiredInputs,
    requiredInputFields,
    extractionIssues,
    fetchInitialData,
    stopAutofill,
    fetchRemainingData,
    simulateSandboxAutofill,
    rewriteProductDescription,
    regenerateProductTagline,
    updateForm,
    updateFormMultiple,
    resetForm,
    initializeFormData,
    loadSavedData,
    saveFormData,
    clearSavedData,
    draftAutosaveSignature,
    scheduleDraftAutosave,
    cancelDraftAutosave,
    checkUrlExists,
    touchField,
    validateField,
    resetValidationState,
    focusField,
    markManualLogoChosen,
    markManualScreenshotChosen,
    resetManualMediaChoices
  };
}
