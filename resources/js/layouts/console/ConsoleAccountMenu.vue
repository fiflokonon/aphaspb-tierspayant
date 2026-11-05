<script setup lang="ts">
/**
 * L'identité, les officines et la déconnexion, à toutes les largeurs.
 *
 * Le seul endroit où vivent les actions de compte : le bandeau supérieur le
 * monte à partir de lg, l'en-tête de la barre latérale en dessous. Le pied du
 * rail les portait auparavant, et disparaissait sous 1024 px — on avait alors
 * le nom en haut à droite et la déconnexion en bas à gauche, pour le même
 * compte.
 */
import { Link } from '@inertiajs/vue3';
import { ChevronDown, Store } from '@lucide/vue';
import LogoutLink from '@/components/aphaspb/LogoutLink.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { getInitials } from '@/composables/useInitials';
import type { ConsoleAccount } from '@/types/console';

defineProps<{ account: ConsoleAccount }>();
</script>

<template>
    <DropdownMenu>
        <!--
            Le nom, pas les initiales : c'est la seule trace de l'identité à
            l'écran, et « AH » obligeait à déplier pour savoir qui était
            connecté. L'avatar vient en plus, jamais à la place : c'est le
            repère visuel qu'on s'attend à trouver là, pas une identité. Pas
            d'image — ni Joomla ni la table `users` n'en fournissent — donc
            seulement les initiales, masquées aux lecteurs d'écran qui ont
            déjà le nom juste à côté.

            Le chevron dit que ça s'ouvre : sans lui, le nom se lit comme une
            étiquette, et la déconnexion devient introuvable — c'est le défaut
            qu'on vient de corriger en la sortant du pied du rail.

            `lg:shrink-0` : dans le bandeau supérieur, c'est la puce d'espace
            qui cède la place quand la rangée est trop courte. Le nom d'une
            personne est court et stable, celui d'une officine est long et
            porte déjà son ellipse. Sous lg, la puce n'est pas dans cette
            rangée et le déclencheur doit pouvoir rétrécir.
        -->
        <DropdownMenuTrigger
            class="flex h-9 min-w-0 shrink items-center gap-[6px] rounded-[10px] border border-[rgb(39_79_73_/_0.09)] bg-white/75 px-[10px] text-[13px] font-bold text-ink/75 transition-colors hover:bg-cream-header lg:h-10 lg:shrink-0 lg:text-[14.5px]"
            :aria-label="`Compte de ${account.name}`"
        >
            <Avatar class="-ml-[4px] size-6 lg:size-7" aria-hidden="true">
                <AvatarFallback
                    class="bg-primary text-[10px] font-bold text-primary-foreground lg:text-[11px]"
                >
                    {{ getInitials(account.name) }}
                </AvatarFallback>
            </Avatar>

            <span class="truncate">{{ account.name }}</span>

            <ChevronDown class="size-[15px] shrink-0 opacity-45" />
        </DropdownMenuTrigger>

        <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuLabel class="truncate">
                {{ account.name }}
            </DropdownMenuLabel>

            <template v-if="account.pharmacies.length > 1">
                <DropdownMenuSeparator />

                <div
                    class="px-2 pt-1 font-mono text-[9.5px] font-semibold tracking-[0.06em] text-ink/45"
                >
                    OFFICINE
                </div>

                <Link
                    v-for="pharmacy in account.pharmacies"
                    :key="pharmacy.slug"
                    :href="pharmacy.switchHref"
                    method="post"
                    as="button"
                    type="button"
                    class="flex min-h-[40px] w-full items-center rounded-md px-2 text-left text-[12px] transition-colors"
                    :class="
                        pharmacy.current
                            ? 'bg-primary/[0.10] font-semibold text-ink'
                            : 'font-medium text-ink/[0.62] hover:bg-ink/[0.05]'
                    "
                >
                    <span class="truncate">{{ pharmacy.name }}</span>
                </Link>
            </template>

            <template v-if="account.pharmacy?.editHref">
                <DropdownMenuSeparator />

                <!--
                    Dans un DropdownMenuItem : la coquille persiste d'une page
                    à l'autre, et un simple lien laissait le menu ouvert sur
                    l'écran d'arrivée.
                -->
                <DropdownMenuItem as-child>
                    <Link
                        :href="account.pharmacy.editHref"
                        data-test="edit-pharmacy-link"
                        class="flex min-h-[40px] w-full items-center gap-2 rounded-md px-2 text-[12px] font-medium text-ink/[0.62] transition-colors hover:bg-ink/[0.05]"
                    >
                        <Store
                            class="size-[15px] shrink-0"
                            aria-hidden="true"
                        />
                        <span class="truncate">Informations de l’officine</span>
                    </Link>
                </DropdownMenuItem>
            </template>

            <DropdownMenuSeparator />

            <LogoutLink :href="account.logoutHref" class="mt-1 w-full" />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
