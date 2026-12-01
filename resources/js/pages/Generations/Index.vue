<script setup lang="ts">
import GenerationCard from '@/components/GenerationCard.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Generation, Paginated } from '@/types';
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { Sparkles } from 'lucide-vue-next';
import { computed, watch } from 'vue';

const props = defineProps<{ generations: Paginated<Generation> }>();

const hasActive = computed(() => props.generations.data.some((generation) => !generation.is_terminal));
const { start, stop } = usePoll(2000, { only: ['generations', 'balance'] }, { autoStart: false });

watch(hasActive, (active) => (active ? start() : stop()), { immediate: true });
</script>

<template>
    <Head title="History" />

    <AppLayout :breadcrumbs="[{ title: 'History', href: '/generations' }]">
        <div class="flex flex-col gap-4 p-4">
            <div v-if="generations.data.length === 0" class="flex flex-col items-center gap-4 rounded-xl border border-dashed p-12 text-center">
                <p class="text-muted-foreground">You haven't generated any images yet.</p>
                <Button as-child>
                    <Link :href="route('generations.create')"><Sparkles class="size-4" /> Generate your first image</Link>
                </Button>
            </div>

            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                <GenerationCard v-for="generation in generations.data" :key="generation.id" :generation="generation" />
            </div>

            <nav v-if="generations.last_page > 1" class="flex items-center justify-between text-sm">
                <Button variant="outline" size="sm" :disabled="!generations.prev_page_url" as-child>
                    <Link v-if="generations.prev_page_url" :href="generations.prev_page_url" preserve-scroll>Newer</Link>
                    <span v-else>Newer</span>
                </Button>
                <span class="text-muted-foreground">Page {{ generations.current_page }} of {{ generations.last_page }}</span>
                <Button variant="outline" size="sm" :disabled="!generations.next_page_url" as-child>
                    <Link v-if="generations.next_page_url" :href="generations.next_page_url" preserve-scroll>Older</Link>
                    <span v-else>Older</span>
                </Button>
            </nav>
        </div>
    </AppLayout>
</template>
