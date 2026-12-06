<?php

use App\Support\LongDescription;

test('blank lines split paragraphs and ## lines become subheadings', function () {
    $blocks = LongDescription::blocks("Intro eerste regel\nTweede regel\n\n## Op de baan\nEen paragraaf.\n\nNog een paragraaf.");

    expect($blocks)->toBe([
        ['type' => 'paragraph', 'text' => "Intro eerste regel\nTweede regel"],
        ['type' => 'heading', 'text' => 'Op de baan'],
        ['type' => 'paragraph', 'text' => 'Een paragraaf.'],
        ['type' => 'paragraph', 'text' => 'Nog een paragraaf.'],
    ]);
});

test('empty and whitespace-only input has no blocks', function () {
    expect(LongDescription::blocks(null))->toBe([])
        ->and(LongDescription::blocks(''))->toBe([])
        ->and(LongDescription::blocks("  \n\n \r\n"))->toBe([]);
});

test('windows line endings and extra blank lines are normalised', function () {
    $blocks = LongDescription::blocks("## Kop\r\n\r\n\r\nTekst");

    expect($blocks)->toBe([
        ['type' => 'heading', 'text' => 'Kop'],
        ['type' => 'paragraph', 'text' => 'Tekst'],
    ]);
});

test('only a ## followed by a space is a subheading and html stays plain text', function () {
    $blocks = LongDescription::blocks("#geen kop\n\n##ook geen kop\n\n## \n\n<script>alert(1)</script>");

    expect($blocks)->toBe([
        ['type' => 'paragraph', 'text' => '#geen kop'],
        ['type' => 'paragraph', 'text' => '##ook geen kop'],
        ['type' => 'paragraph', 'text' => '<script>alert(1)</script>'],
    ]);
});

test('join rebuilds the source text from blocks', function () {
    $blocks = [
        ['type' => 'paragraph', 'text' => 'Intro'],
        ['type' => 'heading', 'text' => 'Details'],
        ['type' => 'paragraph', 'text' => 'Tekst'],
    ];

    expect(LongDescription::join($blocks))->toBe("Intro\n\n## Details\n\nTekst")
        ->and(LongDescription::blocks(LongDescription::join($blocks)))->toBe($blocks);
});
