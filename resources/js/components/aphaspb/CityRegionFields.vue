<script setup lang="ts">
/**
 * La ville de l'officine, choisie dans la liste fermée, et sa région en
 * lecture seule.
 *
 * La région ne se saisit pas : l'association rattache chaque commune à une
 * région, et le serveur la déduit de la même façon. Partagé par l'inscription
 * et l'écran de modification de l'officine.
 */
import { computed, ref } from 'vue';
import FormField from '@/components/aphaspb/FormField.vue';

const props = defineProps<{
    cities: { name: string; region: string | null }[];
    initialCity: string | null;
    error?: string;
}>();

const city = ref(props.initialCity ?? '');

const region = computed(
    () => props.cities.find((one) => one.name === city.value)?.region ?? null,
);

/**
 * Une officine inscrite avant la liste fermée garde la ville qu'elle avait
 * tapée : sans cette option, le select l'afficherait vide et l'enregistrement
 * suivant échouerait sur une ville que personne n'a touchée.
 */
const legacyCity = computed(() =>
    props.initialCity !== null &&
    props.initialCity !== '' &&
    !props.cities.some((one) => one.name === props.initialCity)
        ? props.initialCity
        : null,
);
</script>

<template>
    <div class="flex flex-col gap-[11px] sm:flex-row sm:gap-[10px]">
        <div class="flex-1">
            <FormField label="VILLE" :error="error">
                <select
                    v-model="city"
                    name="city"
                    data-test="pharmacy-city-select"
                    class="h-[46px] w-full rounded-[10px] border-[1.5px] bg-card px-3 text-[13px] font-medium text-ink transition-shadow outline-none focus:border-gold-mid/[0.55] focus:shadow-[0_0_0_3px_rgb(217_163_37_/_0.13)]"
                    :class="error ? 'border-terracotta' : 'border-ink/[0.13]'"
                >
                    <option value="" disabled>Choisir une ville</option>
                    <option v-if="legacyCity" :value="legacyCity">
                        {{ legacyCity }}
                    </option>
                    <option v-for="c in cities" :key="c.name" :value="c.name">
                        {{ c.name }}
                    </option>
                </select>
            </FormField>
        </div>
        <div class="flex-1">
            <FormField
                label="RÉGION"
                :hint="
                    city !== '' && region === null
                        ? 'Cette ville n’est encore rattachée à aucune région.'
                        : undefined
                "
            >
                <p
                    class="flex h-[46px] items-center rounded-[10px] border-[1.5px] border-ink/[0.13] bg-ink/[0.03] px-3 text-[13px] font-medium text-ink/70"
                    aria-live="polite"
                >
                    {{ region ?? '—' }}
                </p>
            </FormField>
        </div>
    </div>
</template>
