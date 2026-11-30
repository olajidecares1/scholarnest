<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <title>Report Card | {{ $student->fullName() }}</title>
        @vite(['resources/css/app.css'])
        <style>
            @media print {
                @page { size: A4; margin: 10mm; }

                /* The card laid out at its own 768px width, exactly as on
                   screen, then scaled to the 190mm between the margins
                   (718px). Printed at the page's width instead, it reflowed
                   taller than the sheet and lost its bottom. */
                body { padding: 0 !important; background: #fff !important; }
                .print-sheet { width: 768px; zoom: 0.935; }
            }
            body { background: #f3f4f6; }
        </style>
    </head>
    <body class="p-8">
        <div class="print-sheet">
            @include('school-admin.results._report-card', ['school' => $school, 'examination' => $examination, 'student' => $student, 'subjects' => $subjects, 'summary' => $summary, 'report' => $report])
        </div>

        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    </body>
</html>
