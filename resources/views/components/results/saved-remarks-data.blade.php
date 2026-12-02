@props(['items', 'suggested', 'keepUrl', 'forgetUrl'])

{{-- The signed-in person's saved comments and the ready-made ones, read once
     by the savedRemarks store (resources/js/teacher-remark-box.js) and offered
     under every pupil's comment box on the page. --}}
<script type="application/json" id="saved-remarks-data">{!! json_encode(['items' => $items, 'suggested' => $suggested, 'forgetUrl' => $forgetUrl, 'keepUrl' => $keepUrl], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
