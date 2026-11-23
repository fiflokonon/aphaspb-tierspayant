<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Pencil, PlayCircle } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import FormField from '@/components/aphaspb/FormField.vue';
import HelpVideoUploader from '@/components/aphaspb/HelpVideoUploader.vue';
import type { AudienceOption } from '@/components/aphaspb/HelpVideoUploader.vue';
import TextInput from '@/components/aphaspb/TextInput.vue';
import ConsoleHeader from '@/layouts/console/ConsoleHeader.vue';

type Video = {
    id: number;
    title: string;
    description: string | null;
    audience: string;
    audienceLabel: string;
    sizeBytes: number;
    streamUrl: string;
    updateUrl: string | null;
    moveUrl: string | null;
    destroyUrl: string | null;
};

const props = defineProps<{
    videos: Video[];
    /** De quoi tenir la liste : l'administration seulement. */
    manage: {
        uploadUrl: string;
        maxSizeBytes: number;
        audiences: AudienceOption[];
    } | null;
}>();

const selectedId = ref<number | null>(props.videos[0]?.id ?? null);

/** Une vidéo retirée ou ajoutée : on garde la sélection si elle existe encore. */
watch(
    () => props.videos,
    (videos) => {
        if (!videos.some((video) => video.id === selectedId.value)) {
            selectedId.value = videos[0]?.id ?? null;
        }
    },
);

const selected = computed(
    () => props.videos.find((video) => video.id === selectedId.value) ?? null,
);

const editing = ref<number | null>(null);
const confirmingDelete = ref<number | null>(null);

const form = useForm({
    title: '',
    description: '' as string | null,
    audience: 'everyone',
});

function edit(video: Video): void {
    editing.value = video.id;
    confirmingDelete.value = null;
    form.clearErrors();
    form.title = video.title;
    form.description = video.description ?? '';
    form.audience = video.audience;
}

