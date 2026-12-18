<?php

use App\Enums\Paper;
use App\Services\Photos\SheetLayout;
use App\Services\PosterService;
use App\Support\Money;
use App\Support\PageRange;

test('money is formatted from paisa with Bangla digits', function () {
    expect(Money::format(125000, 'bn'))->toBe('৳১,২৫০.০০')
        ->and(Money::format(125000, 'en'))->toBe('৳1,250.00')
        ->and(Money::format(12345600, 'en'))->toBe('৳1,23,456.00')
        ->and(Money::short(4000, 'bn'))->toBe('৳৪০')
        ->and(Money::short(150, 'en'))->toBe('৳1.50')
        ->and(Money::toPaisa('1.5'))->toBe(150);
});

test('page ranges are parsed, clamped and normalised', function () {
    expect(PageRange::pages('1-3,5'))->toBe([1, 2, 3, 5])
        ->and(PageRange::count('1-3,5', 10))->toBe(4)
        ->and(PageRange::count('8-20', 10))->toBe(3)
        ->and(PageRange::count(null, 7))->toBe(7)
        ->and(PageRange::normalize(' 5, 1-3 ,2 '))->toBe('1-3,5')
        ->and(PageRange::pages('3-1'))->toBeNull()
        ->and(PageRange::pages('abc'))->toBeNull();
});

test('passport photos fit 8 to a 4R sheet; extra copies make more sheets', function () {
    $layout = app(SheetLayout::class)->compute(35, 45, Paper::R4, 8);

    expect($layout['per_sheet'])->toBe(8)
        ->and($layout['rotated'])->toBeTrue()
        ->and($layout['sheets'])->toBe(1);

    // Two sheets either way: the photos stand upright.
    $layout = app(SheetLayout::class)->compute(35, 45, Paper::R4, 10);

    expect($layout['rotated'])->toBeFalse()
        ->and($layout['sheets'])->toBe(2);
});

test('photos stand upright side by side from the top unless lying down saves a sheet', function () {
    foreach ([[20, 25], [40, 60], [35, 50], [35, 45]] as [$w, $h]) {
        $layout = app(SheetLayout::class)->compute($w, $h, Paper::A4, 8);

        expect($layout['rotated'])->toBeFalse()
            ->and($layout['orientation'])->toBe('P')
            ->and($layout['offset_y'])->toBe(5.0)
            ->and($layout['sheets'])->toBe(1);
    }
});

test('stamp photos fit more per sheet than passport photos', function () {
    expect(app(SheetLayout::class)->compute(20, 25, Paper::R4, 1)['per_sheet'])->toBeGreaterThan(8);
});

test('pdf html gets the clear digit font on Bangla digit runs only', function () {
    $html = '<style>td { width: ১০%; }</style><p title="১">৳১,২৫০.০০ · ২৪ ঘণ্টা 24</p>';

    expect(PosterService::clearDigits($html))->toBe(
        '<style>td { width: ১০%; }</style><p title="১">৳<span style="font-family:anekdigits">১,২৫০.০০</span>'
        .' · <span style="font-family:anekdigits">২৪</span> ঘণ্টা 24</p>'
    );
});
