<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { AlertTriangle, Loader2, Plus, Sparkles, X } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';

interface Estimate {
    min: string;
    expected: string;
    max: string;
    affordable: boolean;
    tokens: Record<string, { min: number; expected: number; max: number }>;
}

const props = defineProps<{
    options: { sizes: string[]; qualities: string[]; maxReferenceImages: number; maxPromptLength: number };
    initial: { prompt: string; size: string; quality: string; reference_images: string[] } | null;
}>();

const page = usePage<SharedData>();

const form = useForm({
    prompt: props.initial?.prompt ?? '',
    size: props.initial?.size ?? '1024x1024',
    quality: props.initial?.quality ?? 'medium',
    reference_images: props.initial?.reference_images?.length ? [...props.initial.reference_images] : ([] as string[]),
});

const promptLength = computed(() => [...form.prompt].length);
const referenceCount = computed(() => form.reference_images.filter((url) => url.trim() !== '').length);

const estimate = ref<Estimate | null>(null);
const estimateError = ref<string | null>(null);
const estimating = ref(false);

let inFlight: AbortController | null = null;

const fetchEstimate = async () => {
    inFlight?.abort();
    const request = (inFlight = new AbortController());
    estimating.value = true;

    const params = new URLSearchParams({
        prompt_length: String(promptLength.value),
        size: form.size,
        quality: form.quality,
        reference_images: String(Math.min(referenceCount.value, props.options.maxReferenceImages)),
    });

    try {
        const response = await fetch(`${route('generations.estimate')}?${params}`, {
            headers: { Accept: 'application/json' },
            signal: request.signal,
        });
        const body = await response.json().catch(() => null);
        if (request !== inFlight) return;

        estimate.value = response.ok ? body : null;
        estimateError.value = response.ok ? null : (body?.message ?? `Could not calculate the price (HTTP ${response.status}).`);
    } catch {
        if (request !== inFlight) return;
        estimate.value = null;
        estimateError.value = 'Could not calculate the price. Check your connection and try again.';
    } finally {
        if (request === inFlight) estimating.value = false;
    }
};
const refreshEstimate = useDebounceFn(fetchEstimate, 250);

watch([promptLength, () => form.size, () => form.quality, referenceCount, () => page.props.balance?.nanos], refreshEstimate);
onMounted(fetchEstimate);

const tokenLabels: Record<string, string> = {
    input_text_tokens: 'Prompt text',
    input_image_tokens: 'Reference images',
    output_tokens: 'Image output',
    reasoning_tokens: 'Reasoning',
};

const formatRange = (range: { min: number; max: number }) =>
    range.min === range.max ? range.min.toLocaleString() : `${range.min.toLocaleString()}–${range.max.toLocaleString()}`;

const canSubmit = computed(() => form.prompt.trim() !== '' && !form.processing && estimate.value !== null && estimate.value.affordable);

const submit = () => form.post(route('generations.store'));
</script>

