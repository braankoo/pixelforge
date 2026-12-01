<script setup lang="ts">
import { Button } from '@/components/ui/button';
import type { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Sparkles } from 'lucide-vue-next';

const page = usePage<SharedData>();
</script>

<template>
    <Head title="Welcome" />

    <div class="flex min-h-screen flex-col items-center justify-center gap-8 bg-background p-6 text-center">
        <div class="flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground">
            <Sparkles class="size-7" />
        </div>
        <div class="max-w-xl space-y-3">
            <h1 class="text-4xl font-semibold tracking-tight">Pixelforge Studio</h1>
            <p class="text-muted-foreground">
                Turn prompts into images. See what each image will cost before you generate it, and pay only for the images that succeed: Pixelforge’s
                price plus 25%.
            </p>
        </div>
        <div class="flex gap-3">
            <template v-if="page.props.auth.user">
                <Button as-child size="lg"><Link :href="route('generations.create')">Start generating</Link></Button>
            </template>
            <template v-else>
                <Button as-child size="lg"><Link :href="route('register')">Create an account</Link></Button>
                <Button as-child size="lg" variant="outline"><Link :href="route('login')">Log in</Link></Button>
            </template>
        </div>
    </div>
</template>
