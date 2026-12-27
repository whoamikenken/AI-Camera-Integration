<template>
    <!-- Table rows variant (intended to render directly inside <tbody>) -->
    <template v-if="variant === 'table'">
        <tr
            v-for="row in rows"
            :key="`skeleton-row-${row}`"
            aria-hidden="true"
            class="animate-pulse motion-reduce:animate-none"
        >
            <td
                v-for="col in columns"
                :key="`skeleton-cell-${row}-${col}`"
                class="px-4 py-3"
            >
                <div v-if="col === 1 && showAvatar" class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                    <div class="space-y-1.5 flex-1">
                        <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-28"></div>
                        <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-16"></div>
                    </div>
                </div>
                <div
                    v-else-if="col === columns"
                    class="h-4 bg-slate-200 dark:bg-slate-700 rounded w-14 ml-auto"
                ></div>
                <div
                    v-else
                    class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded"
                    :class="col % 2 === 0 ? 'w-24' : 'w-16'"
                ></div>
            </td>
        </tr>
    </template>

    <!-- Card grid variant -->
    <div
        v-else-if="variant === 'card'"
        aria-hidden="true"
        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4"
    >
        <div
            v-for="i in rows"
            :key="`skeleton-card-${i}`"
            class="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-2xl p-4 shadow-xs animate-pulse motion-reduce:animate-none space-y-3"
        >
            <div class="flex items-center gap-3">
                <div v-if="showAvatar" class="w-10 h-10 rounded-xl bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                <div class="space-y-1.5 flex-1">
                    <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-2/3"></div>
                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-1/2"></div>
                </div>
            </div>
            <div class="space-y-2">
                <div class="h-3 bg-slate-200 dark:bg-slate-700 rounded w-full"></div>
                <div class="h-3 bg-slate-100 dark:bg-slate-800 rounded w-4/5"></div>
            </div>
        </div>
    </div>

    <!-- List variant -->
    <div
        v-else
        aria-hidden="true"
        class="space-y-2.5"
    >
        <div
            v-for="i in rows"
            :key="`skeleton-list-${i}`"
            class="flex items-center justify-between gap-3 p-3 bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-xl animate-pulse motion-reduce:animate-none"
        >
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <div v-if="showAvatar" class="w-9 h-9 rounded-full bg-slate-200 dark:bg-slate-700 shrink-0"></div>
                <div class="space-y-1.5 flex-1">
                    <div class="h-3.5 bg-slate-200 dark:bg-slate-700 rounded w-36"></div>
                    <div class="h-2.5 bg-slate-100 dark:bg-slate-800 rounded w-24"></div>
                </div>
            </div>
            <div class="h-5 bg-slate-200 dark:bg-slate-700 rounded-full w-16 shrink-0"></div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    variant: {
        type: String,
        default: 'list',
        validator: (v) => ['table', 'card', 'list'].includes(v),
    },
    rows: {
        type: Number,
        default: 5,
    },
    columns: {
        type: Number,
        default: 6,
    },
    showAvatar: {
        type: Boolean,
        default: true,
    },
});
</script>
