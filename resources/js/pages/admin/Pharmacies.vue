<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, Phone } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DataTable from '@/components/aphaspb/DataTable.vue';
import DataTableRow from '@/components/aphaspb/DataTableRow.vue';
import FilterSelect from '@/components/aphaspb/FilterSelect.vue';
import Pagination from '@/components/aphaspb/Pagination.vue';
import RegionFilter from '@/components/aphaspb/RegionFilter.vue';
import { useScopeFilter } from '@/composables/useScopeFilter';
import { multiPharmacy } from '@/routes/admin/settings';

type Row = {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    region: string | null;
    phone: { href: string; label: string } | null;
    registeredAt: string | null;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

const props = defineProps<{
    pharmacies: Paginated<Row>;
    total: number;
    cities: string[];
    regions: { id: number; name: string }[];
    filters: {
        city: string | null;
        regions: number[];
        search: string | null;
        perPage: number;
    };
    pageSizes: number[];
    multiPharmacyOwnershipAllowed: boolean;
}>();

const TEMPLATE = '2fr 1.1fr 1.3fr 1.1fr';
const COLUMNS = ['Officine', 'Ville', 'WhatsApp', 'Inscrite le'];

const { city, regions } = useScopeFilter(
    props.filters.city,
    props.filters.regions,
);
const search = ref(props.filters.search ?? '');
const perPage = ref(props.filters.perPage);

const cityOptions = computed(() => [
    { value: null, label: 'Toutes les villes' },
    ...props.cities.map((one) => ({ value: one, label: one })),
]);

function reload(page: number) {
    router.get(
        '/admin/pharmacies',
        {
            city: city.value,
            regions: regions.value,
            search: search.value || null,
            per_page: perPage.value,
            page,
        },
        {
            only: ['pharmacies', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

let timer: ReturnType<typeof setTimeout> | undefined;

// Debounced, and back to page one: the search fires on every keystroke, and a
// narrowed list rarely still has the page the reader was on.
watch([city, regions, search, perPage], () => {
    clearTimeout(timer);
    timer = setTimeout(() => reload(1), 250);
});

function toggleMultiPharmacyOwnership(): void {
    router.patch(
        multiPharmacy.url(),
        { allowed: !props.multiPharmacyOwnershipAllowed },
        { preserveScroll: true },
    );
}

const footer = computed(
    () =>
        `${props.pharmacies.total} officine${props.pharmacies.total > 1 ? 's' : ''} sur ${props.total} inscrite${props.total > 1 ? 's' : ''} · cette liste ne donne accès à aucune déclaration ni à aucun montant`,
);
</script>

<template>
    <Head title="Pharmacies inscrites" />

    <div class="pharmacies-page">
        <!-- =====================================================
             INTRODUCTION + FILTRES
        ====================================================== -->
        <section class="pharmacies-intro">
            <div class="intro-decoration"></div>

            <div class="intro-main">
                <!-- TITRE -->
                <div class="intro-content">
                    <div class="intro-icon">
                        <span>+</span>
                    </div>

                    <div class="intro-text">
                        <h1>Pharmacies inscrites</h1>

                        <span class="intro-period">
                            Officines actuellement enregistrées dans le réseau
                            <template v-if="city !== null">
                                · {{ city }}
                            </template>
                        </span>
                    </div>
                </div>

                <!-- FILTRES -->
                <div class="intro-filters">
                    <!-- RECHERCHE -->
                    <div class="filter-item search-filter">
                        <span class="filter-label"> RECHERCHE </span>

                        <div class="search-box">
                            <span class="search-icon" aria-hidden="true">
                                ⌕
                            </span>

                            <input
                                v-model="search"
                                type="search"
                                placeholder="Rechercher une officine…"
                                aria-label="Rechercher une officine"
                                class="search-input"
                            />

                            <button
                                v-if="search"
                                type="button"
                                class="clear-search"
                                aria-label="Effacer la recherche"
                                @click="search = ''"
                            >
                                ×
                            </button>
                        </div>
                    </div>

                    <!-- VILLE -->
                    <div class="filter-item city-filter-item">
                        <span class="filter-label"> VILLE </span>

                        <div class="city-filter">
                            <!-- 
                            <span
                                class="city-filter-icon"
                                aria-hidden="true"
                            >
                                ●
                            </span> -->

                            <FilterSelect
                                v-model="city"
                                :options="cityOptions"
                                aria-label="Filtrer par ville"
                            />
                        </div>
                    </div>

                    <div class="filter-item">
                        <span class="filter-label"> RÉGIONS </span>

                        <RegionFilter
                            v-model="regions"
                            :regions="props.regions"
                            label=""
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- =====================================================
             CONTENU
        ====================================================== -->
        <div class="pharmacies-body">
            <section
                class="flex flex-col gap-3 rounded-[var(--radius-card)] bg-card p-5 shadow-[var(--surface-shadow)]"
                data-test="multi-pharmacy-setting"
            >
                <h2 class="text-[15px] font-bold text-ink">
                    Officines par titulaire
                </h2>
                <p class="text-[13px]/[1.5] text-ink/60">
                    {{
                        multiPharmacyOwnershipAllowed
                            ? 'Mode multi-officine : un titulaire peut créer plusieurs officines.'
                            : 'Une seule officine par titulaire. Un titulaire qui en possède déjà plusieurs les conserve.'
                    }}
                </p>
                <button
                    type="button"
                    data-test="multi-pharmacy-toggle"
                    class="h-[38px] self-start rounded-[10px] border border-ink/[0.13] px-4 text-[12.5px] font-semibold text-ink/75"
                    @click="toggleMultiPharmacyOwnership"
                >
                    {{
                        multiPharmacyOwnershipAllowed
                            ? 'Revenir à une officine par titulaire'
                            : 'Autoriser plusieurs officines par titulaire'
                    }}
                </button>
            </section>

            <!-- =================================================
                 TABLEAU
            ================================================== -->
            <section class="pharmacies-table-section">
                <div class="section-top-line"></div>

                <div class="table-heading">
                    <div class="table-heading-main">
                        <div class="table-heading-icon">
                            <span>⌘</span>
                        </div>

                        <div>
                            <!-- <span class="section-eyebrow">
                                DÉTAIL DU RÉSEAU
                            </span> -->

                            <h2>Officines du réseau</h2>
                        </div>
                    </div>

                    <!-- STATUT -->
                    <!-- <div class="table-status">

                        <span class="status-dot"></span>

                        Réseau actif

                    </div> -->
                </div>

                <!-- =================================================
                     DATA TABLE
                ================================================== -->
                <DataTable
                    title=""
                    :columns="COLUMNS"
                    :template="TEMPLATE"
                    :footer="footer"
                    class="pharmacies-table"
                >
                    <DataTableRow
                        v-for="row in pharmacies.data"
                        :key="row.id"
                        :template="TEMPLATE"
                        class="pharmacy-row"
                    >
                        <!-- NOM -->
                        <div class="pharmacy-name-cell">
                            <div class="pharmacy-avatar">
                                {{ row.name?.charAt(0)?.toUpperCase() }}
                            </div>

                            <div class="pharmacy-name-content">
                                <Link
                                    :href="`/admin/pharmacies/${row.slug}`"
                                    class="pharmacy-name"
                                    :title="row.name"
                                >
                                    {{ row.name }}
                                </Link>

                                <span class="pharmacy-status">
                                    <span class="mini-status-dot"></span>

                                    Officine inscrite
                                </span>
                            </div>
                        </div>

                        <!-- VILLE -->
                        <div class="city-cell">
                            <span class="city-marker" aria-hidden="true">
                                ●
                            </span>

                            <span>
                                {{ row.city ?? '-' }}
                                <span
                                    v-if="row.region"
                                    class="block text-[12px] font-medium opacity-60"
                                >
                                    {{ row.region }}
                                </span>
                            </span>
                        </div>

                        <!-- WHATSAPP -->
                        <div class="phone-cell">
                            <a
                                v-if="row.phone"
                                :href="row.phone.href"
                                class="phone-link"
                            >
                                <span class="phone-icon">
                                    <Phone
                                        class="size-[13px]"
                                        :stroke-width="2"
                                        aria-hidden="true"
                                    />
                                </span>

                                <span>{{ row.phone.label }}</span>
                            </a>

                            <span
                                v-else
                                class="phone-missing"
                                aria-label="Pas de numéro"
                            >
                                -
                            </span>
                        </div>

                        <!-- DATE -->
                        <div class="date-cell">
                            <span class="date-icon" aria-hidden="true">
                                <CalendarDays
                                    class="size-[13px]"
                                    :stroke-width="2"
                                />
                            </span>

                            <span>
                                {{ row.registeredAt ?? '-' }}
                            </span>
                        </div>
                    </DataTableRow>

                    <!-- =================================================
                         AUCUN RÉSULTAT
                    ================================================== -->
                    <div v-if="!pharmacies.data.length" class="empty-state">
                        <div class="empty-icon">⌕</div>

                        <div class="empty-title">Aucune officine trouvée</div>

                        <p>
                            Aucune officine ne correspond aux critères de
                            recherche sélectionnés.
                        </p>

                        <button
                            v-if="search || city"
                            type="button"
                            class="empty-reset"
                            @click="
                                search = '';
                                city = null;
                            "
                        >
                            Réinitialiser les filtres
                        </button>
                    </div>
                </DataTable>
            </section>

            <!-- =================================================
                 PAGINATION
            ================================================== -->
            <div class="pagination-wrapper">
                <Pagination
                    :page="pharmacies.current_page"
                    :last-page="pharmacies.last_page"
                    :from="pharmacies.from"
                    :to="pharmacies.to"
                    :total="pharmacies.total"
                    noun="officine"
                    :per-page="filters.perPage"
                    :page-sizes="pageSizes"
                    @update:page="reload"
                    @update:per-page="perPage = $event"
                />
            </div>

            <!-- =================================================
                 NOTE
            ================================================== -->
            <div class="pharmacies-footnote">
                <div class="footnote-icon">i</div>

                <p>
                    Les informations affichées correspondent aux officines
                    actuellement enregistrées dans le réseau.
                </p>
            </div>
        </div>
    </div>
</template>

<style scoped>
/* =========================================================
   VARIABLES
   ========================================================= */

.pharmacies-page {
    --page-bg: var(--rv-f8faf9);

    --surface: #ffffff;
    --surface-soft: var(--rv-fbfdfc);

    --muted: var(--rv-788780);
    --muted-light: var(--rv-9da8a3);

    position: relative;

    width: 100%;
    min-height: 100vh;

    color: var(--ink);

    font-family: 'Manrope', sans-serif;
}

/* =========================================================
   INTRODUCTION
   ========================================================= */

.pharmacies-intro {
    position: relative;

    display: flex;
    align-items: center;

    width: 100%;

    margin: 10px 0 25px;

    padding: 22px 24px;

    overflow: hidden;

    border: 1px solid var(--border);

    border-radius: 18px;

    background: linear-gradient(
        110deg,
        #ffffff 0%,
        #ffffff 58%,
        var(--rv-f7fbf9) 100%
    );

    animation: introAppear 0.55s ease both;
}

/* =========================================================
   LIGNE SUPÉRIEURE
   ========================================================= */

.pharmacies-intro::before {
    position: absolute;

    left: 24px;
    right: 24px;

    top: 0;

    height: 2px;

    border-radius: 0 0 4px 4px;

    background: linear-gradient(
        90deg,
        var(--primary),
        var(--rv-2b896d) 70%,
        var(--gold)
    );

    content: '';
}

/* =========================================================
   DÉCORATION
   ========================================================= */

.intro-decoration {
    position: absolute;

    right: -65px;
    top: -95px;

    width: 210px;
    height: 210px;

    border: 1px solid var(--rv-00664c-a07);

    border-radius: 50%;

    pointer-events: none;
}

.intro-decoration::after {
    position: absolute;

    right: 28px;
    bottom: 28px;

    width: 70px;
    height: 70px;

    border-radius: 50%;

    background: var(--primary-soft);

    content: '';
}

/* =========================================================
   INTRO MAIN
   ========================================================= */

.intro-main {
    position: relative;

    z-index: 2;

    display: flex;
    align-items: center;

    width: 100%;

    min-width: 0;

    gap: 34px;
}

/* =========================================================
   TITRE
   ========================================================= */

.intro-content {
    display: flex;
    align-items: center;

    min-width: 285px;

    gap: 15px;
}

.intro-icon {
    width: 48px;
    height: 48px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 14px;

    background: linear-gradient(145deg, var(--primary), var(--primary-dark));

    color: #ffffff;

    font-size: 18px;

    font-weight: 850;
}

.intro-text {
    min-width: 0;
}

.intro-eyebrow {
    display: block;

    margin-bottom: 4px;

    color: var(--primary);

    font-size: 8px;

    font-weight: 850;

    letter-spacing: 0.15em;
}

.intro-text h1 {
    margin: 0;

    color: var(--rv-203a31);

    font-size: 21px;

    font-weight: 800;

    line-height: 1.25;

    letter-spacing: -0.025em;
}

.intro-period {
    display: block;

    margin-top: 4px;

    color: var(--muted);

    font-size: 13px;

    font-weight: 600;
}

/* =========================================================
   FILTRES
   ========================================================= */

.intro-filters {
    display: flex;
    align-items: flex-end;

    flex: 1;

    min-width: 0;

    gap: 12px;

    padding-left: 28px;

    border-left: 1px solid var(--rv-e8eeeb);
}

.filter-item {
    display: flex;
    flex-direction: column;

    flex: 1;

    min-width: 0;

    gap: 5px;
}

.filter-label {
    color: black;

    font-size: 11px;

    /* font-weight: 850; */

    letter-spacing: 0.12em;
}

/* =========================================================
   RECHERCHE
   ========================================================= */

.search-filter {
    flex: 1.4;
}

.search-box {
    position: relative;

    display: flex;
    align-items: center;

    width: 100%;

    height: 39px;

    border: 1px solid var(--border);

    border-radius: 9px;

    background: #ffffff;

    transition:
        border-color 0.2s ease,
        box-shadow 0.2s ease;
}

.search-box:hover {
    border-color: color-mix(in srgb, var(--primary) 25%, var(--border));
}

.search-box:focus-within {
    border-color: color-mix(in srgb, var(--primary) 42%, var(--border));

    box-shadow: 0 0 0 3px var(--rv-00664c-a06);
}

.search-icon {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 35px;

    flex-shrink: 0;

    color: var(--muted);

    font-size: 16px;
}

.search-input {
    width: 100%;
    height: 100%;

    padding: 0 32px 0 0;

    border: none;
    outline: none;

    background: transparent;

    color: var(--ink);

    font-size: 13px;

    font-weight: 600;
}

.search-input::placeholder {
    color: color-mix(in srgb, var(--ink) 38%, transparent);

    font-weight: 500;
}

.search-input::-webkit-search-cancel-button {
    display: none;
}

/* =========================================================
   CLEAR SEARCH
   ========================================================= */

.clear-search {
    position: absolute;

    right: 8px;
    top: 50%;

    width: 20px;
    height: 20px;

    display: flex;
    align-items: center;
    justify-content: center;

    transform: translateY(-50%);

    border: none;

    border-radius: 50%;

    background: var(--primary-soft);

    color: var(--primary-dark);

    font-size: 13px;

    cursor: pointer;

    transition:
        background 0.2s ease,
        color 0.2s ease;
}

.clear-search:hover {
    background: var(--rv-dcefe8);

    color: var(--primary);
}

/* =========================================================
   VILLE
   ========================================================= */

.city-filter-item {
    flex: 0.85;
}

.city-filter {
    position: relative;

    /* display: flex; */
    align-items: center;

    width: 100%;

    height: 39px;

    border: 1px solid var(--border);

    border-radius: 9px;

    background: #ffffff;

    overflow: hidden;

    transition:
        border-color 0.2s ease,
        box-shadow 0.2s ease;
}

.city-filter:hover {
    border-color: color-mix(in srgb, var(--primary) 25%, var(--border));
}

.city-filter-icon {
    position: absolute;

    left: 11px;

    z-index: 2;

    color: var(--primary);

    font-size: 12px;

    pointer-events: none;
}

.city-filter :deep(select) {
    width: 100%;

    height: 100%;

    min-width: 135px;

    padding-left: 27px;
    padding-right: 30px;

    border: none;
    outline: none;

    background: transparent;

    color: var(--ink);

    font-size: 13px;

    /* font-weight: 650; */

    cursor: pointer;
}

/* =========================================================
   BODY
   ========================================================= */

.pharmacies-body {
    display: flex;
    flex-direction: column;

    gap: 14px;

    padding-bottom: 40px;
}

/* =========================================================
   TABLE SECTION
   ========================================================= */

.pharmacies-table-section {
    position: relative;

    width: 100%;

    overflow: hidden;

    border: 1px solid var(--border);

    border-radius: 20px;

    background: var(--surface);

    animation: fadeUp 0.55s ease 0.05s both;
}

/* =========================================================
   LIGNE ACCENT
   ========================================================= */

.section-top-line {
    position: absolute;

    left: 0;
    top: 0;

    width: 100%;
    height: 3px;

    background: linear-gradient(
        90deg,
        var(--primary),
        var(--rv-27856a) 65%,
        var(--gold)
    );
}

/* =========================================================
   TABLE HEADING
   ========================================================= */

.table-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;

    gap: 24px;

    padding: 24px 24px 17px;

    border-bottom: 1px solid var(--border);

    background: linear-gradient(135deg, #ffffff, var(--rv-fbfdfc));
}

.table-heading-main {
    display: flex;
    align-items: center;

    gap: 12px;
}

.table-heading-icon {
    width: 39px;
    height: 39px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 1px solid var(--rv-d9ebe4);

    border-radius: 12px;

    background: var(--primary-soft);

    color: var(--primary);

    font-size: 16px;

    font-weight: 850;
}

.section-eyebrow {
    display: block;

    margin-bottom: 4px;

    color: var(--primary);

    font-size: 8.5px;

    font-weight: 850;

    letter-spacing: 0.16em;
}

.table-heading h2 {
    margin: 0;

    color: var(--ink);

    font-size: 17px;

    font-weight: 800;

    line-height: 1.3;

    letter-spacing: -0.02em;
}

.table-heading p {
    max-width: 720px;

    margin: 7px 0 0;

    color: var(--muted);

    font-size: 11px;

    line-height: 1.55;
}

/* =========================================================
   STATUT
   ========================================================= */

.table-status {
    display: inline-flex;
    align-items: center;

    flex-shrink: 0;

    gap: 7px;

    min-height: 31px;

    padding: 0 11px;

    border: 1px solid var(--rv-dcebe5);

    border-radius: 9px;

    background: var(--primary-soft);

    color: var(--primary-dark);

    font-size: 10px;

    font-weight: 750;

    white-space: nowrap;
}

.status-dot {
    width: 6px;
    height: 6px;

    border-radius: 50%;

    background: var(--primary);
}

/* =========================================================
   TABLE
   ========================================================= */

.pharmacies-table {
    border-radius: 0 0 18px 18px;

    overflow: hidden;
}

/* =========================================================
   PHARMACY
   ========================================================= */

.pharmacy-name-cell {
    display: flex;
    align-items: center;

    gap: 11px;

    min-width: 220px;
}

.pharmacy-avatar {
    width: 36px;
    height: 36px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 1px solid var(--rv-00664c-a12);

    border-radius: 10px;

    background: linear-gradient(145deg, var(--primary-soft), var(--rv-f8fcfa));

    color: var(--primary-dark);

    font-size: 11px;

    font-weight: 850;

    transition:
        transform 0.2s ease,
        box-shadow 0.2s ease;
}

.pharmacy-row:hover .pharmacy-avatar {
    transform: translateY(-1px);

    box-shadow: 0 5px 14px var(--rv-00664c-a1);
}

.pharmacy-name-content {
    min-width: 0;

    display: flex;
    flex-direction: column;

    gap: 3px;
}

.pharmacy-name {
    display: block;

    max-width: 100%;

    overflow: hidden;

    color: var(--ink);

    font-size: 13px;

    font-weight: 750;

    text-overflow: ellipsis;

    white-space: nowrap;
}

/* Le nom ouvre la fiche de l'officine. */
.pharmacy-name:hover {
    color: var(--primary);
}

.pharmacy-status {
    display: inline-flex;
    align-items: center;

    gap: 5px;

    color: var(--muted);

    font-size: 13px;

    font-weight: 550;
}

.mini-status-dot {
    width: 5px;
    height: 5px;

    flex-shrink: 0;

    border-radius: 50%;

    background: var(--primary);

    box-shadow: 0 0 0 3px var(--rv-00664c-a07);
}

/* =========================================================
   VILLE
   ========================================================= */

.city-cell {
    display: flex;
    align-items: center;

    gap: 8px;

    color: color-mix(in srgb, var(--ink) 63%, transparent);

    font-size: 13px;

    font-weight: 600;
}

.city-marker {
    width: 22px;
    height: 22px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;

    background: var(--primary-soft);

    color: var(--primary);

    font-size: 7px;
}

/* =========================================================
   WHATSAPP
   ========================================================= */

.phone-cell {
    display: flex;
    align-items: center;

    min-width: 0;

    font-size: 13px;

    font-weight: 600;
}

.phone-link {
    display: inline-flex;
    align-items: center;

    gap: 8px;

    color: var(--primary);

    text-decoration: none;

    white-space: nowrap;
}

.phone-link:hover {
    color: var(--primary-dark);

    text-decoration: underline;
    text-underline-offset: 3px;
}

.phone-icon {
    width: 22px;
    height: 22px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;

    background: var(--primary-soft);
}

.phone-missing {
    color: var(--muted-light);
}

/* =========================================================
   DATE
   ========================================================= */

.date-cell {
    display: flex;
    align-items: center;

    gap: 8px;

    color: color-mix(in srgb, var(--ink) 60%, transparent);

    font-size: 13px;

    font-weight: 600;
}

.date-icon {
    width: 22px;
    height: 22px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    border-radius: 7px;

    background: var(--rv-00664c-a06);

    color: var(--primary);

    font-size: 12px;
}

/* =========================================================
   EMPTY STATE
   ========================================================= */

.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;

    min-height: 250px;

    padding: 40px 20px;

    border-top: 1px solid color-mix(in srgb, var(--ink) 6%, transparent);

    text-align: center;
}

.empty-icon {
    width: 50px;
    height: 50px;

    display: flex;
    align-items: center;
    justify-content: center;

    margin-bottom: 13px;

    border: 1px solid var(--rv-00664c-a12);

    border-radius: 15px;

    background: var(--primary-soft);

    color: var(--primary);

    font-size: 20px;
}

.empty-title {
    color: var(--ink);

    font-size: 12.5px;

    font-weight: 750;
}

.empty-state p {
    max-width: 390px;

    margin: 6px 0 15px;

    color: var(--muted);

    font-size: 11px;

    line-height: 1.55;
}

.empty-reset {
    height: 34px;

    padding: 0 14px;

    border: 1px solid var(--rv-00664c-a16);

    border-radius: 8px;

    background: #ffffff;

    color: var(--primary-dark);

    font-size: 10.5px;

    font-weight: 700;

    cursor: pointer;

    transition:
        background 0.2s ease,
        border-color 0.2s ease,
        transform 0.2s ease;
}

.empty-reset:hover {
    border-color: var(--rv-00664c-a3);

    background: var(--primary-soft);

    transform: translateY(-1px);
}

/* =========================================================
   PAGINATION
   ========================================================= */

.pagination-wrapper {
    margin-top: 0;

    padding: 0 2px;
}

/* =========================================================
   NOTE
   ========================================================= */

.pharmacies-footnote {
    display: flex;
    align-items: center;

    gap: 10px;

    padding: 11px 14px;

    border: 1px solid var(--border);

    border-radius: 13px;

    background: linear-gradient(105deg, #ffffff, var(--rv-fbfdfc));
}

.footnote-icon {
    width: 19px;
    height: 19px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 50%;

    background: var(--primary-soft);

    color: var(--primary);

    font-size: 9px;

    font-weight: 850;
}

.pharmacies-footnote p {
    margin: 0;

    color: var(--muted);

    font-size: 13px;

    line-height: 1.5;
}

/* =========================================================
   ANIMATIONS
   ========================================================= */

@keyframes introAppear {
    from {
        opacity: 0;
        transform: translateY(7px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* =========================================================
   TABLET
   ========================================================= */

@media (max-width: 1000px) {
    .pharmacies-page {
        padding-left: 6px;
        padding-right: 6px;
    }

    .intro-main {
        gap: 24px;
    }

    .intro-content {
        min-width: 230px;
    }

    .intro-filters {
        padding-left: 20px;
    }
}

/* =========================================================
   TABLET PETIT
   ========================================================= */

@media (max-width: 850px) {
    .intro-main {
        flex-direction: column;

        align-items: stretch;

        gap: 18px;
    }

    .intro-content {
        min-width: 0;
    }

    .intro-filters {
        width: 100%;

        padding-top: 16px;
        padding-left: 0;

        border-top: 1px solid var(--rv-e8eeeb);

        border-left: 0;
    }

    .table-heading {
        flex-direction: column;

        gap: 12px;
    }

    .table-status {
        align-self: flex-start;
    }
}

/* =========================================================
   MOBILE
   ========================================================= */

@media (max-width: 700px) {
    .pharmacies-page {
        padding: 0 4px 50px;
    }

    .pharmacies-intro {
        padding: 20px 17px;

        border-radius: 16px;
    }

    .pharmacies-intro::before {
        left: 17px;
        right: 17px;
    }

    .intro-icon {
        width: 43px;
        height: 43px;

        border-radius: 12px;
    }

    .intro-text h1 {
        font-size: 19px;
    }

    .intro-filters {
        flex-wrap: wrap;
    }

    .filter-item {
        flex: 1 1 calc(50% - 6px);
    }

    .city-filter-item {
        flex-basis: 100%;
    }

    .table-heading {
        padding: 20px 16px 15px;
    }

    .table-heading h2 {
        font-size: 16px;
    }

    .table-heading p {
        font-size: 10.5px;
    }
}

/* =========================================================
   PETIT MOBILE
   ========================================================= */

@media (max-width: 480px) {
    .pharmacies-intro {
        padding: 19px 15px;
    }

    .intro-filters {
        flex-direction: column;

        align-items: stretch;
    }

    .filter-item,
    .city-filter-item {
        width: 100%;

        flex: 1 1 auto;
    }

    .table-heading-main {
        align-items: flex-start;
    }

    .table-heading-icon {
        width: 35px;
        height: 35px;

        border-radius: 10px;
    }

    .section-eyebrow {
        font-size: 7.5px;
    }

    .pharmacy-name-cell {
        min-width: 175px;
    }

    .pharmacy-avatar {
        width: 32px;
        height: 32px;

        border-radius: 9px;
    }

    .pharmacy-name {
        font-size: 13px;
    }

    .city-cell,
    .date-cell {
        font-size: 13px;
    }

    .pharmacies-footnote {
        align-items: flex-start;
    }
}

/* =========================================================
   ACCESSIBILITÉ
   ========================================================= */

@media (prefers-reduced-motion: reduce) {
    .pharmacies-page *,
    .pharmacies-page *::before,
    .pharmacies-page *::after {
        animation-duration: 0.01ms !important;

        animation-iteration-count: 1 !important;

        transition-duration: 0.01ms !important;
    }
}
</style>
