<?php

namespace App\Support\Media;

/**
 * Reads the box structure of an MP4 file far enough to name its video codec,
 * without ffmpeg. Browsers play H.264 everywhere; an HEVC recording straight
 * from a phone uploads fine but stays black for many visitors.
 */
final class Mp4Inspector
{
    private const CONTAINERS = ['moov', 'trak', 'mdia', 'minf', 'stbl'];

    /** Fragmented files carry a pair of boxes for every few seconds of video. */
    private const MAX_BOXES = 100_000;

    private int $boxesRead = 0;

    /** @var list<string> */
    private array $videoCodecs = [];

    private ?string $handler = null;

    private ?string $codec = null;

    /**
     * @param  resource  $handle
     */
    private function __construct(private $handle) {}

    /**
     * @return array{videoCodecs: list<string>, fastStart: bool}|null null when the file is not a readable MP4.
     */
    public static function inspect(string $path): ?array
    {
        $size = is_file($path) ? filesize($path) : false;
        $handle = $size === false ? false : fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            return (new self($handle))->read((int) $size);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{videoCodecs: list<string>, fastStart: bool}|null
     */
    private function read(int $size): ?array
    {
        $offset = 0;
        $order = [];

        while ($offset < $size) {
            $box = $this->header($offset, $size);

            if ($box === null) {
                return null;
            }

            $order[] = $box['type'];

            if ($box['type'] === 'moov' && ! $this->walk($box['type'], $box['body'], $box['end'])) {
                return null;
            }

            $offset = $box['end'];
        }

        $moov = array_search('moov', $order, true);

        if (($order[0] ?? null) !== 'ftyp' || $moov === false) {
            return null;
        }

        $media = array_search('mdat', $order, true);

        return [
            'videoCodecs' => array_values(array_unique($this->videoCodecs)),
            'fastStart' => $media === false || $moov < $media,
        ];
    }

    private function walk(string $parent, int $offset, int $end): bool
    {
        while ($offset < $end) {
            $box = $this->header($offset, $end);

            if ($box === null) {
                return false;
            }

            if ($box['type'] === 'trak') {
                $this->handler = null;
                $this->codec = null;
            }

            if (in_array($box['type'], self::CONTAINERS, true)) {
                if (! $this->walk($box['type'], $box['body'], $box['end'])) {
                    return false;
                }
            } elseif ($box['type'] === 'hdlr' && $parent === 'mdia') {
                // version/flags (4) and pre_defined (4) come before the handler type.
                $this->handler = $this->bytes($box['body'] + 8, 4, $box['end']);
            } elseif ($box['type'] === 'stsd') {
                // version/flags (4), entry count (4), entry size (4), then the codec name.
                // A track without entries, such as a timed text track, has none.
                $this->codec = $this->bytes($box['body'] + 12, 4, $box['end']);
            }

            // The handler and the codec may come in either order within a track.
            if ($box['type'] === 'trak' && $this->handler === 'vide') {
                $this->videoCodecs[] = $this->codec ?? 'none';
            }

            $offset = $box['end'];
        }

        return true;
    }

    /**
     * @return array{type: string, body: int, end: int}|null
     */
    private function header(int $offset, int $limit): ?array
    {
        if (++$this->boxesRead > self::MAX_BOXES) {
            return null;
        }

        $header = $this->bytes($offset, 8, $limit);

        if ($header === null) {
            return null;
        }

        $length = unpack('N', substr($header, 0, 4))[1];
        $body = $offset + 8;

        if ($length === 1) {
            $large = $this->bytes($body, 8, $limit);

            if ($large === null) {
                return null;
            }

            $length = unpack('J', $large)[1];
            $body += 8;
        } elseif ($length === 0) {
            $length = $limit - $offset;
        }

        if ($length < $body - $offset || $length > $limit - $offset) {
            return null;
        }

        return [
            'type' => substr($header, 4, 4),
            'body' => $body,
            'end' => $offset + $length,
        ];
    }

    private function bytes(int $offset, int $length, int $limit): ?string
    {
        if ($offset + $length > $limit || fseek($this->handle, $offset) !== 0) {
            return null;
        }

        $bytes = fread($this->handle, $length);

        return $bytes !== false && strlen($bytes) === $length ? $bytes : null;
    }
}
