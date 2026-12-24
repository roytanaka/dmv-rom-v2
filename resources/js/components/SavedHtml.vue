<script setup lang="ts">
// Saved HTML that people typed (Posts, Flash Messages, help articles), with the external link
// rule (#1244): each link that leaves the app opens in a new tab and gets the ExternalLinkMark.
// The rule runs when the HTML is shown, so old and imported text gets it too and the database
// does not change. The server sanitises the HTML (HtmlSanitizer, or the help renderer); this
// only sets link attributes and adds the mark, and never builds HTML from a link.
import ExternalLinkMark from '@/components/ExternalLinkMark.vue';
import { isExternalHref } from '@/lib/externalLink';
import { h, onMounted, ref, render, watch } from 'vue';

const props = defineProps<{ html: string }>();

const root = ref<HTMLElement | null>(null);

function markExternalLinks(): void {
    const links = [...(root.value?.querySelectorAll('a[href]') ?? [])].filter((link) =>
        isExternalHref(link.getAttribute('href'), window.location.host),
    );
    if (!links.length) return;

    // One mark, rendered once and copied into each link.
    const holder = document.createElement('div');
    render(h(ExternalLinkMark), holder);

    for (const link of links) {
        link.setAttribute('target', '_blank');
        link.setAttribute('rel', 'noopener noreferrer');
        link.append(holder.firstElementChild!.cloneNode(true));
    }

    render(null, holder);
}

onMounted(markExternalLinks);
// After the patch, when Vue has replaced the HTML and the earlier marks with it.
watch(() => props.html, markExternalLinks, { flush: 'post' });
</script>

<template>
    <div ref="root" v-html="html" />
</template>
