@php
    /*
     * Exam tokens on A4, one labelled slip per student, for cutting out and
     * handing to each student or parent.
     *
     * Every slip carries its own labels (Name, Admission No., Class, Exam
     * Token) and the school, term and result-checking link, so once the page
     * is cut up each slip still says what each value is and where to use it.
     * Dashed borders show where to cut.
     *
     * Paged by hand rather than left to dompdf, so every page carries the
     * school's heading and its own "Page 2 of 4", and no slip is ever split
     * across two pages: App\Support\TokenSlips::PER_PAGE slips a page (16,
     * over the 15 a page the brief asks for).
     */
    $logoPath = \App\Support\PdfImage::flat($school->logoAbsolutePath(), 360);
    $pageCount = $pages->count();
    $serial = 0;
    $period = $term->label().', '.$session;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Exam Tokens · {{ $school->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 9mm 11mm 8mm 11mm; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #111827; font-size: 9px; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }

        .head { width: 100%; border-collapse: collapse; border-bottom: 1.5px solid #111827; margin-bottom: 2.5mm; }
        .head td { vertical-align: middle; padding: 0 0 1.8mm 0; }
        .school { font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; }
        .title { font-size: 9.5px; font-weight: bold; margin-top: 0.6mm; }
        .page-no { text-align: right; font-size: 8px; color: #4b5563; white-space: nowrap; }
        .cut-note { font-size: 7.5px; color: #6b7280; margin: 0 0 1.5mm 0; }

        /* One slip: a dashed box to cut along. Each value sits under its own
           label, so a cut-out slip still says what each one is. */
        table.slip { width: 100%; border-collapse: collapse; border: 1px dashed #6b7280; margin-bottom: 1.6mm; page-break-inside: avoid; }
        table.slip td { padding: 1mm 2.2mm 0.6mm 2.2mm; vertical-align: top; }
        .label { font-size: 6.5px; color: #4b5563; text-transform: uppercase; letter-spacing: 0.3px; }
        .value { font-size: 9.5px; font-weight: bold; margin-top: 0.3mm; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 9px; }
        .token { font-family: 'DejaVu Sans Mono', monospace; font-size: 12.5px; font-weight: bold; letter-spacing: 1.2px; }
        .no { font-size: 7px; color: #6b7280; text-align: right; }
        td.slip-foot { background: #f3f4f6; border-top: 0.6px solid #d1d5db; font-size: 7px; color: #374151; padding-top: 0.7mm; padding-bottom: 0.7mm; }
        .slip-school { font-weight: bold; text-transform: uppercase; color: #111827; }
    </style>
</head>
<body>
    @foreach ($pages as $pageIndex => $rows)
        <div class="page">
            <table class="head">
                <tr>
                    @if ($logoPath)
                        <td style="width: 13mm;"><img src="{{ $logoPath }}" style="width: 10.5mm; height: 10.5mm;"></td>
                    @endif
                    <td>
                        <div class="school">{{ $school->name }}</div>
                        <div class="title">Examination Tokens &middot; {{ $period }}{{ $classLabel ? ' · '.$classLabel : '' }}</div>
                    </td>
                    <td class="page-no">
                        Page {{ $pageIndex + 1 }} of {{ $pageCount }}<br>
                        {{ $total }} student{{ $total === 1 ? '' : 's' }}
                    </td>
                </tr>
            </table>
            <p class="cut-note">&#9986; Cut along the dashed lines and give each student or parent their own slip.</p>

            @foreach ($rows as $pin)
                @php
                    $serial++;
                    $student = $pin->boundStudent;
                @endphp
                {{-- Widths inline: dompdf sizes columns from the first row's own style. --}}
                <table class="slip">
                    <tr>
                        <td style="width: 58mm;"><div class="label">No. {{ $serial }} &middot; Name</div><div class="value">{{ $student->fullName() }}</div></td>
                        <td style="width: 52mm;"><div class="label">Admission No.</div><div class="value mono">{{ $student->admission_number ?: 'N/A' }}</div></td>
                        <td style="width: 28mm;"><div class="label">Class</div><div class="value">{{ $student->class_name }}</div></td>
                        <td><div class="label">Exam Token</div><div class="token">{{ $pin->plainToken() }}</div></td>
                    </tr>
                    <tr>
                        <td colspan="4" class="slip-foot">
                            <span class="slip-school">{{ $school->name }}</span> &middot; {{ $period }}
                            @if ($resultLinkUrl) &middot; Check result at: {{ $resultLinkUrl }}@endif
                        </td>
                    </tr>
                </table>
            @endforeach
        </div>
    @endforeach
</body>
</html>
