<?php

/*
| bn and en lang files have the same keys (§18), and ui.php — read by vue-i18n in the
| browser — uses {name} placeholders, not Laravel's :name.
*/

function langKeys(array $lines, string $prefix = ''): array
{
    $keys = [];

    foreach ($lines as $key => $value) {
        $keys = is_array($value)
            ? [...$keys, ...langKeys($value, $prefix.$key.'.')]
            : [...$keys, $prefix.$key];
    }

    return $keys;
}

test('bn and en have the same keys in every lang file', function () {
    foreach (glob(lang_path('bn/*.php')) as $bnFile) {
        $name = basename($bnFile);
        // Bangla names its validation fields; English falls back to the field names.
        $skip = fn (string $k) => $name === 'validation.php' && str_starts_with($k, 'attributes.');
        $bn = array_filter(langKeys(require $bnFile), fn ($k) => ! $skip($k));
        $en = array_filter(langKeys(require lang_path('en/'.$name)), fn ($k) => ! $skip($k));

        expect(array_values(array_diff($bn, $en)))->toBe([], "only in bn/{$name}")
            ->and(array_values(array_diff($en, $bn)))->toBe([], "only in en/{$name}");
    }
});

test('ui.php strings use vue-i18n placeholders', function () {
    foreach (['bn', 'en'] as $locale) {
        $flat = collect(require lang_path($locale.'/ui.php'))->dot();
        $laravelStyle = $flat->filter(fn ($v) => is_string($v) && preg_match('/(?<![:\w]):[a-z_]+\b/', $v))->keys()->all();

        expect($laravelStyle)->toBe([], "{$locale}/ui.php");
    }
});
