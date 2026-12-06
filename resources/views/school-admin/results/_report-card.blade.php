@php
    $brandPrimary = $school->website?->brand_primary_color ?? '#1d4ed8';
    // The school's report card colour (chosen on the Report Card Template
    // page), and the shades that keep it readable. See App\Support\ReportCardColor.
    // $reportCardColor is passed only by that page's live preview.
    $reportColor = $reportCardColor ?? \App\Support\ReportCardColor::for($school);
    $brandSecondary = $reportColor->main;
    $brandInk = $reportColor->ink;
    $onMain = $reportColor->onMain;
    $lineColor = $reportColor->line;
    $lineStrong = $reportColor->lineStrong;
    $lineDark = $reportColor->lineDark;
    // The two lines of words a school puts on its documents, the tagline
    // under its name, the values along the foot. Set in Settings on every
    // plan; see App\Support\SchoolMotto.
    $schoolMotto = \App\Support\SchoolMotto::for($school);
    $motto = $schoolMotto->tagline;

    // The letterhead address. Read from the school's own settings, which every
    // plan can fill in, it used to come from the website record, so a Basic
    // school's results carried no address at all.
    $letterhead = \App\Support\SchoolContact::for($school);

    $totalScore = $subjects->sum(fn ($subject) => (float) ($subject->scores->first()?->score ?? 0));
    $totalTest = $subjects->sum(fn ($subject) => (float) ($subject->scores->first()?->test_score ?? 0));
    $totalExam = $subjects->sum(fn ($subject) => (float) ($subject->scores->first()?->exam_score ?? 0));
    $totalMax = $subjects->sum('max_score');

    // The card is one A4 page, so the marks table tightens as subjects are
    // added rather than pushing the remarks and signatures off the bottom:
    // up to 10 subjects at full size, then shorter rows in smaller type.
    // Every tier was checked at its largest count against a card with a full
    // letterhead (crest, address, phone and website).
    $subjectCount = $subjects->count();

    // Affective Domain and Psychomotor Skill, when the class teacher rated
    // any. With those, a crest, long remarks or a long school name, the
    // marks tighten further, or the card squeezes, exactly as the printed
    // card does. See App\Support\ReportCardFit.
    $ratings = \App\Support\StudentRatings::clean($report?->ratings);
    $hasRatings = $ratings !== [];
    $fit = \App\Support\ReportCardFit::for($subjectCount, (bool) $school->logoUrl(), $hasRatings, $school->name, $report?->teacher_remark, $report?->principal_remark);
    $tight = $fit['squeeze'] >= 1;
    $tighter = $fit['squeeze'] >= 2;

    $density = [
        ['row' => 'py-[5px]', 'text' => 'text-[9px]', 'grade' => 'text-[11px]', 'head' => 'py-1.5', 'leading' => ''],
        ['row' => 'py-[3.5px]', 'text' => 'text-[8.5px]', 'grade' => 'text-[10.5px]', 'head' => 'py-1', 'leading' => 'leading-[1.35]'],
        ['row' => 'py-[1.5px]', 'text' => 'text-[8px]', 'grade' => 'text-[10px]', 'head' => 'py-1', 'leading' => 'leading-[1.3]'],
        ['row' => 'py-px', 'text' => 'text-[8px]', 'grade' => 'text-[9.5px]', 'head' => 'py-1', 'leading' => 'leading-[1.2]'],
        ['row' => 'py-px', 'text' => 'text-[7.5px]', 'grade' => 'text-[8.5px]', 'head' => 'py-0.5', 'leading' => 'leading-[1.1]'],
        ['row' => 'py-0', 'text' => 'text-[7px]', 'grade' => 'text-[8px]', 'head' => 'py-0.5', 'leading' => 'leading-[1.05]'],
    ][$fit['density']];

    // Squeezed: smaller crest, photo and gaps, shorter signature space.
    $logoSize = $tighter ? 80 : ($tight ? 96 : 120);
    [$photoW, $photoH] = $tighter ? [72, 90] : ($tight ? [84, 104] : [104, 128]);
    $signHeight = $tighter ? 68 : ($tight ? 80 : 92);
    $signSpace = $tighter ? 26 : ($tight ? 36 : 46);
    $stackGap = $tighter ? 'space-y-1' : ($tight ? 'space-y-1.5' : 'space-y-2.5');

    // The column headings follow an ordinary subject: a CBT subject (out of
    // 60, no test part) has its own row, not the headings.
    $headingSubject = $subjects->first(fn ($subject) => $subject->testMaxScore() > 0) ?? $subjects->first();
    $testMaxLabel = $headingSubject?->testMaxScore() ?? 40;
    $examMaxLabel = $headingSubject?->examMaxScore() ?? 60;
    $subjectMaxLabel = $headingSubject?->max_score ?? 100;

    $overallGrade = $summary['average'] === null ? 'N/A' : \App\Models\GradeBand::resolve($school, $summary['average']);
    $overallDescription = $summary['average'] === null ? null : \App\Models\GradeBand::describe($school, $summary['average']);

    // Positions in class print only when the class teacher (or the School
    // Admin) has turned them on for this class and term: off by default,
    // as some schools do not want them on their cards.
    $showPositions = (bool) ($examination->show_positions ?? false);
    $position = $summary['position'] ?? null;
    $positionLabel = $position ? $position.match (true) {
        in_array($position % 100, [11, 12, 13]) => 'th',
        $position % 10 === 1 => 'st',
        $position % 10 === 2 => 'nd',
        $position % 10 === 3 => 'rd',
        default => 'th',
    } : 'N/A';

    $gradeKey = ($school->gradeBands->isNotEmpty()
        ? $school->gradeBands->sortBy('position')->map(fn ($band) => ['min_percent' => $band->min_percent, 'max_percent' => $band->max_percent, 'letter' => $band->letter, 'description' => $band->description])
        : collect(\App\Models\GradeBand::defaultBands()))->values();

    // A best-to-worst color scale (green through red) applied by the grade
    // band's rank rather than its letter, since a school's configured bands
    // can use any letters/count, this keeps the "green = best" visual
    // language from the reference design working for any grading scale.
    //
    // Each shade is one step darker than the obvious Tailwind 600, because
    // the 600s do not clear 4.5:1 on white at the size a grade letter is
    // printed: green was 3.3:1 and amber 3.19:1. The letter on a report
    // card is the one character a parent looks for first, and it is 11px,
    // too small to qualify for the large-text allowance. These run 5.02:1
    // to 6.47:1 and keep the same green-through-red order.
    $gradeColors = ['#15803d', '#1d4ed8', '#b45309', '#c2410c', '#b91c1c'];
    $colorForPercentage = function (?float $percentage) use ($gradeKey, $gradeColors) {
        if ($percentage === null) {
            return '#111827';
        }

        $index = $gradeKey->search(fn ($band) => \App\Models\GradeBand::covers((int) $band['min_percent'], (int) $band['max_percent'], $percentage));
        $index = $index === false ? $gradeKey->count() - 1 : $index;

        return $gradeColors[$index % count($gradeColors)];
    };
    $overallColor = $colorForPercentage($summary['average'] ?? null);

    $websiteHost = $school->resolvedPublicHost();

    // The reference card's third colour: the tagline, the corner flourish, the
    // footer motto and the highlighted attendance row.
    //
    // A fixed value, not a school setting, schools currently choose two
    // colours, not three, and pretending to read a third from a column that
    // does not exist would look configurable while never changing. If it
    // should become editable it wants a real column, as the ID card's accent
    // has.
    $brandAccent = '#c8a34a';

    // The same gold, darkened for text on a WHITE ground.
    //
    // #c8a34a is 2.39:1 on white, unreadable as small italic type,
    // and a report card is a document people photocopy. It stays as it
    // is on the navy footer bar (7.19:1 there) and on the rules, which
    // are shapes rather than words. Only the tagline moves, to 5.06:1.
    $brandAccentOnLight = '#8a6a15';

    // The watermark has to read through the panels, not just in the gaps
    // between them, so every block that sits over it is tinted rather than
    // filled. Solid white boxes would punch holes in the crest and leave it
    // showing only in the margins, which is the one thing a watermark must
    // not do.
    $rowPlain = 'rgba(255, 255, 255, 0)';
    $rowStriped = 'rgba(17, 26, 53, 0.035)';

    $footerMotto = $schoolMotto->values;

    // The Principal's signature: this school's School Admin's own registered
    // signature, in gold. Resolved once here rather than per-row, and never
    // from anything in the request, see App\Support\PrincipalSignature.
    $principalSignature = \App\Support\PrincipalSignature::for($school);

    // One place for the contact lines, so the letterhead is a loop rather than
    // four near-identical blocks that drift apart when one is changed.
    $contactLines = collect([
        ['M215.7 499.2C267 435 384 279.4 384 192C384 86 298 0 192 0S0 86 0 192c0 87.4 117 243 168.3 307.2c12.3 15.3 35.1 15.3 47.4 0zM192 128a64 64 0 1 1 0 128 64 64 0 1 1 0-128z', '0 0 384 512', $letterhead->address],
        ['M164.9 24.6c-7.7-18.6-28-28.5-47.4-23.2l-88 24C12.1 30.2 0 46 0 64C0 300.3 211.7 512 448 512c18 0 33.8-12.1 38.6-29.5l24-88c5.3-19.4-4.6-39.7-23.2-47.4l-96-40c-16.3-6.8-35.2-2.1-46.3 11.6L304.7 368C234.3 334.7 177.3 277.7 144 207.3L184.7 167c13.7-11.1 18.4-30 11.6-46.3l-40-96z', '0 0 512 512', $letterhead->phone],
        ['M48 64C21.5 64 0 85.5 0 112c0 15.1 7.1 29.3 19.2 38.4l217.6 163.2c11.4 8.5 27 8.5 38.4 0L492.8 150.4c12.1-9.1 19.2-23.3 19.2-38.4c0-26.5-21.5-48-48-48H48zM0 176V384c0 35.3 28.7 64 64 64H448c35.3 0 64-28.7 64-64V176L294.4 339.2c-22.8 17.1-54 17.1-76.8 0L0 176z', '0 0 512 512', $letterhead->email],
        ['M352 256c0 22.2-1.2 43.6-3.3 64H163.3c-2.2-20.4-3.3-41.8-3.3-64s1.2-43.6 3.3-64H348.7c2.2 20.4 3.3 41.8 3.3 64zM503.9 192c5.3 20.5 8.1 41.9 8.1 64s-2.8 43.5-8.1 64H380.8c2.1-20.6 3.2-42 3.2-64s-1.1-43.4-3.2-64H503.9zM256 0c18 0 45 27 63 82H193C211 27 238 0 256 0zM8.1 192H131.2c-2.1 20.6-3.2 42-3.2 64s1.1 43.4 3.2 64H8.1C2.8 299.5 0 278.1 0 256s2.8-43.5 8.1-64zM256 512c-18 0-45-27-63-82h126c-18 55-45 82-63 82z', '0 0 512 512', $websiteHost],
    ])->filter(fn ($line) => filled($line[2]))->values();
