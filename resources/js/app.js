import './bootstrap';

import Alpine from 'alpinejs';
import ApexCharts from './lazy-apexcharts';
import cbtAttempt from './cbt-attempt';
import { registerDraggableResizable } from './directives/draggable-resizable';
import pageBuilder from './page-builder';
import photoField from './photo-field';
import initPortalInstall from './pwa';
import initOffline from './offline';
import { generateColorScale, normalizeCssColorToHex } from './color-scale';
import { registerIdCardPreviewStore } from './id-card-preview-modal';
import galleryViewer from './gallery-viewer';
import { installImageUploadPrep } from './image-upload-prep';
import { installActivityKeepAlive } from './session-keep-alive';
import { installActionTooltips } from './action-tooltips';
import { installPhotoFallback } from './photo-fallback';
import marqueeList from './marquee-list';
import reportEvidence from './report-evidence';
import { registerResultPreviewStore } from './result-preview-modal';
import initScrollAnimations from './scroll-reveal';
import installPageMotion from './page-motion';
import signaturePad from './signature-pad';
import teacherRemarkBox, { registerSavedRemarksStore } from './teacher-remark-box';
import studentRatingsBox from './student-ratings-box';
import { watchReportCards } from './report-card-fit';
import './stack-tables';
import './glass-nav';
import './sheet-drag';
import uploadProgressForm from './upload-progress-form';

window.Alpine = Alpine;
window.ApexCharts = ApexCharts;
window.generateColorScale = generateColorScale;
window.normalizeCssColorToHex = normalizeCssColorToHex;

registerDraggableResizable(Alpine);
Alpine.data('cbtAttempt', cbtAttempt);
Alpine.data('pageBuilder', pageBuilder);
Alpine.data('photoField', photoField);
Alpine.data('marqueeList', marqueeList);
Alpine.data('galleryViewer', galleryViewer);
Alpine.data('reportEvidence', reportEvidence);
Alpine.data('uploadProgressForm', uploadProgressForm);
Alpine.data('signaturePad', signaturePad);
Alpine.data('teacherRemarkBox', teacherRemarkBox);
Alpine.data('studentRatingsBox', studentRatingsBox);

// Report cards stay one page on screen: see resources/js/report-card-fit.js.
watchReportCards();
registerSavedRemarksStore(Alpine);
registerIdCardPreviewStore(Alpine);
registerResultPreviewStore(Alpine);

// Large photographs in any form are shrunk and made upright before sending.
installImageUploadPrep();

// Using a signed-in page counts as activity for the portal idle timeout.
installActivityKeepAlive();

// Hover, focus and long-press tooltips for every icon action button.
installActionTooltips();

// A photograph that fails to load shows initials, not a broken-image mark.
installPhotoFallback();

Alpine.start();

/*
 * Scroll reveals, count-ups, the navbar's scrolled state and the parallax
 * drift on the public school website.
 *
 * After Alpine, and guarded on readyState, because the observer measures what
 * is on screen, and measuring before the document has finished parsing means
 * observing a fraction of the elements that will exist a moment later.
 */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initScrollAnimations);
} else {
    initScrollAnimations();
}

/*
 * Cards, headings, text and fields slide in on every page of the platform,
 * the first screenful in a short cascade and the rest as it is scrolled to.
 * After Alpine, so what Alpine hides is known to be hidden. See
 * resources/js/page-motion.js.
 */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', installPageMotion);
} else {
    installPageMotion();
}

/*
 * Installing a school portal.
 *
 * Only ever does anything on a page that declared itself installable, see
 * the x-pwa component, which writes the per-school settings this reads. On
 * every other page it returns immediately.
 */
initPortalInstall();

/*
 * Using the portals with no connection: forms and page writes kept on the
 * device and synced when the connection returns, and the status of that shown
 * to the person. Only on pages that declared themselves installable, like the
 * install prompt above. See resources/js/offline/index.js.
 */
initOffline();
