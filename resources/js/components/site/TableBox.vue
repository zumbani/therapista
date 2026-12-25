<template>
    <!-- Wide tables scroll inside their own box, so the page never does. -->
    <div class="overflow-x-auto rounded-xl border bg-card" tabindex="0">
        <table
            class="w-full text-left text-sm [&_tbody_tr]:border-t [&_td]:px-4 [&_td]:py-3 [&_td]:align-top [&_th]:px-4 [&_th]:py-3 [&_th]:font-medium [&_th]:whitespace-nowrap [&_thead]:bg-muted/60"
        >
            <slot />
        </table>
    </div>
</template>