function save(video: Video): void {
    if (video.updateUrl === null) {
        return;
    }

    form.patch(video.updateUrl, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
}

function move(video: Video, direction: 'up' | 'down'): void {
    if (video.moveUrl !== null) {
        router.patch(video.moveUrl, { direction }, { preserveScroll: true });
    }
}

function destroy(video: Video): void {
    if (video.destroyUrl !== null) {
        router.delete(video.destroyUrl, {
            preserveScroll: true,
            onFinish: () => (confirmingDelete.value = null),
        });
    }
}
</script>

<template>
    <Head title="Aide" />

    <div class="flex flex-col gap-6">
        <ConsoleHeader title="Aide" />

        <p class="max-w-[720px] text-[14px]/[1.55] text-ink/60">
            Les vidéos de formation à l'utilisation de la plateforme. Choisissez
            une vidéo dans la liste pour la lancer ; vous pouvez avancer ou
            revenir en arrière à tout moment.
        </p>

        <div
            v-if="videos.length === 0"
            class="rounded-[var(--radius-card)] border border-dashed border-ink/[0.15] p-6 text-[14px] text-ink/50"
        >
            Aucune vidéo de formation pour le moment.
        </div>

        <div v-else class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            <section
                v-if="selected"
                class="flex flex-col self-start overflow-hidden rounded-[var(--radius-card)] border border-ink/[0.06] bg-card shadow-[var(--surface-shadow)]"
            >
                <!--
                    :key : changer de vidéo remonte le lecteur, sans quoi le
                    navigateur garde la position de lecture de la précédente.
                    preload="metadata" : la durée s'affiche sans télécharger
                    la vidéo.
                -->
                <video
                    :key="selected.id"
                    :src="selected.streamUrl"
                    controls
                    preload="metadata"
                    playsinline
                    class="aspect-video w-full bg-black"
                ></video>

                <div class="flex flex-col gap-2 p-5">
                    <h2 class="text-[17px] font-bold text-ink">
                        {{ selected.title }}
                    </h2>
                    <p
                        v-if="selected.description"
                        class="text-[13.5px]/[1.55] whitespace-pre-line text-ink/65"
                    >
                        {{ selected.description }}
                    </p>
                </div>
            </section>

            <section class="flex flex-col gap-3" aria-label="Vidéos">
                <article
                    v-for="(video, index) in videos"
                    :key="video.id"
                    class="rounded-[var(--radius-card)] border bg-card shadow-[var(--surface-shadow)]"
                    :class="
                        video.id === selectedId
                            ? 'border-primary'
                            : 'border-ink/[0.06]'
                    "
                >
                    <button
                        type="button"
                        class="flex w-full items-start gap-3 p-4 text-left"
                        :aria-current="
                            video.id === selectedId ? 'true' : undefined
                        "
                        @click="selectedId = video.id"
                    >
                        <PlayCircle
                            :size="20"
                            class="mt-px shrink-0"
                            :class="
                                video.id === selectedId
                                    ? 'text-primary'
                                    : 'text-ink/40'
                            "
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-[14px] font-semibold text-ink"
                            >
                                {{ video.title }}
                            </span>
                            <span
                                v-if="manage"
                                class="mt-1 inline-block rounded-full bg-cream-state px-[10px] py-[3px] text-[12px] font-medium text-ink/70"
                            >
                                {{ video.audienceLabel }}
                            </span>
                        </span>
                    </button>

                    <div
                        v-if="manage && editing !== video.id"
                        class="flex flex-wrap items-center gap-2 border-t border-ink/[0.06] px-4 py-3"
                    >
                        <button
                            type="button"
                            class="grid size-[32px] place-items-center rounded-[10px] border border-ink/[0.13] text-ink/60 disabled:opacity-30"
                            :disabled="index === 0"
                            aria-label="Monter"
                            title="Monter"
                            @click="move(video, 'up')"
                        >
                            <ArrowUp :size="15" />
                        </button>
                        <button
                            type="button"
                            class="grid size-[32px] place-items-center rounded-[10px] border border-ink/[0.13] text-ink/60 disabled:opacity-30"
                            :disabled="index === videos.length - 1"
                            aria-label="Descendre"
                            title="Descendre"
                            @click="move(video, 'down')"
                        >
                            <ArrowDown :size="15" />
                        </button>
                        <button
                            type="button"
                            class="flex h-[32px] items-center gap-1 rounded-[10px] border border-ink/[0.13] px-3 text-[12.5px] font-semibold text-ink/70"
                            @click="edit(video)"
                        >
                            <Pencil :size="14" />
                            Modifier
                        </button>

                        <span class="flex-1"></span>

                        <button
                            v-if="confirmingDelete !== video.id"
                            type="button"
                            class="text-[12.5px] font-semibold text-terracotta-dark"
                            @click="confirmingDelete = video.id"
                        >
                            Retirer
                        </button>
                        <span v-else class="flex items-center gap-2">
                            <button
                                type="button"
                                class="text-[12.5px] font-semibold text-ink/60"
                                @click="confirmingDelete = null"
                            >
                                Garder
                            </button>
                            <button
                                type="button"
                                class="h-[32px] rounded-[10px] bg-terracotta px-3 text-[12.5px] font-bold text-white"
                                @click="destroy(video)"
                            >
                                Retirer la vidéo
                            </button>
                        </span>
                    </div>

                    <form
                        v-if="manage && editing === video.id"
                        class="flex flex-col gap-3 border-t border-ink/[0.06] p-4"
                        @submit.prevent="save(video)"
                    >
                        <FormField label="TITRE" :error="form.errors.title">
                            <TextInput
                                v-model="form.title"
                                :invalid="!!form.errors.title"
                            />
                        </FormField>
                        <FormField
                            label="DESCRIPTION"
                            :error="form.errors.description"
                        >
                            <textarea
                                v-model="form.description"
                                rows="3"
                                maxlength="500"
                                class="w-full rounded-[10px] border-[1.5px] border-ink/[0.13] bg-card px-3 py-2 text-[13px] text-ink outline-none focus:border-gold-mid/[0.55]"
                            ></textarea>
                        </FormField>
                        <FormField
                            label="POUR QUI ?"
                            :error="form.errors.audience"
                        >
                            <select
                                v-model="form.audience"
                                class="h-[46px] w-full rounded-[10px] border-[1.5px] border-ink/[0.13] bg-card px-3 text-[13px] font-medium text-ink outline-none focus:border-gold-mid/[0.55]"
                            >
                                <option
                                    v-for="option in manage.audiences"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                        </FormField>
                        <div class="flex justify-end gap-2">
                            <button
                                type="button"
                                class="h-[36px] rounded-[10px] border border-ink/[0.13] px-3 text-[12.5px] font-semibold text-ink/70"
                                @click="editing = null"
                            >
                                Annuler
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="h-[36px] rounded-[10px] bg-primary px-4 text-[12.5px] font-bold text-primary-foreground disabled:opacity-60"
                            >
                                Enregistrer
                            </button>
                        </div>
                    </form>
                </article>
            </section>
        </div>

        <HelpVideoUploader
            v-if="manage"
            class="max-w-[720px]"
            :upload-url="manage.uploadUrl"
            :max-size-bytes="manage.maxSizeBytes"
            :audiences="manage.audiences"
        />
    </div>
</template>
