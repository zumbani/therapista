<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { ref, watch } from 'vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

const props = defineProps<{ group: NavGroup }>();

const page = usePage();
const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const { state, isMobile, setOpen } = useSidebar();

const isCurrent = (item: NavItem): boolean =>
    item.href
        ? isCurrentUrl(item.href) ||
          (!item.exact &&
              isCurrentOrParentUrl(`${item.within ?? toUrl(item.href)}/`))
        : (item.items ?? []).some(isCurrent);

/** One list is open at a time. The one with the current page opens by itself. */
const opened = ref<string | null>(null);
watch(
    () => page.url,
    () => {
        const current = props.group.items.find(
            (item) => item.items && isCurrent(item),
        );
        opened.value = current?.title ?? opened.value;
    },
    { immediate: true },
);

function toggle(item: NavItem) {
    // The narrow menu has no room for a list, so make it wide first.
    if (state.value === 'collapsed' && !isMobile.value) {
        setOpen(true);
        opened.value = item.title;

        return;
    }

    opened.value = opened.value === item.title ? null : item.title;
}
</script>

<template>
    <SidebarGroup class="px-3 py-1 group-data-[collapsible=icon]:px-2">
        <SidebarGroupLabel
            v-if="group.title"
            class="px-3 text-[0.6875rem] font-semibold tracking-wider text-muted-foreground uppercase"
            >{{ group.title }}</SidebarGroupLabel
        >
        <SidebarMenu>
            <SidebarMenuItem v-for="item in group.items" :key="item.title">
                <template v-if="item.items">
                    <SidebarMenuButton
                        class="h-10 gap-3 px-3 font-medium [&>svg]:size-[1.125rem]"
                        :class="{ 'text-primary': isCurrent(item) }"
                        :tooltip="item.title"
                        :aria-expanded="opened === item.title"
                        @click="toggle(item)"
                    >
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                        <ChevronRight
                            class="ml-auto size-4! transition-transform group-data-[collapsible=icon]:hidden"
                            :class="{ 'rotate-90': opened === item.title }"
                            aria-hidden="true"
                        />
                    </SidebarMenuButton>
                    <SidebarMenuSub
                        v-if="opened === item.title"
                        class="my-1 mr-0 ml-5"
                    >
                        <SidebarMenuSubItem
                            v-for="child in item.items"
                            :key="child.title"
                        >
                            <SidebarMenuSubButton
                                as-child
                                class="h-9 px-3 data-[active=true]:font-medium"
                                :is-active="isCurrent(child)"
                            >
                                <Link
                                    :href="child.href!"
                                    :aria-current="
                                        isCurrentUrl(child.href!)
                                            ? 'page'
                                            : undefined
                                    "
                                    ><span>{{ child.title }}</span
                                    ><span
                                        v-if="child.note"
                                        class="ml-auto text-xs font-medium text-muted-foreground"
                                        >{{ child.note }}</span
                                    ></Link
                                >
                            </SidebarMenuSubButton>
                        </SidebarMenuSubItem>
                    </SidebarMenuSub>
                </template>
                <template v-else>
                    <SidebarMenuButton
                        as-child
                        class="h-10 gap-3 px-3 font-medium [&>svg]:size-[1.125rem]"
                        :is-active="isCurrent(item)"
                        :tooltip="item.title"
                    >
                        <Link
                            :href="item.href!"
                            :aria-current="
                                isCurrentUrl(item.href!) ? 'page' : undefined
                            "
                        >
                            <component :is="item.icon" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                    <SidebarMenuBadge
                        v-if="item.note"
                        class="top-2.5! right-2 text-muted-foreground"
                        >{{ item.note }}</SidebarMenuBadge
                    >
                </template>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