<template>
    <Head title="Generate" />

    <AppLayout :breadcrumbs="[{ title: 'Generate', href: '/generate' }]">
        <div class="grid gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <form class="flex flex-col gap-6" @submit.prevent="submit">
                <div class="grid gap-2">
                    <div class="flex items-end justify-between">
                        <Label for="prompt">Prompt</Label>
                        <span class="text-xs tabular-nums text-muted-foreground"
                            >{{ promptLength.toLocaleString() }} / {{ options.maxPromptLength.toLocaleString() }}</span
                        >
                    </div>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="6"
                        :maxlength="options.maxPromptLength"
                        placeholder="A lighthouse on a cliff at dusk, painted in watercolour…"
                        class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    />
                    <InputError :message="form.errors.prompt" />
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-sm font-medium">Size</legend>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="size in options.sizes"
                                :key="size"
                                type="button"
                                size="sm"
                                :variant="form.size === size ? 'default' : 'outline'"
                                @click="form.size = size"
                            >
                                {{ size }}
                            </Button>
                        </div>
                        <InputError :message="form.errors.size" />
                    </fieldset>

                    <fieldset class="grid gap-2">
                        <legend class="mb-2 text-sm font-medium">Quality</legend>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="quality in options.qualities"
                                :key="quality"
                                type="button"
                                size="sm"
                                class="capitalize"
                                :variant="form.quality === quality ? 'default' : 'outline'"
                                @click="form.quality = quality"
                            >
                                {{ quality }}
                            </Button>
                        </div>
                        <InputError :message="form.errors.quality" />
                    </fieldset>
                </div>

                <div class="grid gap-2">
                    <Label
                        >Reference images
                        <span class="font-normal text-muted-foreground">(optional, up to {{ options.maxReferenceImages }})</span></Label
                    >
                    <div v-for="(_, index) in form.reference_images" :key="index" class="flex gap-2">
                        <Input v-model="form.reference_images[index]" type="url" placeholder="https://example.com/image.png" />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove reference image"
                            @click="form.reference_images.splice(index, 1)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <InputError v-for="(error, key) in form.errors" v-show="String(key).startsWith('reference_images')" :key="key" :message="error" />
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="form.reference_images.length >= options.maxReferenceImages"
                            @click="form.reference_images.push('')"
                        >
                            <Plus class="size-4" /> Add reference URL
                        </Button>
                    </div>
                </div>
            </form>

            <aside class="flex flex-col gap-4">
                <div class="rounded-xl border border-sidebar-border/70 p-5 dark:border-sidebar-border">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-medium text-muted-foreground">Estimated cost</h2>
                        <Loader2 v-if="estimating" class="size-4 animate-spin text-muted-foreground" />
                    </div>

                    <template v-if="estimate">
                        <p class="mt-2 text-3xl font-semibold tabular-nums">≈ {{ estimate.expected }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">between {{ estimate.min }} and {{ estimate.max }}</p>

                        <table class="mt-4 w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-muted-foreground">
                                    <th class="pb-1 font-normal">Tokens</th>
                                    <th class="pb-1 text-right font-normal">Count</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(range, type) in estimate.tokens" :key="type">
                                    <td class="py-0.5">{{ tokenLabels[type] ?? type }}</td>
                                    <td class="py-0.5 text-right tabular-nums">{{ formatRange(range) }}</td>
                                </tr>
                            </tbody>
                        </table>

                        <p class="mt-4 text-xs leading-relaxed text-muted-foreground">
                            Pixelforge’s price plus 25%. Prompt-text and reasoning tokens are only known once the image is done, so we reserve
                            <strong class="text-foreground">{{ estimate.max }}</strong> while it runs and then charge the exact amount. Failed
                            generations are free.
                        </p>
                    </template>
                    <div v-else-if="estimateError" class="mt-2 flex items-start gap-2 text-sm text-red-700 dark:text-red-400">
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        <span>
                            {{ estimateError }}
                            <button type="button" class="font-medium underline" @click="fetchEstimate">Retry</button>
                        </span>
                    </div>
                </div>

                <div class="rounded-xl border border-sidebar-border/70 p-5 text-sm dark:border-sidebar-border">
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Your balance</span>
                        <span class="font-semibold tabular-nums">{{ page.props.balance?.formatted }}</span>
                    </div>
                    <div
                        v-if="estimate && !estimate.affordable"
                        class="mt-3 flex gap-2 rounded-md bg-amber-50 p-3 text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <AlertTriangle class="size-4 shrink-0" />
                        <span>
                            You need at least {{ estimate.max }} available to start this generation.
                            <Link :href="route('credits.index')" class="font-medium underline">Buy credits</Link>
                        </span>
                    </div>
                    <InputError class="mt-3" :message="form.errors.credits" />
                </div>

                <Button size="lg" :disabled="!canSubmit" @click="submit">
                    <Loader2 v-if="form.processing" class="size-4 animate-spin" />
                    <Sparkles v-else class="size-4" />
                    Generate
                </Button>
            </aside>
        </div>
    </AppLayout>
</template>
