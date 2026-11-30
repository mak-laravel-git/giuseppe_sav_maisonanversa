<?php

use App\Support\Media\Mp4Inspector;
use Tests\Fixtures\Mp4Fixture;

/**
 * @return array{videoCodecs: list<string>, fastStart: bool}|null
 */
function inspectMp4Bytes(string $bytes): ?array
{
    $path = tempnam(sys_get_temp_dir(), 'mp4');
    file_put_contents($path, $bytes);

    try {
        return Mp4Inspector::inspect($path);
    } finally {
        unlink($path);
    }
}

it('names the codec of the video track', function (string $codec) {
    expect(inspectMp4Bytes(Mp4Fixture::bytes($codec)))
        ->toBe(['videoCodecs' => [$codec], 'fastStart' => true]);
})->with(['avc1', 'hvc1', 'av01']);

it('ignores the codec of the sound track', function () {
    expect(inspectMp4Bytes(Mp4Fixture::bytes(withAudio: true))['videoCodecs'])->toBe(['avc1']);
});

it('reports a file whose index sits behind the media data', function () {
    expect(inspectMp4Bytes(Mp4Fixture::bytes(fastStart: false))['fastStart'])->toBeFalse();
});

it('finds the codec when the handler follows the media information', function () {
    $handler = Mp4Fixture::box('hdlr', pack('N', 0).pack('N', 0).'vide'.str_repeat("\0", 13));
    $description = Mp4Fixture::box('stsd', pack('N', 0).pack('N', 1).Mp4Fixture::box('hvc1', str_repeat("\0", 78)));
    $media = Mp4Fixture::box('minf', Mp4Fixture::box('stbl', $description));
    $movie = Mp4Fixture::box('moov', Mp4Fixture::box('trak', Mp4Fixture::box('mdia', $media.$handler)));

    expect(inspectMp4Bytes(Mp4Fixture::box('ftyp', 'isom').$movie)['videoCodecs'])->toBe(['hvc1']);
});

it('accepts a track that describes no codec next to the video', function () {
    $handler = Mp4Fixture::box('hdlr', pack('N', 0).pack('N', 0).'text'.str_repeat("\0", 13));
    $empty = Mp4Fixture::box('stsd', pack('N', 0).pack('N', 0));
    $extra = Mp4Fixture::box('trak', Mp4Fixture::box('mdia', $handler.Mp4Fixture::box('minf', Mp4Fixture::box('stbl', $empty))));
    $bytes = Mp4Fixture::bytes();
    // Add the extra track inside the movie box and grow the box to match.
    $start = strpos($bytes, 'moov') - 4;
    $length = unpack('N', substr($bytes, $start, 4))[1];
    $bytes = substr($bytes, 0, $start)
        .pack('N', $length + strlen($extra))
        .substr($bytes, $start + 4, $length - 4)
        .$extra
        .substr($bytes, $start + $length);

    expect(inspectMp4Bytes($bytes)['videoCodecs'])->toBe(['avc1']);
});

it('follows a 64 bit box size', function () {
    $payload = 'frames';
    $large = pack('N', 1).'mdat'.pack('J', 16 + strlen($payload)).$payload;

    expect(inspectMp4Bytes(Mp4Fixture::bytes().$large)['videoCodecs'])->toBe(['avc1']);
});

it('returns null for a file that is not a readable MP4', function (string $bytes) {
    expect(inspectMp4Bytes($bytes))->toBeNull();
})->with([
    'empty file' => [''],
    'plain text' => ['this is not a video at all'],
    'no file type box' => [Mp4Fixture::box('moov', '')],
    'no movie box' => [Mp4Fixture::box('ftyp', 'isom')],
    'box longer than the file' => [Mp4Fixture::box('ftyp', 'isom').pack('N', 5000).'moov'],
    'box shorter than its header' => [Mp4Fixture::box('ftyp', 'isom').pack('N', 3).'moov'],
]);

it('returns null for a missing file', function () {
    expect(Mp4Inspector::inspect(sys_get_temp_dir().'/does-not-exist.mp4'))->toBeNull();
});
