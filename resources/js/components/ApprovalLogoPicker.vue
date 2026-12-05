<template>
    <LogoPickerModal
        :show="Boolean(trigger)"
        :product-name="trigger?.dataset.productName"
        :current-logo="currentLogo"
        :logos="logos"
        :is-loading="action === 'discover'"
        :is-saving="action !== null"
        :search-message="message"
        @close="close"
        @refresh-logos="submit('discover')"
        @upload-logo="file => submit('upload', { logo: file })"
        @select-logo="url => submit('select', { logo_url: url })"
    />
</template>

<script setup>
import { nextTick, ref, shallowRef } from 'vue';
import axios from 'axios';
import LogoPickerModal from './product-submit/LogoPickerModal.vue';

const trigger = shallowRef(null);
const currentLogo = ref('');
const logos = ref([]);
const message = ref('');
const action = ref(null);

function open(button) {
    if (trigger.value) return;

    trigger.value = button;
    currentLogo.value = button.querySelector('img').src;
    logos.value = [];
    message.value = '';
}

function close() {
    if (action.value) return;

    const button = trigger.value;
    trigger.value = null;
    nextTick(() => button?.focus());
}

async function submit(operation, fields = {}) {
    if (action.value || !trigger.value) return;

    const button = trigger.value;
    const body = new FormData();
    body.set('action', operation);
    for (const [key, value] of Object.entries(fields)) {
        body.set(key, value);
    }

    action.value = operation;
    message.value = operation === 'discover' ? '' : 'Saving logo…';
    let saved = false;
    try {
        const { data } = await axios.post(button.dataset.approvalLogoUrl, body, {
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
        });

        if (operation === 'discover') {
            if (!data?.success || !Array.isArray(data.logos)) {
                message.value = 'Could not find logos. Try again.';
                return;
            }

            logos.value = data.logos;
            message.value = data.message;
        } else {
            if (!data?.success || !data.logo_url) {
                message.value = 'Could not update the logo. Try again.';
                return;
            }

            button.querySelector('img').src = data.logo_url;
            const productId = button.closest('[data-product-row]').dataset.productId;
            const detailLogo = document.getElementById(`product-detail-${productId}`)?.querySelector('[data-approval-detail-logo]');
            if (detailLogo) detailLogo.src = data.logo_url;
            saved = true;
        }
    } catch (error) {
        const response = error.response?.data;
        message.value = response?.errors?.logo?.[0] || response?.message || 'Could not update the logo. Try again.';
    } finally {
        action.value = null;
    }

    if (saved) close();
}

defineExpose({ open });
</script>
