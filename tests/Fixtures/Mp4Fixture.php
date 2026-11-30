<?php

namespace Tests\Fixtures;

/**
 * The smallest box tree that still reads as an MP4: enough for the codec check,
 * without shipping a binary video in the repository.
 */
final class Mp4Fixture
{
    public static function bytes(string $codec = 'avc1', bool $fastStart = true, bool $withAudio = false): string
    {
        $tracks = self::track('vide', $codec).($withAudio ? self::track('soun', 'mp4a') : '');
        $movie = self::box('moov', $tracks);
        $media = self::box('mdat', 'frames');

        return self::box('ftyp', 'isom'.pack('N', 512).'isomavc1')
            .($fastStart ? $movie.$media : $media.$movie);
    }

    public static function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }

    private static function track(string $handler, string $codec): string
    {
        $handlerBox = self::box('hdlr', pack('N', 0).pack('N', 0).$handler.str_repeat("\0", 13));
        $sampleDescription = self::box('stsd', pack('N', 0).pack('N', 1).self::box($codec, str_repeat("\0", 78)));

        return self::box('trak', self::box(
            'mdia',
            $handlerBox.self::box('minf', self::box('stbl', $sampleDescription)),
        ));
    }
}
