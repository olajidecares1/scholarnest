/*
 * The last safety net that keeps a report card on one A4 page on screen and
 * in print. App\Support\ReportCardFit already picks the density and squeeze
 * from what is on the card; the browser's fonts can still run a few pixels
 * taller than the PDF they were measured from, so if the middle of the card
 * overflows, it is scaled down just enough to fit (never below 80%). A card
 * that fits is untouched.
 *
 * The same few lines are inlined in _report-card.blade.php for pages that
 * load no script bundle (the print page); this covers cards inserted later,
 * as the preview modals do.
 */

const MIN_ZOOM = 0.8;

export function fitReportCard(el) {
    el.style.zoom = '';

    if (!el.clientHeight || el.scrollHeight <= el.clientHeight + 1) {
        return;
    }

    el.style.zoom = String(Math.max(MIN_ZOOM, (el.clientHeight / el.scrollHeight) * 0.995));
}

function watch(el) {
    if (el.dataset.cardFitted) {
        return;
    }

    el.dataset.cardFitted = '1';
    fitReportCard(el);

    // Laid out late (a hidden modal opening) or resized: fit again.
    if ('ResizeObserver' in window) {
        new ResizeObserver(() => fitReportCard(el)).observe(el);
    }
}

export function watchReportCards() {
    const scan = (root) => root.querySelectorAll?.('[data-card-fit]').forEach(watch);

    scan(document);

    new MutationObserver((mutations) => {
        mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => {
            if (node.nodeType === 1) {
                if (node.matches('[data-card-fit]')) {
                    watch(node);
                }

                scan(node);
            }
        }));
    }).observe(document.documentElement, { childList: true, subtree: true });

    document.fonts?.ready.then(() => document.querySelectorAll('[data-card-fit]').forEach(fitReportCard));
    window.addEventListener('beforeprint', () => document.querySelectorAll('[data-card-fit]').forEach(fitReportCard));
}
