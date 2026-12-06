<?php

use App\Enums\IdCardHolderType;
use App\Enums\IdCardOrientation;
use App\Enums\PlanKey;
use App\Enums\UserRole;
use App\Models\IdCardTemplate;
use App\Models\School;
use App\Models\User;
use App\Support\IdCardDesign;
use App\Support\IdCardSample;
use App\Support\ReportCardColor;
use App\Support\ReportCardSample;

/**
 * A school can give its report cards its own colour: typed as a name, a code,
 * rgb() or rgba(), or picked. It fills the headings and bars and draws the
 * table lines, on screen and in the PDF.
 */
beforeEach(function () {
    $this->school = activateSchool(School::factory()->create(['name' => 'Debfun Schools']), PlanKey::Standard);
    $this->admin = User::factory()->create(['role' => UserRole::SchoolAdmin, 'school_id' => $this->school->id]);
});

test('every way a person types a colour is understood', function (string $typed, ?string $hex) {
    expect(ReportCardColor::parse($typed))->toBe($hex);
})->with([
    'name' => ['maroon', '#800000'],
    'name with a space and capitals' => ['Dark Green', '#006400'],
    'hex' => ['#7B1E3A', '#7b1e3a'],
    'hex without #' => ['7b1e3a', '#7b1e3a'],
    'short hex' => ['#73a', '#7733aa'],
    'rgb' => ['rgb(123, 30, 58)', '#7b1e3a'],
    'rgba, solid' => ['rgba(123, 30, 58, 1)', '#7b1e3a'],
    'rgba, see-through, laid over white paper' => ['rgba(0, 0, 0, 0.5)', '#808080'],
    'rgba with a percentage' => ['rgba(0, 0, 0, 50%)', '#808080'],
    'not a colour' => ['schoolblue', null],
    'out of range' => ['rgb(300, 0, 0)', null],
    'fully see-through' => ['rgba(10, 20, 30, 0)', null],
    'script' => ['red;}</style><script>', null],
    'empty' => ['', null],
]);

test('a light colour gets dark writing on its bars, and darker headings on white', function () {
    $yellow = ReportCardColor::from('#ffff00');

    expect($yellow->onMain)->toBe('#111827')
        ->and(ReportCardColor::contrast($yellow->ink, '#ffffff'))->toBeGreaterThanOrEqual(4.5);

    $maroon = ReportCardColor::from('#800000');

    expect($maroon->onMain)->toBe('#ffffff')
        ->and($maroon->ink)->toBe('#800000');
});

test('a school saves its colour, and its report cards use it for the bars, headings and table lines', function () {
    $this->actingAs($this->admin)
        ->put(route('results.report-card-color'), ['report_card_color' => 'rgb(123, 30, 58)'])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($this->school->refresh()->report_card_color)->toBe('#7b1e3a');

    $colors = ReportCardColor::for($this->school);
    $html = $this->actingAs($this->admin)->get(route('results.template-preview'))->assertOk()->getContent();

    expect($html)->toContain('background-color: #7b1e3a')
        ->and($html)->toContain('border-color: '.$colors->line)
        ->and($html)->toContain('Your colour is in use')
        ->and($colors->line)->not->toBe('#e5e7eb');

    // The PDF template draws in it too.
    $pdf = view('school-admin.results.pdf.report-card', ReportCardSample::for($this->school))->render();
    expect($pdf)->toContain('background-color: #7b1e3a')
        ->and($pdf)->toContain('solid '.$colors->line)
        ->and($pdf)->not->toContain('#e5e7eb');
});

test('something that is not a colour is refused with a plain message, and nothing changes', function () {
    $this->actingAs($this->admin)
        ->from(route('results.template-preview'))
        ->put(route('results.report-card-color'), ['report_card_color' => 'schoolblue'])
        ->assertRedirect(route('results.template-preview'))
        ->assertSessionHasErrors('report_card_color');

    expect($this->school->refresh()->report_card_color)->toBeNull();
});

test('the standard colour can be put back, and then the lines are grey as before', function () {
    $this->school->update(['report_card_color' => '#7b1e3a']);

    $this->actingAs($this->admin)
        ->put(route('results.report-card-color'), ['reset' => '1'])
        ->assertRedirect();

    expect($this->school->refresh()->report_card_color)->toBeNull();

    $colors = ReportCardColor::for($this->school);
    expect($colors->main)->toBe(ReportCardColor::DEFAULT)
        ->and($colors->line)->toBe('#e5e7eb');
});

test('the live preview draws the card in a typed colour without saving it', function () {
    $this->actingAs($this->admin)
        ->getJson(route('results.template-preview', ['color' => 'purple']))
        ->assertOk()
        ->assertJsonPath('color', '#800080')
        ->assertJson(fn ($json) => $json->where('html', fn ($html) => str_contains($html, 'background-color: #800080'))->etc());

    $this->actingAs($this->admin)
        ->getJson(route('results.template-preview', ['color' => 'not-a-colour']))
        ->assertStatus(422);

    expect($this->school->refresh()->report_card_color)->toBeNull();
});

test('one school\'s colour never reaches another school\'s report cards', function () {
    $this->school->update(['report_card_color' => '#7b1e3a']);
    $other = activateSchool(School::factory()->create(), PlanKey::Standard);

    expect(ReportCardColor::for($other)->main)->not->toBe('#7b1e3a');
});

test('the school colour takes the navy\'s place on its ID cards, on screen and in the PDF', function () {
    $this->school->update(['report_card_color' => '#7b1e3a']);

    $html = $this->actingAs($this->admin)->get(route('id-cards.template-preview'))->assertOk()->getContent();
    expect($html)->toContain('#7b1e3a')
        ->and(IdCardDesign::colors(null, $this->school)['secondary'])->toBe('#7b1e3a');

    // A template still on the standard navy follows the school colour...
    $navy = IdCardTemplate::factory()->make(['school_id' => $this->school->id, 'secondary_color' => IdCardDesign::SECONDARY]);
    expect(IdCardDesign::colors($navy, $this->school)['secondary'])->toBe('#7b1e3a');

    // ...but one the school gave its own different colour keeps it.
    $green = IdCardTemplate::factory()->make(['school_id' => $this->school->id, 'secondary_color' => '#166534']);
    expect(IdCardDesign::colors($green, $this->school)['secondary'])->toBe('#166534');

    // The PDF faces draw in it too.
    $card = IdCardSample::for($this->school, IdCardHolderType::Student, IdCardOrientation::Portrait, []);
    expect(view('school-admin.id-cards.pdf._front', ['card' => $card])->render())->toContain('#7b1e3a')
        ->and(view('school-admin.id-cards.pdf._back', ['card' => $card])->render())->toContain('#7b1e3a');
});

test('a light school colour is darkened on ID cards so their white writing still reads', function () {
    $this->school->update(['report_card_color' => '#ffff00']);

    $secondary = IdCardDesign::colors(null, $this->school)['secondary'];

    expect($secondary)->not->toBe('#ffff00')
        ->and(ReportCardColor::contrast($secondary, '#ffffff'))->toBeGreaterThanOrEqual(4.5);
});

test('without a school colour ID cards keep the standard navy', function () {
    expect(IdCardDesign::colors(null, $this->school)['secondary'])->toBe(IdCardDesign::SECONDARY);
});
