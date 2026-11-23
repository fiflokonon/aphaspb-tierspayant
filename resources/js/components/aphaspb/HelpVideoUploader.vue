<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Upload, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import FormField from '@/components/aphaspb/FormField.vue';
import TextInput from '@/components/aphaspb/TextInput.vue';
import {
    laravelHeaders,
    uploadInChunks,
    UploadError,
} from '@/lib/chunkedUpload';
import type { UploadTarget } from '@/lib/chunkedUpload';

export type AudienceOption = { value: string; label: string };

const props = defineProps<{
    uploadUrl: string;
    maxSizeBytes: number;
    audiences: AudienceOption[];
}>();

const title = ref('');
const description = ref('');
const audience = ref(props.audiences[0]?.value ?? 'everyone');
const file = ref<File | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

const errors = ref<Record<string, string>>({});
const failure = ref<string | null>(null);
const received = ref(0);
const uploading = ref(false);

let controller: AbortController | null = null;
let cancelUrl: string | null = null;

const percent = computed(() =>
    file.value === null || file.value.size === 0
        ? 0
        : Math.floor((received.value / file.value.size) * 100),
);

function megabytes(bytes: number): string {
    return `${(bytes / 1024 ** 2).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mo`;
}

function pick(event: Event): void {
    const picked = (event.target as HTMLInputElement).files?.[0] ?? null;

    file.value = picked;
    errors.value = {};
    failure.value = null;

    // Le titre se propose depuis le nom du fichier, à corriger au besoin.
    if (picked !== null && title.value.trim() === '') {
        title.value = picked.name.replace(/\.[^.]+$/, '');
    }
}

function reset(): void {
    title.value = '';
    description.value = '';
    file.value = null;
    received.value = 0;

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

/**
 * Annonce la vidéo, l'envoie par morceaux, puis recharge la liste.
 *
 * Hors de <Form> et de useForm : l'annonce et les morceaux sont des requêtes
 * fetch() qui attendent du JSON, pas des visites Inertia.
 */
async function submit(): Promise<void> {
    if (file.value === null) {
        errors.value = { file_name: 'Choisissez le fichier de la vidéo.' };

        return;
    }

    const headers = laravelHeaders(document.cookie);

    errors.value = {};
    failure.value = null;
    received.value = 0;
    uploading.value = true;
    controller = new AbortController();

    try {
        const response = await fetch(props.uploadUrl, {
            method: 'POST',
            headers: { ...headers, 'Content-Type': 'application/json' },
            body: JSON.stringify({
                title: title.value,
                description: description.value || null,
                audience: audience.value,
                file_name: file.value.name,
                file_size: file.value.size,
            }),
            signal: controller.signal,
        });

        if (response.status === 422) {
            const body = (await response.json()) as {
                errors?: Record<string, string[]>;
            };

            errors.value = Object.fromEntries(
                Object.entries(body.errors ?? {}).map(([key, messages]) => [
                    key,
                    messages[0],
                ]),
            );

            return;
        }

        if (!response.ok) {
            throw new UploadError('L’envoi n’a pas pu commencer.');
        }

        const target = (await response.json()) as UploadTarget & {
            cancelUrl: string;
        };
        cancelUrl = target.cancelUrl;

        await uploadInChunks(file.value, target, {
            headers,
            signal: controller.signal,
            onProgress: (bytes) => (received.value = bytes),
        });

        cancelUrl = null;
        reset();
        router.reload({ only: ['videos'] });
    } catch (error) {
        if (controller.signal.aborted) {
            return;
        }

        failure.value =
            error instanceof UploadError
                ? error.message
                : 'La connexion a été perdue pendant l’envoi. Réessayez.';
        discard();
    } finally {
        uploading.value = false;
        controller = null;
    }
}

/** Abandonne l'envoi en cours : la vidéo à moitié reçue est supprimée. */
function cancel(): void {
    controller?.abort();
    discard();
    received.value = 0;
}

function discard(): void {
    if (cancelUrl === null) {
        return;
    }

    router.delete(cancelUrl, { preserveScroll: true, preserveState: true });
    cancelUrl = null;
}

// Quitter l'écran en plein envoi l'abandonne ; le reste est purgé sous 24 h.
onBeforeUnmount(() => controller?.abort());
</script>

<template>
    <form
        class="flex flex-col gap-4 rounded-[var(--radius-card)] border border-ink/[0.06] bg-card p-5 shadow-[var(--surface-shadow)]"
        @submit.prevent="submit"
    >
        <h2 class="text-[15px] font-bold text-ink">Ajouter une vidéo</h2>

        <FormField
            label="FICHIER (MP4 OU WEBM)"
            :error="errors.file_name ?? errors.file_size"
            :hint="
                file
                    ? `${file.name} · ${megabytes(file.size)}`
                    : `Jusqu'à ${megabytes(maxSizeBytes)}`
            "
        >
            <input
                ref="fileInput"
                type="file"
                accept="video/mp4,video/webm"
                :disabled="uploading"
                class="block w-full text-[13px] text-ink file:mr-3 file:h-[38px] file:rounded-[10px] file:border-0 file:bg-cream-state file:px-4 file:text-[12.5px] file:font-semibold file:text-ink"
                @change="pick"
            />
        </FormField>

        <FormField label="TITRE" :error="errors.title">
            <TextInput
                v-model="title"
                :invalid="!!errors.title"
                placeholder="Déclarer un mois"
            />
        </FormField>

        <FormField
            label="DESCRIPTION (FACULTATIVE)"
            :error="errors.description"
        >
            <textarea
                v-model="description"
                rows="3"
                maxlength="500"
                class="w-full rounded-[10px] border-[1.5px] border-ink/[0.13] bg-card px-3 py-2 text-[13px] text-ink outline-none focus:border-gold-mid/[0.55]"
            ></textarea>
        </FormField>

        <FormField label="POUR QUI ?" :error="errors.audience">
            <select
                v-model="audience"
                class="h-[46px] w-full rounded-[10px] border-[1.5px] border-ink/[0.13] bg-card px-3 text-[13px] font-medium text-ink outline-none focus:border-gold-mid/[0.55]"
            >
                <option
                    v-for="option in audiences"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
        </FormField>

        <div v-if="uploading" class="flex flex-col gap-2" aria-live="polite">
            <div class="h-[6px] overflow-hidden rounded-full bg-cream-state">
                <div
                    class="h-full rounded-full bg-primary transition-[width]"
                    :style="{ width: `${percent}%` }"
                ></div>
            </div>
            <p class="text-[12.5px] text-ink/60">
                Envoi en cours : {{ percent }} %
                <template v-if="file">
                    ({{ megabytes(received) }} sur {{ megabytes(file.size) }})
                </template>
                · gardez cet onglet ouvert.
            </p>
        </div>

        <p v-if="failure" class="text-[13px]/[1.4] text-terracotta-dark">
            {{ failure }}
        </p>

        <div class="flex flex-wrap gap-3">
            <button
                type="submit"
                :disabled="uploading"
                class="flex h-[42px] items-center gap-2 rounded-[12px] bg-primary px-5 text-[12.5px] font-bold text-primary-foreground transition-opacity disabled:opacity-60"
            >
                <Upload :size="16" />
                Envoyer la vidéo
            </button>

            <button
                v-if="uploading"
                type="button"
                class="flex h-[42px] items-center gap-2 rounded-[12px] border border-ink/[0.13] px-4 text-[12.5px] font-semibold text-ink/70"
                @click="cancel"
            >
                <X :size="16" />
                Annuler
            </button>
        </div>
    </form>
</template>
