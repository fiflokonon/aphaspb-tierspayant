<script setup lang="ts">
import { Building2 } from '@lucide/vue';
import { computed } from 'vue';
import { useConsoleShell } from '@/composables/useConsoleShell';

const { account } = useConsoleShell();

const space = computed(() => {
    const pharmacy = account.value?.pharmacy ?? null;

    if (pharmacy !== null) {
        return {
            name: pharmacy.name,
            complement: pharmacy.city,
        };
    }

    if (account.value?.administrator === true) {
        return {
            name: 'Espace administrateur',
            complement: 'Réseau des officines',
        };
    }

    return null;
});
</script>

<template>
    <div v-if="space" class="space-chip" data-test="console-space-chip">
        <span class="space-icon" aria-hidden="true">
            <Building2 />
        </span>

        <span class="space-content">
            <span class="space-label">Espace de travail</span>

            <span class="space-name" data-test="console-space-name">
                {{ space.name }}
            </span>

            <span v-if="space.complement" class="space-city">
                {{ space.complement }}
            </span>
        </span>
    </div>
</template>

<style scoped>
.space-chip {
    display: inline-flex;
    align-items: center;
    gap: 10px;

    min-width: 0;
    max-width: 280px;

    padding: 8px 12px;

    border: 1px solid var(--rv-e2ebe6);
    border-radius: 10px;

    background: var(--rv-f7faf8);

    font-family: 'Manrope', sans-serif;

    color: var(--rv-17372d);

    transition: all 0.2s ease;
}

.space-chip:hover {
    background: var(--rv-f1f7f4);
    border-color: var(--rv-cfe0d8);
}

.space-dot {
    flex-shrink: 0;

    width: 7px;
    height: 7px;

    border-radius: 50%;

    background: var(--rv-00664c);

    box-shadow: 0 0 0 4px var(--rv-00664c-a08);
}

.space-name {
    overflow: hidden;

    font-size: 12px;
    font-weight: 700;

    color: var(--rv-17372d);

    white-space: nowrap;
    text-overflow: ellipsis;
}

.space-complement {
    flex-shrink: 0;

    font-size: 11px;
    font-weight: 500;

    color: var(--rv-7a8983);
}

/* Icône */

.space-icon {
    display: flex;
    align-items: center;
    justify-content: center;

    flex-shrink: 0;

    width: 34px;
    height: 34px;

    border-radius: 9px;

    background: var(--rv-00664c);
    color: #ffffff;
}

.space-icon svg {
    width: 17px;
    height: 17px;
}

/* Contenu */

.space-content {
    display: flex;
    flex-direction: column;

    min-width: 0;

    line-height: 1.15;
}

/* Petit libellé */

.space-label {
    margin-bottom: 3px;

    font-size: 9px;
    font-weight: 700;

    letter-spacing: 0.1em;
    text-transform: uppercase;

    color: var(--rv-6b7d76);
}

/* Nom de l'officine */

/* Ville */

.space-city {
    margin-top: 3px;

    font-size: 11px;
    font-weight: 500;

    color: var(--rv-71827c);
}

/* Version utilisée dans le bandeau vert */

/*
  Pas de `display` ici : c'est l'en-tête qui décide si la puce du bandeau vert
  s'affiche (sous 1024 px seulement). Un `display` sur deux classes écrasait
  son `display: none` et faisait apparaître, sur bureau, ce texte blanc sur
  fond clair.
*/
.space-chip.on-band {
    max-width: 100%;

    padding: 0;

    border: 0;

    background: transparent;

    box-shadow: none;

    color: #ffffff;
}

.space-chip.on-band:hover {
    background: transparent;
    border-color: transparent;
    box-shadow: none;
}

.space-chip.on-band .space-icon {
    width: 30px;
    height: 30px;

    background: rgb(255 255 255 / 0.14);
    color: #ffffff;
}

.space-chip.on-band .space-label {
    color: rgb(255 255 255 / 0.65);
}

/*
  Le bandeau vert fait 343 px : un nom long y passe à la ligne plutôt que
  d'être amputé par l'ellipse du bandeau supérieur.
*/
.space-chip.on-band .space-name {
    overflow: visible;

    color: #ffffff;

    white-space: normal;
}

.space-chip.on-band .space-city {
    color: rgb(255 255 255 / 0.7);
}

/* Mobile */

@media (max-width: 640px) {
    .space-chip {
        max-width: 100%;
        padding: 8px 12px 8px 9px;
    }

    .space-icon {
        width: 31px;
        height: 31px;
    }

    .space-name {
        font-size: 12px;
    }

    .space-city {
        font-size: 10px;
    }
}
</style>
