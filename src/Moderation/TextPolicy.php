<?php

namespace App\Moderation;

use App\Http\ApiError;

/** Cleans and checks everything players write. */
final class TextPolicy
{
    /** @var array{exact: array<string, true>, prefixes: string[]}|null */
    private ?array $words = null;

    /** @param string[] $blocklists */
    public function __construct(private readonly array $blocklists)
    {
    }

    /**
     * One line of readable text: no control or invisible formatting characters (right-to-left overrides, zero-width...),
     * at most 3 accents per letter, single spaces, composed form. The game does the same on its side.
     */
    public static function clean(string $text, int $max): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new ApiError('invalid', 422);
        }
        $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: '';
        $text = preg_replace('/\s+/u', ' ', $text);
        // U+200D joins emojis (families, flags...): the only one of its kind that stays.
        $text = preg_replace('/(?!\x{200D})[\p{Cc}\p{Cf}\p{Co}\p{Cs}\p{Cn}]/u', '', $text);
        $text = preg_replace('/(\p{M}{3})\p{M}+/u', '$1', $text);

        return trim(mb_substr(trim($text), 0, $max));
    }

    public static function searchKey(string $text): string
    {
        $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;

        return mb_substr(mb_strtolower(preg_replace('/\p{M}/u', '', $decomposed)), 0, 48);
    }

    /** @param bool $links allow web addresses (never in messages to strangers) */
    public function check(string $text, bool $links = false): void
    {
        if (!$links && preg_match('~(?:https?|www\.|://)|\b[\w-]+\.(?:com|net|org|gg|io|ru|xyz|me|tv|link|app|shop|site|online|fr|br|de|co|info|top)\b(?:/|\b)|[\w.+-]+@[\w-]+\.\w~iu', $text)) {
            throw new ApiError('text_rejected', 422);
        }
        $words = $this->words ??= $this->load();
        if ([] === $words['exact'] && [] === $words['prefixes']) {
            return;
        }
        foreach ($this->candidates($text) as $word) {
            if (isset($words['exact'][$word])) {
                throw new ApiError('text_rejected', 422);
            }
            foreach ($words['prefixes'] as $prefix) {
                if (str_starts_with($word, $prefix)) {
                    throw new ApiError('text_rejected', 422);
                }
            }
        }
    }

    /** Every word the way people read it: as is, with digits and symbols as letters, spelled out l.i.k.e t.h.i.s, with repeeeats removed. */
    private function candidates(string $text): iterable
    {
        $key = self::searchKey($text);
        $leet = strtr($key, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '@' => 'a', '$' => 's', '!' => 'i', '€' => 'e', '|' => 'l']);
        foreach (array_unique([$key, $leet]) as $variant) {
            // "a.b c" of single letters glued together
            $joined = preg_replace('/(?<=\b\pL)[^\pL]+(?=\pL\b)/u', '', $variant);
            foreach (array_unique([$variant, $joined]) as $v) {
                foreach (preg_split('/[^\pL]+/u', $v, -1, \PREG_SPLIT_NO_EMPTY) as $word) {
                    yield $word;
                    yield preg_replace('/(\pL)\1+/u', '$1', $word);
                    yield preg_replace('/(\pL)\1{2,}/u', '$1$1', $word);
                    yield preg_replace('/(\pL)\1{2,}/u', '$1', $word);
                }
            }
        }
    }

    private function load(): array
    {
        $words = ['exact' => [], 'prefixes' => []];
        foreach ($this->blocklists as $file) {
            foreach (is_file($file) ? file($file) : [] as $line) {
                $word = self::searchKey(trim(explode('#', $line)[0]));
                if (str_ends_with($word, '*') && mb_strlen($word) > 3) {
                    $words['prefixes'][] = rtrim($word, '*');
                } elseif ('' !== $word) {
                    $words['exact'][$word] = true;
                }
            }
        }

        return $words;
    }
}
