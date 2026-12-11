<?php

/*
| Shared hosting rules (§3.1-2): no shell functions and no Schedule::command() anywhere,
| because exec/shell_exec/proc_open may be disabled on Hostinger.
*/

arch('application code never calls shell functions')
    ->expect(['App', 'Database'])
    ->not->toUse(['exec', 'shell_exec', 'proc_open', 'passthru', 'system', 'popen', 'pcntl_exec']);

test('no shell calls, backticks or Schedule::command in app, routes, config or database', function () {
    $dirs = ['app', 'routes', 'config', 'database', 'bootstrap'];
    $offenders = [];

    foreach ($dirs as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));

        foreach ($it as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/cache/')) {
                continue;
            }

            $tokens = token_get_all(file_get_contents($file->getPathname()));
            // Code without comments, for the Schedule::command check.
            $code = implode('', array_map(fn ($t) => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, $tokens));

            foreach ($tokens as $i => $token) {
                if (is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), ['exec', 'shell_exec', 'proc_open', 'passthru', 'system', 'popen'], true)) {
                    // Only a function call counts: next meaningful token is "(" and previous is not -> or :: or function.
                    $next = $tokens[$i + 1] ?? null;
                    $prev = $tokens[$i - 1] ?? null;
                    $isCall = $next === '(' && ! (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true));

                    if ($isCall) {
                        $offenders[] = $file->getPathname().':'.$token[2].' '.$token[1];
                    }
                }

                if ($token === '`') {
                    $offenders[] = $file->getPathname().' backtick operator';
                }
            }

            if (preg_match('/Schedule::command\s*\(|->command\s*\(/', $code)) {
                $offenders[] = $file->getPathname().' Schedule::command';
            }
        }
    }

    expect($offenders)->toBe([]);
});

test('models use #[Fillable] attributes instead of $fillable properties (§18-3)', function () {
    foreach (glob(app_path('Models/*.php')) as $file) {
        $class = 'App\\Models\\'.basename($file, '.php');
        $ref = new ReflectionClass($class);

        expect($ref->getProperty('fillable')->getDeclaringClass()->getName())
            ->not->toBe($class, "{$class} declares \$fillable");
    }
});

test('enums are string-backed', function () {
    foreach (glob(app_path('Enums/*.php')) as $file) {
        $ref = new ReflectionEnum('App\\Enums\\'.basename($file, '.php'));

        expect($ref->isBacked())->toBeTrue()->and((string) $ref->getBackingType())->toBe('string');
    }
});

arch('controllers stay thin and do not use the DB facade')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');
