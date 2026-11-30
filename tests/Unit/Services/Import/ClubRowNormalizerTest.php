<?php

use App\Services\Import\Clubs\ClubRowNormalizer;

/**
 * @param  array<string, string>  $cells
 * @param  list<string>  $broken
 * @return array{values: array<string, mixed>, errors: list<array<string, mixed>>, warnings: list<string>}
 */
function normalizeClubCells(array $cells, array $broken = []): array
{
    return (new ClubRowNormalizer)->normalize($cells, $broken);
}

it('reads the sport column', function (string $cell, array $sports) {
    expect(normalizeClubCells(['sport' => $cell])['values'])->toBe(['sports' => $sports]);
})->with([
    ['padel', ['padel']],
    ['Tennis', ['tennis']],
    ['both', ['padel', 'tennis']],
    ['Beide', ['padel', 'tennis']],
    ['les deux', ['padel', 'tennis']],
    ['Padel & Tennis', ['padel', 'tennis']],
    ['tennis/padel', ['padel', 'tennis']],
]);

it('turns a country name or code into the code', function (string $cell, string $code) {
    expect(normalizeClubCells(['country' => $cell])['values'])->toBe(['country' => $code]);
})->with([
    ['BE', 'BE'],
    ['be', 'BE'],
    ['België', 'BE'],
    ['Belgique', 'BE'],
    ['Pays-Bas', 'NL'],
    ['France', 'FR'],
    ['UK', 'GB'],
    ['SE', 'SE'],
]);

it('completes a website address', function (string $cell, string $url) {
    expect(normalizeClubCells(['website' => $cell])['values'])->toBe(['website' => $url]);
})->with([
    ['www.padelnoord.be', 'https://www.padelnoord.be'],
    ['padelnoord.be/contact', 'https://padelnoord.be/contact'],
    ['http://padelnoord.be', 'http://padelnoord.be'],
]);

it('keeps only the Instagram name', function (string $cell) {
    expect(normalizeClubCells(['instagram' => $cell])['values'])->toBe(['instagram' => 'padel.noord']);
})->with([
    'padel.noord',
    '@padel.noord',
    'https://www.instagram.com/padel.noord/',
    'instagram.com/padel.noord?hl=nl',
]);

it('leaves empty cells out so they overwrite nothing', function () {
    expect(normalizeClubCells(['name' => '  ', 'phone' => '', 'notes' => "\n"])['values'])->toBe([]);
});

it('maps the status column to the staff note and ignores the id', function () {
    expect(normalizeClubCells(['id' => '7', 'status' => 'Contacted', 'visibility' => 'draft'])['values'])
        ->toBe(['outreach_status' => 'Contacted']);
});

it('tidies spaces but keeps the lines of a note', function () {
    expect(normalizeClubCells(['name' => "  Padel\u{00A0}  Noord ", 'notes' => "One\r\nTwo\\"])['values'])
        ->toBe(['name' => 'Padel Noord', 'notes' => "One\nTwo\\"]);
});

it('removes the protection the export puts before formula characters', function () {
    expect(normalizeClubCells(['phone' => "'+32 470 12 34 56", 'notes' => "'=not a formula"])['values'])
        ->toBe(['phone' => '+32 470 12 34 56', 'notes' => '=not a formula']);
});

it('reports a column the reader could not use', function () {
    $result = normalizeClubCells(['name' => 'Padel', 'notes' => '#REF!'], ['notes']);

    expect($result['errors'])->toBe([['code' => 'formula', 'parameters' => ['column' => 'notes']]])
        ->and($result['values'])->toBe(['name' => 'Padel']);
});

it('rejects a link to an Instagram post instead of a profile', function (string $cell) {
    expect(array_column(normalizeClubCells(['instagram' => $cell])['errors'], 'code'))
        ->toBe(['instagram_invalid']);
})->with([
    'https://www.instagram.com/p/Cx1abc/',
    'instagram.com/reel/Cx1abc',
]);

it('rejects a value it cannot use', function (string $column, string $cell, string $code) {
    $result = normalizeClubCells([$column => $cell]);

    expect($result['values'])->toBe([])
        ->and(array_column($result['errors'], 'code'))->toBe([$code]);
})->with([
    ['sport', 'golf', 'sport_invalid'],
    ['country', 'Narnia', 'country_unknown'],
    ['email', 'info@', 'email_invalid'],
    ['website', 'ask at the desk', 'website_invalid'],
    ['website', 'ftp://padelnoord.be', 'website_invalid'],
    ['website', 'https://user:secret@padelnoord.be', 'website_invalid'],
    ['phone', '3.247E+10', 'phone_invalid'],
    ['instagram', 'padel noord!', 'instagram_invalid'],
    ['number_of_courts', '-1', 'courts_invalid'],
    ['number_of_courts', '4,5', 'courts_invalid'],
    ['number_of_courts', '201', 'courts_invalid'],
    ['postal_code', '123456789012345678901', 'too_long'],
]);

it('reads a court count written as a decimal', function () {
    expect(normalizeClubCells(['number_of_courts' => '4.0'])['values'])->toBe(['number_of_courts' => 4]);
});

it('warns when a phone number may have lost its first characters', function (string $phone, array $warnings) {
    expect(normalizeClubCells(['phone' => $phone])['warnings'])->toBe($warnings);
})->with([
    ['32470123456', ['phone_without_prefix']],
    ['+32 470 12 34 56', []],
    ['0470 12 34 56', []],
    ['(03) 123 45 67', []],
]);
