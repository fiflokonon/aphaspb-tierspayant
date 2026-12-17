<script setup lang="ts">
import { TriangleAlert, X } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { amountInWords } from '@/lib/amountInWords';
import { formatAmount } from '@/lib/fcfa';

/**
 * Le récapitulatif d'une facture, relu avant l'envoi.
 *
 * Téléporté dans <body> : la carte de déclaration garde le `transform` de son
 * animation d'apparition, qui ferait du `position: fixed` une position dans
 * la carte, et non dans la fenêtre. Ses boutons d'envoi et ses cases de
 * confirmation restent rattachés au formulaire par l'attribut `form`
 * (`formId`) : ils partent avec lui, comme s'ils y étaient. Les avertissements (doublon probable, montant inhabituel) ne se
 * franchissent qu'en cochant leur case ; le serveur refuse l'envoi sans elle
 * (SaveDeclarationRequest::validateSafeguards()).
 */
const props = defineProps<{
    /** L'id du <form> de la déclaration, que rejoignent cases et boutons. */
    formId: string;
    insurerName: string;
    periodLabel: string;
    invoiceNumber: number;
    designation: string;
    reference: string;
    amount: number;
    depositedOn: string | null;
    instalments: { amount: number; paidOn: string | null }[];
    statusLabel: string;
    /** Le rang de la facture qui a déjà ce montant et cette date, ou null. */
    duplicateRank: number | null;
    duplicateError?: string;
    /** Le montant habituel, quand celui-ci s'en écarte ; sinon null. */
    unusualTypical: number | null;
    unusualError?: string;
    /** Les autres refus du dernier envoi, à corriger dans le formulaire. */
    otherErrors: string[];
    processing: boolean;
    submitLabel: string;
}>();

const emit = defineEmits<{ close: [] }>();

const confirmDuplicate = ref(false);
const confirmUnusual = ref(false);

const warnsDuplicate = computed(
    () => props.duplicateRank !== null || !!props.duplicateError,
);
const warnsUnusual = computed(
    () => props.unusualTypical !== null || !!props.unusualError,
);

const canConfirm = computed(
    () =>
        !props.processing &&
        (!warnsDuplicate.value || confirmDuplicate.value) &&
        (!warnsUnusual.value || confirmUnusual.value),
);

function formatDay(value: string | null): string {
    return value ? value.split('-').reverse().join('/') : '-';
}

const confirmButton = ref<HTMLButtonElement | null>(null);

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        emit('close');
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    confirmButton.value?.focus();
});

