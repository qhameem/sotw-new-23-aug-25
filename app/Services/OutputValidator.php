<?php

namespace App\Services;

class OutputValidator
{
    public const GENERATED_TAGLINE_MAX = 60;

    public function text(string $field, string $value, string $source = ''): array
    {
        $errors = [];
        $length = mb_strlen($value);
        $limits = ['seo_title' => [50, 70]];
        if (in_array($field, ['tagline', 'generated_tagline'], true)) {
            $max = $field === 'generated_tagline' ? self::GENERATED_TAGLINE_MAX : 140;
            if (blank($value)) {
                $errors[] = 'tagline must not be blank.';
            } elseif ($length > $max) {
                $errors[] = "tagline must be at most {$max} characters; got {$length}.";
            }
            $field = 'tagline';
        }
        if (isset($limits[$field]) && ($length < $limits[$field][0] || $length > $limits[$field][1])) {
            $errors[] = "$field must be {$limits[$field][0]} to {$limits[$field][1]} characters; got $length.";
        }
        if ($field === 'summary') {
            $count = count(preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY));
            if ($count === 0 || $count > 120) {
                $errors[] = "summary must be 1 to 120 words; got $count.";
            }
            if (! preg_match('/[.!?]\s*$/u', $value)) {
                $errors[] = 'summary must end with a complete sentence.';
            }
        }
        if (in_array($field, ['best_for', 'not_for'], true) && $length > 255) {
            $errors[] = "$field must be at most 255 characters.";
        }
        if ($field === 'meta_description') {
            if ($length === 0 || $length > 255) {
                $errors[] = 'meta_description must be 1 to 255 characters.';
            }
            if (! preg_match('/[.!?]\s*$/u', $value)) {
                $errors[] = 'meta_description must end with a complete sentence.';
            }
        }
        foreach (config('listing_generation.banned_words', []) as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/iu', $value)) {
                $errors[] = "$field contains banned word: $word.";
            }
        }
        if (preg_match('/[—;*#]|[\x{1F300}-\x{1FAFF}]|<[^>]+>|\[[^]]+\]\([^)]+\)/u', $value)) {
            $errors[] = "$field contains forbidden punctuation, emoji, or markup.";
        }
        if ($source !== '' && ($overlap = $this->eightWordOverlap($value, $source)) !== null) {
            $errors[] = "$field repeats eight consecutive source words: \"$overlap\".";
        }

        return $errors;
    }

    public function schema(string $kind, ?array $value): array
    {
        if ($value === null) {
            return ["$kind must be valid JSON object."];
        }
        $shapes = [
            'tagline' => ['candidates' => 'array'],
            'description' => ['summary' => 'string', 'features' => 'array', 'best_for' => 'string', 'not_for' => 'string', 'faq' => 'array'],
            'seo' => ['seo_title' => 'string', 'meta_description' => 'string'],
        ];
        $errors = [];
        foreach ($shapes[$kind] ?? [] as $key => $type) {
            if (! array_key_exists($key, $value) || gettype($value[$key]) !== $type) {
                $errors[] = "$kind.$key must be $type.";
            }
        }
        if ($errors !== []) {
            return $errors;
        }
        if ($kind === 'tagline' && (count($value['candidates']) !== 3 || count(array_filter($value['candidates'], 'is_string')) !== 3)) {
            $errors[] = 'tagline.candidates must contain three strings.';
        }
        if ($kind === 'description') {
            foreach (\App\Support\ListingDescription::LIST_LIMITS as $field => $limit) {
                if (array_key_exists($field, $value) && (! is_array($value[$field]) || ($limit !== null && count($value[$field]) > $limit) || count(array_filter($value[$field], 'is_string')) !== count($value[$field]))) {
                    $errors[] = $limit === null ? "description.$field must contain strings." : "description.$field must contain at most $limit strings.";
                }
            }
            foreach (['editorial_qa' => 7, 'faq' => 4] as $field => $limit) {
                if (! array_key_exists($field, $value)) {
                    continue;
                }
                if (! is_array($value[$field]) || ($limit !== null && count($value[$field]) > $limit)) {
                    $errors[] = "description.$field must contain at most $limit question and answer items.";

                    continue;
                }
                foreach ($value[$field] as $item) {
                    if (! is_array($item) || ! is_string($item['question'] ?? null) || ! is_string($item['answer'] ?? null)) {
                        $errors[] = "description.$field items need question and answer strings.";
                    }
                }
            }
            if (count(array_filter($value['features'], 'is_string')) !== count($value['features'])) {
                $errors[] = 'description.features must contain strings.';
            }
            foreach ($value['faq'] as $item) {
                if (! is_array($item) || ! is_string($item['question'] ?? null) || ! is_string($item['answer'] ?? null)) {
                    $errors[] = 'description.faq items need question and answer strings.';
                    break;
                }
            }
        }

        return $errors;
    }

    public function eightWordOverlap(string $value, string $source): ?string
    {
        $words = fn ($s) => preg_split('/[^\pL\pN]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $generated = $words($value);
        $original = ' '.implode(' ', $words($source)).' ';
        for ($i = 0; $i <= count($generated) - 8; $i++) {
            if (str_contains($original, ' '.implode(' ', array_slice($generated, $i, 8)).' ')) {
                return implode(' ', array_slice($generated, $i, 8));
            }
        }

        return null;
    }
}
