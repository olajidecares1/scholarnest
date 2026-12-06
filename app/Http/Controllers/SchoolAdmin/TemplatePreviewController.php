<?php

namespace App\Http\Controllers\SchoolAdmin;

use App\Enums\IdCardHolderType;
use App\Enums\IdCardOrientation;
use App\Http\Controllers\Controller;
use App\Models\IdCardTemplate;
use App\Support\IdCardSample;
use App\Support\ReportCardColor;
use App\Support\ReportCardSample;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * What a School Admin's documents will look like, before they generate any.
 *
 * Both pages render the REAL templates from specimen data, the same Blade
 * files that produce a printed report card and a printed ID card. Nothing here
 * draws its own version of either, which is the only way "the preview matches
 * what is generated" can be a property of the system rather than a promise
 * somebody has to keep re-checking.
 *
 * The school is always the authenticated admin's own. It is never read from
 * the request, so there is no parameter to tamper with and no way for one
 * school to render another's crest, colours or watermark.
 */
class TemplatePreviewController extends Controller
{
    public function reportCard(Request $request): View|JsonResponse
    {
        $school = $request->user()->school;

        // The live preview while a colour is being typed: just the card, in
        // that colour, nothing saved. A colour that is not one is said so.
        if ($request->has('color')) {
            $hex = ReportCardColor::parse($request->string('color')->toString());

            if ($hex === null) {
                return response()->json(['message' => self::NOT_A_COLOUR], 422);
            }

            return response()->json([
                'color' => $hex,
                'html' => view('school-admin.results._report-card', ReportCardSample::for($school) + [
                    'reportCardColor' => ReportCardColor::from($hex),
                ])->render(),
            ]);
        }

        return view('school-admin.results.template-preview', [
            'school' => $school,
            'reportCard' => ReportCardSample::for($school),
            'reportColor' => ReportCardColor::for($school),
        ]);
    }

    private const NOT_A_COLOUR = 'That is not a colour we recognise. Try a name (maroon, navy, dark green), a code like #7b1e3a, or rgb(123, 30, 58).';

    /**
     * The school's report card colour: the bars, headings and table lines of
     * every report card it generates, on screen and in the PDF. Empty puts the
     * standard navy back.
     */
    public function saveReportCardColor(Request $request): RedirectResponse
    {
        $school = $request->user()->school;

        if ($request->boolean('reset')) {
            $school->update(['report_card_color' => null]);

            return back()->with('status', 'Report cards are back to the standard colour.');
        }

        $request->validate([
            'report_card_color' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, \Closure $fail) {
                if (ReportCardColor::parse((string) $value) === null) {
                    $fail(self::NOT_A_COLOUR);
                }
            }],
        ], ['report_card_color.required' => 'Type a colour, or pick one.']);

        $school->update(['report_card_color' => ReportCardColor::parse($request->string('report_card_color')->toString())]);

        return back()->with('status', 'Report card colour saved. Every report card now uses it.');
    }

    public function idCard(Request $request): View
    {
        $school = $request->user()->school;

        $holderType = IdCardHolderType::tryFrom($request->string('holder')->toString())
            ?? IdCardHolderType::Student;

        // The school's own default template for this holder type, so the
        // preview shows the colours and instructions THIS school has saved,
        // falling back to the platform default where it has saved none.
        $template = IdCardTemplate::query()
            ->where('school_id', $school->id)
            ->where('type', $holderType)
            ->where('is_default', true)
            ->first();

        $card = IdCardSample::for(
            $school,
            $holderType,
            $template?->orientation ?? IdCardOrientation::Portrait,
            [
                'primary_color' => $template?->primary_color,
                'secondary_color' => $template?->secondary_color,
                'accent_color' => $template?->accent_color,
                'instructions' => $template?->instructions,
                'show_blood_group' => (bool) $template?->show_blood_group,
            ],
        );

        return view('school-admin.id-cards.template-preview', [
            'school' => $school,
            'holderType' => $holderType,
            'template' => $template,
            'card' => $card,
        ]);
    }
}
