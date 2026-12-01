<script setup lang="ts">
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Paginated, SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { CreditCard } from 'lucide-vue-next';

interface Entry {
    id: number;
    type: 'purchase' | 'hold' | 'release' | 'charge';
    amount: string;
    is_credit: boolean;
    generation: { id: string; prompt: string } | null;
    created_at: string;
}

const props = defineProps<{ packs: number[]; purchaseId: string; entries: Paginated<Entry> }>();
const page = usePage<SharedData>();

const form = useForm({ pack: 0, purchase_id: props.purchaseId });

const buy = (pack: number) => {
    form.pack = pack;
    form.purchase_id = props.purchaseId;
    form.post(route('credits.store'), { preserveScroll: true });
};

const typeLabels: Record<Entry['type'], string> = {
    purchase: 'Credits purchased',
    hold: 'Reserved for generation',
    release: 'Reservation released',
    charge: 'Generation charged',
};
</script>

<template>
    <Head title="Credits" />

    <AppLayout :breadcrumbs="[{ title: 'Credits', href: '/credits' }]">
        <div class="flex flex-col gap-6 p-4">
            <section
                class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-6 dark:border-sidebar-border sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <p class="text-sm text-muted-foreground">Available balance</p>
                    <p class="text-4xl font-semibold tabular-nums">{{ page.props.balance?.formatted }}</p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Credits are US dollars. Running generations hold their maximum price until they finish.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button v-for="pack in packs" :key="pack" :disabled="form.processing" @click="buy(pack)">
                        <CreditCard class="size-4" /> Buy ${{ pack }}
                    </Button>
                </div>
            </section>
            <p class="-mt-4 text-xs text-muted-foreground">This is a demo: buying credits is free and no payment is taken.</p>

            <section>
                <h2 class="mb-3 text-lg font-semibold">Activity</h2>
                <div class="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2 font-medium">When</th>
                                <th class="px-4 py-2 font-medium">What</th>
                                <th class="px-4 py-2 font-medium">Generation</th>
                                <th class="px-4 py-2 text-right font-medium">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="entries.data.length === 0">
                                <td colspan="4" class="px-4 py-6 text-center text-muted-foreground">No activity yet.</td>
                            </tr>
                            <tr v-for="entry in entries.data" :key="entry.id" class="border-t">
                                <td class="whitespace-nowrap px-4 py-2 text-muted-foreground">{{ new Date(entry.created_at).toLocaleString() }}</td>
                                <td class="px-4 py-2">{{ typeLabels[entry.type] }}</td>
                                <td class="max-w-xs truncate px-4 py-2 text-muted-foreground">{{ entry.generation?.prompt }}</td>
                                <td
                                    class="whitespace-nowrap px-4 py-2 text-right tabular-nums"
                                    :class="entry.is_credit ? 'text-emerald-700 dark:text-emerald-400' : ''"
                                >
                                    {{ entry.is_credit ? '+' : '' }}{{ entry.amount }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav v-if="entries.last_page > 1" class="mt-3 flex justify-between text-sm">
                    <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" class="underline">Newer</Link><span v-else />
                    <Link v-if="entries.next_page_url" :href="entries.next_page_url" class="underline">Older</Link>
                </nav>
            </section>
        </div>
    </AppLayout>
</template>
