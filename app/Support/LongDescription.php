<?php

namespace App\Support;

/**
 * Parses the product long description: paragraphs and `## ` subheadings only.
 * The output is plain text, so the storefront renders it without any HTML.
 */
class LongDescription
{
    private const HEADING_PREFIX = '## ';

    /**
     * Blank lines separate paragraphs; a line starting with `## ` is a subheading.
     * Single line breaks inside a paragraph are kept as "\n".
     *
     * @return list<array{type: 'heading'|'paragraph', text: string}>
     */
    public static function blocks(?string $text): array
    {
        $blocks = [];
        $paragraph = [];

        $flush = function () use (&$blocks, &$paragraph): void {
            if ($paragraph !== []) {
                $blocks[] = ['type' => 'paragraph', 'text' => implode("\n", $paragraph)];
                $paragraph = [];
            }
        };

        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                $flush();

                continue;
            }

            if ($line === '##' || str_starts_with($line, self::HEADING_PREFIX)) {
                $flush();
                $heading = trim(substr($line, 2));

                if ($heading !== '') {
                    $blocks[] = ['type' => 'heading', 'text' => $heading];
                }

                continue;
            }

            $paragraph[] = $line;
        }

        $flush();

        return $blocks;
    }

    /**
     * Rebuilds the source text from blocks, e.g. after DeepL translated each block.
     *
     * @param  list<array{type: 'heading'|'paragraph', text: string}>  $blocks
     */
    public static function join(array $blocks): string
    {
        return collect($blocks)
            ->map(fn (array $block): string => $block['type'] === 'heading'
                ? self::HEADING_PREFIX.$block['text']
                : $block['text'])
            ->implode("\n\n");
    }
}
