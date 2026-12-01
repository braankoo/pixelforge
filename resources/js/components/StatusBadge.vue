<script setup lang="ts">
import type { GenerationStatus } from '@/types';
import { CheckCircle2, Clock, Loader2, Send, XCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ status: GenerationStatus }>();

const styles: Record<GenerationStatus, { label: string; class: string; icon: unknown; spin?: boolean }> = {
    pending: { label: 'Submitting', class: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200', icon: Send },
    queued: { label: 'Queued', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200', icon: Clock },
    processing: { label: 'Processing', class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200', icon: Loader2, spin: true },
    succeeded: { label: 'Succeeded', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200', icon: CheckCircle2 },
    failed: { label: 'Failed', class: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200', icon: XCircle },
};

const style = computed(() => styles[props.status]);
</script>

<template>
    <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium" :class="style.class">
        <component :is="style.icon" class="size-3.5" :class="{ 'animate-spin': style.spin }" />
        {{ style.label }}
    </span>
</template>
