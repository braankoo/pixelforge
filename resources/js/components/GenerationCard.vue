<script setup lang="ts">
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { Generation } from '@/types';
import { Link } from '@inertiajs/vue3';
import { ImageOff, Loader2, RotateCcw } from 'lucide-vue-next';

defineProps<{ generation: Generation }>();

const statusHint: Record<string, string> = {
    pending: 'Sending to Pixelforge…',
    queued: 'Waiting in Pixelforge’s queue…',
    processing: 'Generating your image…',
};

const formatDate = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : '');
</script>

<template>
    <article class="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 bg-card dark:border-sidebar-border">
        <div class="relative flex aspect-square items-center justify-center bg-muted">
            <a v-if="generation.image_url" :href="generation.image_url" target="_blank" rel="noopener" class="size-full">
                <img :src="generation.image_url" :alt="generation.prompt" class="size-full object-contain" loading="lazy" />
            </a>
            <div v-else-if="generation.image_expired" class="flex flex-col items-center gap-2 p-4 text-center text-sm text-muted-foreground">
                <ImageOff class="size-8" />
                The image link expired (Pixelforge keeps images for 24 hours).
            </div>
            <div v-else-if="!generation.is_terminal" class="flex flex-col items-center gap-2 text-sm text-muted-foreground">
                <Loader2 class="size-8 animate-spin" />
                {{ statusHint[generation.status] }}
            </div>
            <div v-else class="flex flex-col items-center gap-2 p-6 text-center text-sm">
                <ImageOff class="size-8 text-red-500" />
                <p class="font-medium text-red-700 dark:text-red-400">{{ generation.error_message ?? 'The generation failed.' }}</p>
                <p class="text-muted-foreground">You were not charged.</p>
            </div>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div class="flex items-start justify-between gap-2">
                <StatusBadge :status="generation.status" />
                <span class="text-xs text-muted-foreground">{{ formatDate(generation.created_at) }}</span>
            </div>

            <p class="line-clamp-3 text-sm" :title="generation.prompt">{{ generation.prompt }}</p>

            <p class="text-xs text-muted-foreground">
                {{ generation.size }} · {{ generation.quality }} quality
                <template v-if="generation.reference_images.length"> · {{ generation.reference_images.length }} reference image(s)</template>
            </p>

            <dl class="mt-auto grid grid-cols-2 gap-2 rounded-md bg-muted/50 p-3 text-sm">
                <div>
                    <dt class="text-xs text-muted-foreground">Estimated</dt>
                    <dd class="tabular-nums" :title="`Between ${generation.estimate_min} and ${generation.estimate_max}`">
                        ≈ {{ generation.estimate }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Actual cost</dt>
                    <dd class="font-semibold tabular-nums">
                        <template v-if="generation.status === 'succeeded'">{{ generation.charge }}</template>
                        <template v-else-if="generation.status === 'failed'"
                            >$0.00 <span class="font-normal text-muted-foreground">(free)</span></template
                        >
                        <span v-else class="font-normal text-muted-foreground" :title="`${generation.estimate_max} is reserved until it finishes`"
                            >pending</span
                        >
                    </dd>
                </div>
            </dl>

            <Button v-if="generation.status === 'failed'" variant="outline" size="sm" as-child>
                <Link :href="route('generations.create', { from: generation.id })"><RotateCcw class="size-4" /> Try again</Link>
            </Button>
        </div>
    </article>
</template>
