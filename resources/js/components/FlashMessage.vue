<script setup lang="ts">
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { CheckCircle2 } from 'lucide-vue-next';

const page = usePage<SharedData>();
</script>

<template>
    <div
        v-if="page.props.flash?.success"
        class="mx-4 mt-4 flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
    >
        <CheckCircle2 class="size-4 shrink-0" />
        {{ page.props.flash.success }}
    </div>
</template>