@endphp

<div class="relative mx-auto w-full max-w-3xl overflow-hidden rounded-[5px] bg-white text-left text-gray-900" style="aspect-ratio: 1 / 1.4142; font-family: 'Inter', sans-serif; border: 2.5px solid {{ $brandSecondary }};">
    {{-- No decorative sweep in the top corner. It sat behind the report
         card's own title block and read as a stray mark crowding it rather
         than as a flourish, the corner belongs to the title block. --}}
    {{-- The watermark: this school's OWN crest, not an AkademicNest mark.

         Large enough to read as a watermark rather than a stray graphic, and
         faint enough that nothing printed over it becomes harder to read, the
         whole point of a watermark on a result is that it proves provenance
         without competing with the marks.

         It sits in the page itself rather than beside it, behind every other
         element, and is skipped entirely for a school that has uploaded no
         logo: a grey box in the middle of a report card would be worse than
         no watermark at all. --}}
    @if ($school->logoUrl())
        <div class="pointer-events-none absolute inset-0 z-0 flex items-center justify-center" aria-hidden="true">
            {{-- 76% of the page's width, centred on the whole sheet rather
                 than on any one section, and sized in the style attribute as
                 well as the class so it does not depend on the arbitrary
                 class having reached the compiled stylesheet. --}}
            <img
                src="{{ $school->logoUrl() }}"
                class="w-[76%] max-w-none object-contain"
                style="width: 76%; max-width: none; height: auto; object-fit: contain; opacity: 0.07;"
                alt=""
            >
        </div>
    @endif

    <div class="relative z-10 flex h-full flex-col overflow-hidden">
        <div data-card-fit class="flex-1 {{ $stackGap }} overflow-y-auto {{ $tight ? 'px-4 pt-3 pb-2' : 'p-4' }}">
            {{-- SEGMENT 1, the letterhead.

                 Crest, then the school's name at the size a letterhead uses,
                 the tagline in the accent colour beneath it, and the contact
                 lines each behind a small round mark. On the right, the card's
                 own title block with the session and term. --}}
            <div class="relative">
                <div class="relative z-10 flex items-start justify-between gap-3 pb-2.5">
                    <div class="flex min-w-0 items-start gap-3">
                        @if ($school->logoUrl())
                            {{-- Sized in the style attribute as well as the
                                 class. A crest is the one image on the page
                                 that ruins the whole letterhead if it renders
                                 at its natural size, and a utility class only
                                 works if that exact class made it into the
                                 compiled stylesheet. --}}
                            <img
                                src="{{ $school->logoUrl() }}"
                                class="shrink-0 object-contain"
                                style="width: {{ $logoSize }}px; height: {{ $logoSize }}px; flex-shrink: 0; object-fit: contain;"
                            >
                        @endif

                        <div class="min-w-0 flex-1">
                            <p class="font-extrabold uppercase leading-[1.05]" style="font-size: {{ $tighter ? 18 : 26 }}px; line-height: 1.05; color: {{ $brandInk }}; font-family: Georgia, 'Times New Roman', serif;">{{ $school->name }}</p>

                            @if ($motto)
                                <p class="mt-0.5 text-[11px] font-bold italic leading-tight" style="color: {{ $brandAccentOnLight }};">{{ $motto }}</p>
                            @endif

                            {{-- Wrapped, never truncated: a letterhead that
                                 cuts the school's own address off mid-word is
                                 worse than one that takes an extra line. The
                                 reference sets them flowing, two to a line
                                 where they fit. --}}
                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-[4px]">
                                @foreach ($contactLines as [$path, $viewBox, $value])
                                    <p class="flex max-w-full items-start gap-1.5 text-[10px] font-bold leading-tight" style="font-size: 10px; font-weight: 700; color: #1f2937;">
                                        <span class="mt-[1px] flex h-[14px] w-[14px] shrink-0 items-center justify-center rounded-full" style="width: 14px; height: 14px; background-color: {{ $brandSecondary }};">
                                            <svg class="h-[8px] w-[8px]" style="width: 8px; height: 8px;" viewBox="{{ $viewBox }}" fill="{{ $onMain }}"><path d="{{ $path }}"/></svg>
                                        </span>
                                        <span class="min-w-0">{{ $value }}</span>
                                    </p>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="relative z-10 w-[196px] shrink-0 overflow-hidden rounded-[5px]" style="border: 1.5px solid {{ $brandSecondary }};">
                        <div class="px-2 py-1.5 text-center text-[11px] font-extrabold uppercase tracking-wide" style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">Academic Report Card</div>

                        <div class="bg-white px-2 py-1.5">
                            <div class="flex items-baseline justify-between gap-2 text-[9px]">
                                <span class="font-bold text-gray-900">Academic Session:</span>
                                <span class="font-extrabold" style="color: {{ $brandInk }};">{{ $examination->session }}</span>
                            </div>
                            <div class="mt-1 flex items-baseline justify-between gap-2 text-[9px]">
                                <span class="font-bold text-gray-900">Term:</span>
                                <span class="font-extrabold" style="color: {{ $brandInk }};">{{ $examination->term->label() }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- The rule under the letterhead: navy running most of the
                     width, finished in the accent colour. --}}
                <div class="flex h-[3px] w-full overflow-hidden rounded-full">
                    <span class="h-full flex-1" style="background-color: {{ $brandSecondary }};"></span>
                    <span class="h-full w-[22%]" style="background-color: {{ $brandAccent }};"></span>
                </div>
            </div>

            {{-- SEGMENT 2, who the card is about.

                 Photograph, then the pupil's details on the left and the
                 result's headline figures on the right, in two label/value
                 columns. The overall grade is a filled pill in the grade's own
                 colour, which is the one figure a parent looks for first. --}}
            @php
                $studentFacts = [
                    ['Student Name', $student->fullName()],
                    ['Admission Number', $student->admission_number],
                    ['Class', $examination->class_name],
                    ['Date of Birth', $student->date_of_birth?->format('jS F, Y')],
                    ['Gender', $student->gender?->label()],
                    ['House', $student->house],
                ];

                $resultFacts = [
                    ['Next Term Begins', $nextTermBegins?->format('jS F, Y')],
                    ['Number in Class', $numberInClass],
                    ['Average Score', $summary['average'] !== null ? $summary['average'].'%' : null],
                    ['__grade__', null],
                    ['Position in Class', $positionLabel],
                    ['Attendance (%)', $attendance && $attendance['percent'] !== null ? $attendance['percent'].'%' : null],
                ];

                if (! $showPositions) {
                    $resultFacts = array_values(array_filter($resultFacts, fn ($row) => $row[0] !== 'Position in Class'));
                }
            @endphp

            <div class="flex gap-3 overflow-hidden rounded-[6px] p-3" style="border: 1.5px solid {{ $brandSecondary }}33;">
                <div class="shrink-0">
                    @if ($student->photoUrl())
                        <img data-fallback="{{ $student->initials() }}" src="{{ $student->photoUrl() }}" class="rounded-[4px] object-cover" style="width: {{ $photoW }}px; height: {{ $photoH }}px; border: 1.5px solid {{ $brandSecondary }};">
                    @else
                        {{-- A silhouette rather than the words "No Photo": the
                             frame is the same size either way, so the card
                             keeps its proportions, and a school looking at the
                             specimen sees the shape of a portrait instead of a
                             blank box that reads as a rendering fault. --}}
                        <span class="flex items-end justify-center overflow-hidden rounded-[4px]" style="width: {{ $photoW }}px; height: {{ $photoH }}px; background-color: {{ $brandSecondary }}0d; border: 1.5px solid {{ $brandSecondary }}55;">
                            <svg viewBox="0 0 448 512" style="width: {{ round($photoW * 0.83) }}px; height: {{ round($photoW * 0.83) }}px;" fill="{{ $brandSecondary }}33" aria-hidden="true">
                                <path d="M224 256a128 128 0 1 0 0-256 128 128 0 1 0 0 256zm-45.7 48C79.8 304 0 383.8 0 482.3 0 498.7 13.3 512 29.7 512H418.3c16.4 0 29.7-13.3 29.7-29.7 0-98.5-79.8-178.3-178.3-178.3H178.3z"/>
                            </svg>
                        </span>
                    @endif
                </div>

                <div class="grid min-w-0 flex-1 grid-cols-2 gap-x-5">
                    @foreach ([$studentFacts, $resultFacts] as $column)
                        <div class="min-w-0 space-y-[5px]">
                            @foreach ($column as [$label, $value])
                                <div class="flex items-baseline gap-2 text-[9.5px]">
                                    @if ($label === '__grade__')
                                        <span class="w-[108px] shrink-0 text-[8.5px] font-bold uppercase" style="color: {{ $brandInk }};">Overall Grade:</span>

                                        {{-- Letter and description sit INSIDE the
                                             one filled block, as the reference has
                                             them, not a coloured letter with grey
                                             text beside it. --}}
                                        <span class="inline-flex min-w-0 items-baseline gap-2 rounded-[3px] px-2.5 py-[3px] text-white" style="background-color: {{ $overallColor }};">
                                            <span class="text-[12px] font-extrabold leading-none">{{ $overallGrade }}</span>
                                            @if ($overallDescription)
                                                <span class="truncate text-[9px] font-bold uppercase leading-none">({{ $overallDescription }})</span>
                                            @endif
                                        </span>
                                    @else
                                        <span class="w-[108px] shrink-0 text-[8.5px] font-bold uppercase leading-tight" style="color: {{ $brandInk }};">{{ $label }}:</span>
                                        {{-- The admission number wraps rather than being cut
                                             short: one carrying the session,
                                             TGA-2026/2027-JUR-005, is the one value here a
                                             school needs whole. --}}
                                        <span class="min-w-0 {{ $label === 'Admission Number' ? '[overflow-wrap:anywhere]' : 'truncate' }} text-[9.5px] font-semibold text-gray-900">{{ filled($value) ? $value : 'N/A' }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- SEGMENT 3, the marks.

                 One row per subject: the test and exam marks the school
                 recorded, their total, the percentage that follows from it,
                 the grade in the grade's own colour and the remark that goes
                 with that band.

                 The column headings carry their own maximum, "Test (40
                 Marks)", because a school can set those maxima per paper, and
                 a mark of 32 means nothing without knowing 32 out of what. --}}
            <div class="overflow-hidden rounded-[6px]" style="border: 1.5px solid {{ $brandSecondary }};">
                <div class="py-1.5 text-center text-[11px] font-extrabold uppercase tracking-wide" style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">Academic Performance</div>

                <table class="w-full border-collapse text-left {{ $density['text'] }} {{ $density['leading'] }}">
                    <thead>
                        <tr style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">
                            @foreach ([
                                ['S/N', 'w-[26px] text-center'],
                                ['Subject', ''],
                                ['Test', 'w-[62px] text-center', $testMaxLabel.' Marks'],
                                ['Exam', 'w-[62px] text-center', $examMaxLabel.' Marks'],
                                ['Total', 'w-[62px] text-center', $subjectMaxLabel.' Marks'],
                                ['Percentage', 'w-[68px] text-center', '%'],
                                ['Grade', 'w-[52px] text-center'],
                                ['Remark', 'w-[92px] text-center'],
                            ] as $heading)
                                <th class="{{ $heading[1] }} px-1.5 {{ $density['head'] }} align-middle text-[8.5px] font-extrabold uppercase leading-tight" style="border: 0.5px solid rgba(255,255,255,0.25);">
                                    {{ $heading[0] }}
                                    @isset($heading[2])
                                        <span class="block text-[7px] font-semibold normal-case opacity-80">({{ $heading[2] }})</span>
                                    @endisset
                                </th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($subjects as $subject)
                            @php
                                $score = $subject->scores->first();
                                $percentage = $score?->percentage();
                                $rowColor = $colorForPercentage($percentage);
                            @endphp
                            <tr style="background-color: {{ $loop->even ? $rowStriped : $rowPlain }};">
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $loop->iteration }}</td>
                                <td class="border px-2 {{ $density['row'] }} font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $subject->name }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $score?->test_score !== null ? \App\Support\Mark::format($score->test_score) : 'N/A' }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $score?->exam_score !== null ? \App\Support\Mark::format($score->exam_score) : 'N/A' }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-extrabold text-gray-900" style="border-color: {{ $lineColor }};">{{ $score ? \App\Support\Mark::format($score->score) : 'N/A' }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $percentage !== null ? $percentage.'%' : 'N/A' }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center {{ $density['grade'] }} font-extrabold" style="border-color: {{ $lineColor }}; color: {{ $rowColor }};">{{ $score ? $score->grade() : 'N/A' }}</td>
                                <td class="border px-1.5 {{ $density['row'] }} text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $percentage !== null ? \App\Models\GradeBand::describe($school, $percentage) : 'N/A' }}</td>
                            </tr>
                        @endforeach
                    </tbody>

                    <tfoot>
                        <tr class="font-extrabold" style="background-color: {{ $brandSecondary }}12; color: {{ $brandInk }};">
                            <td colspan="2" class="border px-2 py-1.5 uppercase" style="border-color: {{ $lineStrong }};">Total</td>
                            <td class="border px-1.5 py-1.5 text-center" style="border-color: {{ $lineStrong }};">{{ \App\Support\Mark::format($totalTest) }}</td>
                            <td class="border px-1.5 py-1.5 text-center" style="border-color: {{ $lineStrong }};">{{ \App\Support\Mark::format($totalExam) }}</td>
                            <td class="border px-1.5 py-1.5 text-center" style="border-color: {{ $lineStrong }};">{{ \App\Support\Mark::format($totalScore) }}/{{ $totalMax }}</td>
                            <td class="border px-1.5 py-1.5 text-center" style="border-color: {{ $lineStrong }};">{{ $summary['average'] !== null ? $summary['average'].'%' : 'N/A' }}</td>
                            <td class="border px-1.5 py-1.5 text-center text-[11px]" style="border-color: {{ $lineStrong }}; color: {{ $overallColor }};">{{ $overallGrade }}</td>
                            <td class="border px-1.5 py-1.5" style="border-color: {{ $lineStrong }};"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- SEGMENT 4, three panels reading the same result three ways.

                 The summary is the headline figures gathered in one place; the
                 grade key is the school's OWN bands, not a fixed A-E, so a
                 parent can check the letter against the scale that produced
                 it; the attendance record is the term's register.

                 Each panel is a heading over label/value rows, with the row
                 that matters most in each picked out in the accent colour. --}}
            @php
                $summaryRows = [
                    ['Total Marks Obtained', \App\Support\Mark::format($totalScore).' / '.$totalMax, false],
                    ['Average Score', $summary['average'] !== null ? $summary['average'].'%' : 'N/A', false],
                    ['Overall Grade', $overallGrade.($overallDescription ? ' ('.strtoupper($overallDescription).')' : ''), false, $overallColor],
                    ['Position in Class', $positionLabel, false],
                    ['Number in Class', (string) $numberInClass, false],
                    ['Attendance Percentage', $attendance && $attendance['percent'] !== null ? $attendance['percent'].'%' : 'N/A', true],
                ];

                if (! $showPositions) {
                    $summaryRows = array_values(array_filter($summaryRows, fn ($row) => $row[0] !== 'Position in Class'));
                }

                $attendanceRows = $attendance ? [
                    ['Total School Days', (string) ($attendance['school_days'] ?? $attendance['total']), false],
                    ['Days Present', (string) $attendance['present'], false],
                    ['Days Absent', (string) $attendance['absent'], false],
                    ['Days Late', (string) $attendance['late'], false],
                    ['Excused Absences', (string) $attendance['excused'], false],
                    ['Attendance Percentage', $attendance['percent'] !== null ? $attendance['percent'].'%' : 'N/A', true],
                ] : [];
            @endphp

            <div class="grid grid-cols-3 gap-2.5">
                @foreach ([
                    ['Summary of Performance', $summaryRows],
                    ['__gradekey__', []],
                    ['Attendance Record', $attendanceRows],
                ] as [$title, $rows])
                    <div class="overflow-hidden rounded-[6px]" style="border: 1.5px solid {{ $brandSecondary }};">
                        <div class="py-1.5 text-center text-[9px] font-extrabold uppercase tracking-wide" style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">
                            {{ $title === '__gradekey__' ? 'Grade Key (By Percentage)' : $title }}
                        </div>

                        @if ($title === '__gradekey__')
                            <table class="w-full border-collapse text-[7.5px]">
                                <thead>
                                    <tr class="uppercase" style="background-color: {{ $brandSecondary }}12; color: {{ $brandInk }};">
                                        <th class="border px-1 py-1 text-center font-extrabold" style="border-color: {{ $lineColor }};">Grade</th>
                                        <th class="border px-1 py-1 text-center font-extrabold" style="border-color: {{ $lineColor }};">Percentage Range</th>
                                        <th class="border px-1 py-1 text-center font-extrabold" style="border-color: {{ $lineColor }};">Remark</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($gradeKey as $band)
                                        <tr style="background-color: {{ $loop->even ? $rowStriped : $rowPlain }};">
                                            <td class="border px-1 py-[3px] text-center text-[10px] font-extrabold" style="border-color: {{ $lineColor }}; color: {{ $gradeColors[$loop->index % count($gradeColors)] }};">{{ $band['letter'] }}</td>
                                            <td class="whitespace-nowrap border px-1 py-[3px] text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $band['min_percent'] }} &ndash; {{ $band['max_percent'] }}</td>
                                            <td class="border px-1 py-[3px] text-center font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ $band['description'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @elseif ($rows === [])
                            {{-- Deliberately "term dates not set" and not "no
                                 attendance was taken": the register may be
                                 complete and only the term's dates missing, and
                                 telling a parent their child was absent all
                                 term because a School Admin skipped a settings
                                 field would be a lie. --}}
                            <div class="p-1.5 text-[8.5px] leading-[1.4] font-semibold text-gray-700">
                                Term dates not set
                                <span class="block">Add this term's start and end dates under Academics &rarr; Terms to show attendance here.</span>
                            </div>
                        @else
                            <table class="w-full border-collapse text-[8px]">
                                <tbody>
                                    @foreach ($rows as $row)
                                        @php [$label, $value, $highlight] = $row; @endphp
                                        <tr @style(['background-color: #f6ecd2' => $highlight, 'background-color: '.($loop->even ? $rowStriped : $rowPlain) => ! $highlight])>
                                            <td class="border px-1.5 py-[4px] font-bold uppercase" style="border-color: {{ $lineColor }}; color: {{ $brandInk }};">{{ $label }}:</td>
                                            <td class="border px-1.5 py-[4px] text-right font-extrabold" style="border-color: {{ $lineColor }}; color: {{ $row[3] ?? ($highlight ? $brandInk : '#111827') }};">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- SEGMENT 4b, Affective Domain and Psychomotor Skill: each item
                 ticked under 5 (Excellent) to 1 (Poor), as rated by the class
                 teacher. Only on a card that has ratings; see
                 App\Support\StudentRatings. --}}
            @if ($hasRatings)
                @php
                    // Affective runs two items to a row (5 rows) beside
                    // Psychomotor's 6, and the key closes the Affective
                    // panel, so both panels are the same height. Styled as
                    // the panels above it: centred title bar, tinted
                    // column-heading row, striped rows. As printed.
                    $points = array_keys(\App\Support\StudentRatings::SCALE);
                    $affectiveRows = array_chunk(\App\Support\StudentRatings::AFFECTIVE, 5, true);
                    $affectivePairs = array_map(null, array_keys($affectiveRows[0]), array_keys($affectiveRows[1]));
                    $ratingRowHeight = $tighter ? 13 : 16;
                    $ratingHead = 'background-color: '.$brandSecondary.'12; color: '.$brandInk.';';
                @endphp
                <div class="flex items-stretch gap-2.5" data-ratings>
                    @foreach (['Affective Domain' => [$affectivePairs, 'Trait'], 'Psychomotor Skill' => [array_map(fn ($key) => [$key], array_keys(\App\Support\StudentRatings::PSYCHOMOTOR)), 'Skill']] as $panelTitle => [$panelRows, $itemHeading])
                        @php $halves = count($panelRows[0]); @endphp
                        <div class="min-w-0 overflow-hidden rounded-[6px]" style="border: 1.5px solid {{ $brandSecondary }}; {{ $halves === 2 ? 'flex: 0 0 calc(64% - 5px);' : 'flex: 1 1 0%;' }}">
                            <div class="py-1 text-center text-[9px] font-extrabold uppercase tracking-wide" style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">{{ $panelTitle }}</div>
                            <table class="w-full table-fixed border-collapse text-[7.5px]">
                                <colgroup>
                                    @foreach (range(1, $halves) as $half)
                                        <col>
                                        @foreach ($points as $point)
                                            <col style="width: 15px;">
                                        @endforeach
                                    @endforeach
                                </colgroup>
                                <thead>
                                    <tr class="uppercase" style="{{ $ratingHead }} height: {{ $ratingRowHeight }}px;">
                                        @foreach (range(1, $halves) as $half)
                                            <th class="border px-1.5 py-0 text-left text-[7px] font-extrabold tracking-wide" style="border-color: {{ $lineColor }};">{{ $itemHeading }}</th>
                                            @foreach ($points as $point)
                                                <th class="border p-0 text-center text-[8px] font-extrabold" style="border-color: {{ $lineColor }};">{{ $point }}</th>
                                            @endforeach
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($panelRows as $keys)
                                        <tr style="background-color: {{ $loop->even ? $rowStriped : $rowPlain }}; height: {{ $ratingRowHeight }}px;">
                                            @foreach ($keys as $key)
                                                <td class="truncate border px-1.5 py-0 font-semibold text-gray-900" style="border-color: {{ $lineColor }};">{{ \App\Support\StudentRatings::AFFECTIVE[$key] ?? \App\Support\StudentRatings::PSYCHOMOTOR[$key] }}</td>
                                                @foreach ($points as $point)
                                                    <td class="border p-0 text-center text-[9px] font-extrabold leading-none" style="border-color: {{ $lineColor }}; color: {{ $brandInk }};">{{ ($ratings[$key] ?? null) === $point ? '✓' : '' }}</td>
                                                @endforeach
                                            @endforeach
                                        </tr>
                                    @endforeach
                                    @if ($halves === 2)
                                        <tr style="{{ $ratingHead }} height: {{ $ratingRowHeight }}px;">
                                            <td colspan="{{ 2 * (count($points) + 1) }}" class="border px-1.5 py-0 text-center text-[7.5px] text-gray-900" style="border-color: {{ $lineColor }};">
                                                <span class="font-extrabold uppercase" style="color: {{ $brandInk }};">Key:</span>
                                                @foreach (\App\Support\StudentRatings::SCALE as $point => $meaning)
                                                    <span class="ml-2 whitespace-nowrap"><span class="font-extrabold" style="color: {{ $brandInk }};">{{ $point }}</span> {{ $meaning }}</span>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- SEGMENT 5, what the people who taught the child think.

                 Set in italic and given room to breathe: these are the two
                 lines most parents read first, and the only part of the card
                 written by a person rather than computed from marks. --}}
            <div class="overflow-hidden rounded-[6px]" style="border: 1.5px solid {{ $brandSecondary }};">
                <div class="py-1.5 text-center text-[11px] font-extrabold uppercase tracking-wide" style="background-color: {{ $brandSecondary }}; color: {{ $onMain }};">Remarks</div>

                <table class="w-full border-collapse text-[9px]">
                    <tbody>
                        @foreach ([
                            ["Class Teacher's Remark", $report->teacher_remark],
                            ["Principal's Remark", $report->principal_remark],
                        ] as $index => [$label, $remark])
                            <tr style="background-color: {{ $index === 0 ? $rowPlain : $rowStriped }};">
                                <td class="w-[150px] border px-2 py-2 align-top text-[8.5px] font-extrabold uppercase" style="border-color: {{ $lineColor }}; color: {{ $brandInk }};">{{ $label }}:</td>
                                <td class="border px-2.5 py-2 italic leading-snug text-gray-900" style="border-color: {{ $lineColor }};">{{ $remark ?: 'N/A' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- SEGMENT 6, the hands that sign it.

             Class teacher and principal each over their own rule, the school's
             approval stamp between them, and the parent's line left blank with
             a date to fill in, the one thing on the card the school does not
             complete itself.

             Each signature comes from the person it belongs to: the class
             teacher's from their own staff record, which they upload in their
             portal, and the principal's from their own School Admin account.
             Neither is drawn for them, so an unsigned line means genuinely
             unsigned.

             THE GEOMETRY IS FIXED, AND THAT IS THE POINT. Every block is the
             same height and every part inside it, the space the signature
             occupies, the ruled line, the role, the name, the date, is a
             fixed height too. So the Principal's line is in exactly the same
             place on every card this school ever issues: whether they have
             registered a signature or not, whether the name under it is short
             or long, whether the label wraps to one line or two.

             It used to be `items-end`, which bottom-aligned four blocks of
             different heights, a two-line label under one and a one-line
             label under another put their ruled lines at different heights,
             and the Principal's signature drifted up and down the page
             depending on how long somebody's name was. --}}
        <div class="shrink-0 px-4 pb-1 pt-2">
            {{-- The two signers' columns are the widest, so their signatures
                 print big and bold; the stamp needs only its ring. --}}
            <div class="grid grid-cols-[1.3fr_1.3fr_0.75fr_1fr] items-start gap-3">
                @foreach ([
                    ["Class Teacher's Signature", $classTeacher?->staff?->fullName(), now()->format('jS F, Y'), $classTeacher?->staff?->boldSignatureDataUri()],

                    {{-- School Admin is the Principal, so this is their own
                         registered signature, resolved from THIS school's
                         admin account and rendered in gold. --}}
                    ["Principal's Signature", $school->principalName(), now()->format('jS F, Y'), $principalSignature?->dataUri()],
                    ['__stamp__', null, null, null],
                    ["Parent / Guardian's Signature", $student->guardian_name, null, null],
                ] as [$role, $name, $date, $signature])
                    @if ($role === '__stamp__')
                        {{-- The same overall height as a signer's block, so
                             the stamp sits between them rather than dragging
                             the row out of line. --}}
                        <div class="flex items-center justify-center" style="height: {{ $signHeight }}px;">
                            @if ($school->hasStamp())
                                {{-- The school's REAL stamp, on transparency,
                                     so it sits over the card. Embedded rather
                                     than linked, a stamp is what makes a
                                     document look official, so there is no
                                     address that hands out a clean copy. --}}
                                <img
                                    src="{{ $school->stampDataUri() }}"
                                    alt="{{ $school->name }} official stamp"
                                    class="max-w-full object-contain"
                                    style="max-height: {{ $tighter ? 60 : 70 }}px; object-fit: contain;"
                                >
                            @else
                                {{-- No stamp uploaded. The drawn ring keeps the
                                     block the same shape, so a card from a
                                     school that has not uploaded one is laid
                                     out identically to one that has. --}}
                                <div class="flex h-[62px] w-[62px] flex-col items-center justify-center rounded-full text-center" style="width: 62px; height: 62px; border: 2.5px double {{ $brandSecondary }};">
                                    @if ($school->logoUrl())
                                        <img src="{{ $school->logoUrl() }}" alt="" class="h-[22px] w-[22px] object-contain" style="width: 22px; height: 22px;">
                                    @endif
                                    <span class="mt-[1px] text-[5.5px] font-extrabold uppercase tracking-wide" style="color: {{ $brandInk }};">Approved</span>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="text-center" style="height: {{ $signHeight }}px;">
                            {{-- Reserved whether or not anything is in it. An
                                 unsigned card is the same shape as a signed
                                 one, so the ruled line never moves. --}}
                            <div class="flex items-end justify-center" style="height: {{ $signSpace }}px;">
                                @if ($signature)
                                    <img src="{{ $signature }}" alt="" class="mx-auto max-w-full object-contain" style="max-height: {{ $signSpace - 2 }}px; max-width: 100%; object-fit: contain;">
                                @endif
                            </div>

                            <div style="border-bottom: 1px solid {{ $brandSecondary }}66;"></div>

                            {{-- Named in full, "Class Teacher's Signature",
                                 not "Class Teacher", so each block says what
                                 it is rather than who it is. Two lines' worth
                                 of height is reserved at 7px, so a label that
                                 wraps and one that does not still put the name
                                 beneath them on the same line. --}}
                            <p class="mt-1 h-[18px] text-[7px] font-extrabold uppercase leading-[1.25] tracking-wide" style="height: 18px; font-size: 7px; color: {{ $brandInk }};">{{ $role }}</p>
                            <p class="h-[11px] truncate text-[8.5px] font-bold leading-[11px] text-gray-900" style="height: 11px;">{{ $name ?: 'N/A' }}</p>
                            <p class="text-[7px] font-semibold leading-tight text-gray-900">Date: {{ $date ?: '________________' }}</p>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>

        {{-- The motto along the foot: gold on navy, as the reference has it. --}}
        {{-- "Powered by AkademicNest.com" at the right end, with a space as
             wide on the left so the motto stays centred, as on the PDF. --}}
        <div class="flex shrink-0 items-center py-1.5" style="color: {{ $reportColor->accentOnMain }}; background-color: {{ $brandSecondary }};">
            <span class="w-[160px] shrink-0" aria-hidden="true"></span>
            <span class="min-w-0 flex-1 text-center text-[8.5px] font-bold uppercase tracking-widest">{{ $footerMotto ?: $school->name }}</span>
            <span class="w-[160px] shrink-0 whitespace-nowrap pr-3 text-right text-[8.5px] font-bold tracking-normal" style="color: {{ $onMain }};" data-powered-by>Powered by AkademicNest.com</span>
        </div>
    </div>
</div>

{{-- Keeps the card on one page where no script bundle is loaded (the print
     page). The same as resources/js/report-card-fit.js; a card inserted into
     a page later is handled there, as a script inside inserted HTML never runs. --}}
@once
    <script>
        (function () {
            function fit(el) {
                el.style.zoom = '';
                if (!el.clientHeight || el.scrollHeight <= el.clientHeight + 1) { return; }
                el.style.zoom = String(Math.max(0.8, (el.clientHeight / el.scrollHeight) * 0.995));
            }
            function all() { document.querySelectorAll('[data-card-fit]').forEach(fit); }
            all();
            window.addEventListener('load', all);
            window.addEventListener('beforeprint', all);
            if (document.fonts && document.fonts.ready) { document.fonts.ready.then(all); }
        })();
    </script>
@endonce

{{-- Cumulative session result: a second sheet, after the term card, on the
     Third Term card of a school that has turned it on. A sheet of its own so
     the term card above stays exactly as it has always been, nothing on it
     moves or is squeezed to make room. --}}
@if (! empty($sessionSummary))
    <div class="relative mx-auto mt-6 w-full max-w-3xl overflow-hidden rounded-[5px] bg-white p-4 text-left text-gray-900" style="break-before: page; page-break-before: always; font-family: 'Inter', sans-serif; border: 2.5px solid {{ $brandSecondary }};" data-session-sheet>
        <div class="mb-2.5 flex items-end justify-between gap-4 pb-2" style="border-bottom: 3px solid {{ $brandSecondary }};">
            <div class="min-w-0">
                <p class="truncate text-[18px] font-extrabold uppercase leading-tight" style="color: {{ $brandInk }};">{{ $school->name }}</p>
                <p class="text-[9px] font-bold uppercase tracking-wide text-gray-600">Cumulative Session Result</p>
            </div>
            <dl class="grid shrink-0 gap-x-3 gap-y-0.5 text-[9px]" style="grid-template-columns: auto auto;">
                <dt class="font-bold uppercase" style="color: {{ $brandInk }};">Student:</dt><dd class="font-semibold">{{ $student->fullName() }}</dd>
                <dt class="font-bold uppercase" style="color: {{ $brandInk }};">Admission No.:</dt><dd class="font-semibold">{{ $student->admission_number ?: 'N/A' }}</dd>
                <dt class="font-bold uppercase" style="color: {{ $brandInk }};">Class:</dt><dd class="font-semibold">{{ $sessionSummary['className'] ?? $examination->class_name }}</dd>
                <dt class="font-bold uppercase" style="color: {{ $brandInk }};">Session:</dt><dd class="font-semibold">{{ $sessionSummary['session'] }}</dd>
            </dl>
        </div>

        @include('school-admin.results._session-summary')

        <p class="mt-2 text-[8px] text-gray-600">
            Each term column is the percentage on that term's report card. The session average is
            {{ ($sessionSummary['basis'] ?? 'terms_taken') === 'all_terms' ? 'divided by three terms' : 'the average of the terms with results' }},
            graded on the school's grading scale shown on the term card.
        </p>
    </div>
@endif
