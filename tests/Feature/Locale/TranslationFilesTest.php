<?php

use Illuminate\Support\Arr;

/**
 * Every translation of a language, as "file.key.path" => text, plus the loose texts of its JSON file.
 *
 * @return array<string, string>
 */
function translationsOf(string $locale): array
{
    $texts = [];

    foreach (glob(lang_path("$locale/*.php")) as $file) {
        foreach (Arr::dot(require $file) as $key => $text) {
            // An empty list (such as validation's "custom") holds no text, only room for the app's own.
            if (is_array($text)) {
                continue;
            }

            $texts[basename($file, '.php').".$key"] = $text;
        }
    }

    foreach (json_decode(file_get_contents(lang_path("$locale.json")), true, flags: JSON_THROW_ON_ERROR) as $key => $text) {
        $texts["json: $key"] = $text;
    }

    return $texts;
}

/**
 * Every other supported language, each compared against the first one.
 *
 * @return array<string, string> other language => reference language
 */
function languagesToCompare(): array
{
    $supported = config('app.supported_locales');
    $reference = array_shift($supported);

    return array_fill_keys($supported, $reference);
}

it('has a translation folder and a JSON file for every supported language', function () {
    foreach (config('app.supported_locales') as $locale) {
        expect(is_dir(lang_path($locale)))->toBeTrue("lang/$locale is missing")
            ->and(is_file(lang_path("$locale.json")))->toBeTrue("lang/$locale.json is missing");
    }
});

describe('every language says the same things', function () {
    it('has the same files and keys', function () {
        foreach (languagesToCompare() as $other => $reference) {
            $missing = array_keys(array_diff_key(translationsOf($reference), translationsOf($other)));
            $extra = array_keys(array_diff_key(translationsOf($other), translationsOf($reference)));

            expect($missing)->toBe([], "Missing in $other: ".implode(', ', $missing))
                ->and($extra)->toBe([], "Missing in $reference: ".implode(', ', $extra));
        }
    });

    it('keeps the same placeholders in each text', function () {
        $placeholders = fn (mixed $text) => collect(preg_match_all('/:[A-Za-z_]+/', (string) $text, $found) ? $found[0] : [])
            ->unique()->sort()->values()->all();

        foreach (languagesToCompare() as $other => $reference) {
            $otherTexts = translationsOf($other);
            $broken = [];

            foreach (translationsOf($reference) as $key => $text) {
                if (isset($otherTexts[$key]) && $placeholders($text) !== $placeholders($otherTexts[$key])) {
                    $broken[] = $key;
                }
            }

            expect($broken)->toBe([], "Different placeholders in $other: ".implode(', ', $broken));
        }
    });
});

it('has no empty translation', function () {
    foreach (config('app.supported_locales') as $locale) {
        $empty = array_keys(array_filter(translationsOf($locale), fn ($text) => trim((string) $text) === ''));

        expect($empty)->toBe([], "Empty in $locale: ".implode(', ', $empty));
    }
});