onUnmounted(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div
            class="fixed inset-0 z-[100] flex items-end justify-center bg-ink/40 p-0 sm:items-center sm:p-6"
            @click.self="emit('close')"
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="invoice-recap-title"
                class="max-h-full w-full max-w-[520px] overflow-y-auto rounded-t-[var(--radius-card)] bg-card p-6 shadow-[var(--surface-shadow-raised)] sm:rounded-[var(--radius-card)]"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p
                            class="font-mono font-semibold tracking-[0.14em] text-[var(--text-label)] text-ink/50 uppercase"
                        >
                            Récapitulatif · à vérifier
                        </p>
                        <h2
                            id="invoice-recap-title"
                            class="mt-1 text-[19px]/tight font-bold text-ink"
                        >
                            {{ insurerName }} · facture {{ invoiceNumber }}
                        </h2>
                        <p class="mt-1 text-[var(--text-meta)] text-ink/60">
                            {{ periodLabel }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="rounded-[var(--radius-nav)] p-1 text-ink/50 hover:text-ink"
                        aria-label="Revenir au formulaire"
                        @click="emit('close')"
                    >
                        <X class="size-5" />
                    </button>
                </div>

                <div
                    class="mt-5 rounded-[10px] border-[1.5px] border-ink/[0.13] px-4 py-3"
                >
                    <p
                        class="font-mono text-[10.5px] font-semibold text-ink/50"
                    >
                        MONTANT FACTURÉ
                    </p>
                    <p class="mt-1 text-[24px]/none font-bold text-ink">
                        {{ formatAmount(amount) }}
                        <span class="font-mono text-xs text-ink/50">FCFA</span>
                    </p>
                    <p
                        class="mt-2 text-[13px]/snug text-ink/70 first-letter:uppercase"
                    >
                        {{ amountInWords(amount) }} francs CFA
                    </p>
                </div>

                <dl
                    class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-[13px]"
                >
                    <dt class="text-ink/50">Désignation</dt>
                    <dd class="font-semibold text-ink">
                        {{ designation || '-' }}
                    </dd>

                    <dt class="text-ink/50">Référence</dt>
                    <dd class="font-semibold text-ink">
                        {{ reference || '-' }}
                    </dd>

                    <dt class="text-ink/50">Dépôt</dt>
                    <dd class="font-semibold text-ink">
                        {{ formatDay(depositedOn) }}
                    </dd>

                    <dt class="text-ink/50">Versements</dt>
                    <dd class="font-semibold text-ink">
                        <template v-if="instalments.length === 0"
                            >Aucun</template
                        >
                        <ul v-else>
                            <li
                                v-for="(line, index) in instalments"
                                :key="index"
                            >
                                {{ formatAmount(line.amount) }} FCFA le
                                {{ formatDay(line.paidOn) }}
                            </li>
                        </ul>
                    </dd>

                    <dt class="text-ink/50">Statut</dt>
                    <dd class="font-semibold text-ink">{{ statusLabel }}</dd>
                </dl>

                <div
                    v-if="otherErrors.length > 0"
                    class="mt-4 rounded-[var(--radius-band)] border-[1.5px] border-terracotta px-4 py-3 text-[13px] text-terracotta-dark"
                >
                    <p class="font-semibold">
                        Le dernier envoi a été refusé. À vérifier dans le
                        formulaire :
                    </p>
                    <ul class="mt-1 list-disc pl-5">
                        <li v-for="message in otherErrors" :key="message">
                            {{ message }}
                        </li>
                    </ul>
                </div>

                <label
                    v-if="warnsDuplicate"
                    class="mt-4 flex gap-3 rounded-[var(--radius-band)] border-[1.5px] border-gold-mid/60 px-4 py-3 text-[13px]/snug text-ink"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0 text-gold-dark"
                    />
                    <span class="flex-1">
                        <strong class="block">Doublon possible</strong>
                        {{
                            duplicateError ??
                            `La facture ${duplicateRank} de ce mois a déjà ce montant et cette date de dépôt.`
                        }}
                        <span
                            class="mt-2 flex items-center gap-2 font-semibold"
                        >
                            <input
                                v-model="confirmDuplicate"
                                type="checkbox"
                                :form="formId"
                                name="confirm_duplicate"
                                value="1"
                            />
                            C'est bien une autre facture
                        </span>
                    </span>
                </label>

                <label
                    v-if="warnsUnusual"
                    class="mt-4 flex gap-3 rounded-[var(--radius-band)] border-[1.5px] border-gold-mid/60 px-4 py-3 text-[13px]/snug text-ink"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0 text-gold-dark"
                    />
                    <span class="flex-1">
                        <strong class="block">Montant inhabituel</strong>
                        {{
                            unusualError ??
                            `Vos factures à ${insurerName} tournent autour de ${formatAmount(unusualTypical)} FCFA. Vérifiez qu'il ne manque ou ne s'ajoute pas un zéro.`
                        }}
                        <span
                            class="mt-2 flex items-center gap-2 font-semibold"
                        >
                            <input
                                v-model="confirmUnusual"
                                type="checkbox"
                                :form="formId"
                                name="confirm_unusual_amount"
                                value="1"
                            />
                            Je confirme ce montant
                        </span>
                    </span>
                </label>

                <div class="mt-6 flex flex-col gap-2">
                    <button
                        ref="confirmButton"
                        type="submit"
                        :form="formId"
                        class="h-12 rounded-[13px] bg-primary text-[12px] font-extrabold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!canConfirm"
                    >
                        Confirmer · {{ submitLabel }}
                    </button>

                    <button
                        type="submit"
                        :form="formId"
                        name="then"
                        value="another"
                        class="h-11 rounded-[13px] border-[1.5px] border-ink/[0.13] text-[12px] font-bold text-ink disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!canConfirm"
                    >
                        Confirmer et saisir une autre facture pour
                        {{ insurerName }}
                    </button>

                    <button
                        type="button"
                        class="h-10 text-[12px] font-semibold text-ink/60 hover:text-ink"
                        @click="emit('close')"
                    >
                        Revenir au formulaire
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
