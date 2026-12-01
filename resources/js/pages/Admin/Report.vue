<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, CheckCircle2, XCircle } from 'lucide-vue-next';
import { reactive } from 'vue';

interface Money {
    charged: string;
    provider_cost: string;
    profit: string;
}
interface Row extends Money {
    date: string;
    user: { id: number; name: string; email: string };
    generations: number;
}
interface Day extends Money {
    date: string;
    generations: number;
    pixelforge_generations: number | null;
    pixelforge_cost: string | null;
    matches: boolean | null;
}

const props = defineProps<{
    range: { start_date: string; end_date: string };
    rows: Row[];
    days: Day[];
    totals: Money & { generations: number; pixelforge_cost: string | null };
    usageError: string | null;
}>();

const filters = reactive({ ...props.range });
const apply = () => router.get(route('admin.report'), filters, { preserveState: true });
</script>

<template>
    <Head title="Admin report" />

    <AppLayout :breadcrumbs="[{ title: 'Admin report', href: '/admin/report' }]">
        <div class="flex flex-col gap-6 p-4">
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
                <div class="grid gap-1">
                    <Label for="start">From (UTC)</Label>
                    <Input id="start" v-model="filters.start_date" type="date" />
                </div>
                <div class="grid gap-1">
                    <Label for="end">To (UTC)</Label>
                    <Input id="end" v-model="filters.end_date" type="date" />
                </div>
                <Button type="submit">Apply</Button>
                <p class="text-xs text-muted-foreground">
                    Generations count on the UTC day they completed — the same way Pixelforge bills them in <code>/v1/usage</code>.
                </p>
            </form>

            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border p-4">
                    <p class="text-xs text-muted-foreground">Credit spend (charged to users)</p>
                    <p class="text-xl font-semibold tabular-nums">{{ totals.charged }}</p>
                </div>
                <div class="rounded-xl border p-4">
                    <p class="text-xs text-muted-foreground">Provider cost (our records)</p>
                    <p class="text-xl font-semibold tabular-nums">{{ totals.provider_cost }}</p>
                </div>
                <div class="rounded-xl border p-4">
                    <p class="text-xs text-muted-foreground">Provider cost (Pixelforge /v1/usage)</p>
                    <p class="text-xl font-semibold tabular-nums">{{ totals.pixelforge_cost ?? '—' }}</p>
                </div>
                <div class="rounded-xl border p-4">
                    <p class="text-xs text-muted-foreground">Profit</p>
                    <p class="text-xl font-semibold tabular-nums">{{ totals.profit }}</p>
                </div>
            </section>

            <div v-if="usageError" class="flex gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100">
                <AlertTriangle class="size-4 shrink-0" /> {{ usageError }}
            </div>

            <section>
                <h2 class="mb-3 text-lg font-semibold">By day</h2>
                <div class="overflow-x-auto rounded-xl border">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2 font-medium">Date (UTC)</th>
                                <th class="px-4 py-2 text-right font-medium">Generations</th>
                                <th class="px-4 py-2 text-right font-medium">Charged</th>
                                <th class="px-4 py-2 text-right font-medium">Provider cost</th>
                                <th class="px-4 py-2 text-right font-medium">Pixelforge says</th>
                                <th class="px-4 py-2 text-right font-medium">Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="day in days"
                                :key="day.date"
                                class="border-t"
                                :class="{ 'text-muted-foreground': day.generations === 0 && !day.pixelforge_generations }"
                            >
                                <td class="px-4 py-2 tabular-nums">{{ day.date }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ day.generations
                                    }}<span
                                        v-if="day.pixelforge_generations !== null && day.pixelforge_generations !== day.generations"
                                        class="text-red-600"
                                    >
                                        / {{ day.pixelforge_generations }}</span
                                    >
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ day.charged }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ day.provider_cost }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    <span class="inline-flex items-center gap-1">
                                        {{ day.pixelforge_cost ?? '—' }}
                                        <CheckCircle2 v-if="day.matches === true" class="size-4 text-emerald-600" />
                                        <XCircle v-else-if="day.matches === false" class="size-4 text-red-600" />
                                    </span>
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ day.profit }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-lg font-semibold">By day and user</h2>
                <div class="overflow-x-auto rounded-xl border">
                    <table class="w-full text-sm">
                        <thead class="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th class="px-4 py-2 font-medium">Date (UTC)</th>
                                <th class="px-4 py-2 font-medium">User</th>
                                <th class="px-4 py-2 text-right font-medium">Generations</th>
                                <th class="px-4 py-2 text-right font-medium">Charged</th>
                                <th class="px-4 py-2 text-right font-medium">Provider cost</th>
                                <th class="px-4 py-2 text-right font-medium">Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="rows.length === 0">
                                <td colspan="6" class="px-4 py-6 text-center text-muted-foreground">No completed generations in this range.</td>
                            </tr>
                            <tr v-for="row in rows" :key="`${row.date}-${row.user.id}`" class="border-t">
                                <td class="px-4 py-2 tabular-nums">{{ row.date }}</td>
                                <td class="px-4 py-2">
                                    {{ row.user.name }} <span class="text-muted-foreground">{{ row.user.email }}</span>
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ row.generations }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ row.charged }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ row.provider_cost }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ row.profit }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
