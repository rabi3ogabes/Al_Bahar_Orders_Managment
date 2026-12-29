<?php

use App\Support\ArabicShaper;

// dompdf draws every line left to right, so the shaper hands it Arabic in visual order. Numbers must never come out reversed: the live
// invoice for "موزّع صابون زجاجي ٤٠٠ مل" printed "٠٠٤" before this was fixed.

it('keeps Arabic-Indic numbers in their own order on the invoice', function () {
    expect(ArabicShaper::shape('٤٠٠ مل'))->toBe('ﻞﻣ ٤٠٠')
        ->and(ArabicShaper::shape('مناديل تنظيف من الميكروفايبر ١٢ قطعة'))->toContain('١٢')->not->toContain('٢١')
        ->and(ArabicShaper::shape('موزّع صابون زجاجي ٤٠٠ مل'))->toContain('٤٠٠')->not->toContain('٠٠٤');
});

it('keeps a number glued to an Arabic word, decimals and thousands readable', function () {
    expect(ArabicShaper::shape('٤٠٠مل'))->toBe('ﻞﻣ٤٠٠')
        ->and(ArabicShaper::shape('زجاجة ١٫٥ لتر'))->toContain('١٫٥')
        ->and(ArabicShaper::shape('عرض ١٬٢٥٠ ريال'))->toContain('١٬٢٥٠')
        ->and(ArabicShaper::shape('سعة 1,250.50 مل'))->toContain('1,250.50');
});

it('mirrors brackets so a bracketed count opens and closes on the right sides', function () {
    // Visual order of "مناديل (١٢ قطعة)": the bracket that closes the phrase is drawn first (left), the one that opens it after the number.
    expect(ArabicShaper::shape('مناديل (١٢ قطعة)'))->toStartWith('(')->toContain('١٢)')
        ->and(ArabicShaper::shape('مناديل (12 قطعة)'))->toStartWith('(')->toContain('12)');
});

it('still moves an Arabic comma to the other side of the number before it', function () {
    expect(ArabicShaper::shape('المنطقة 66، الشارع 850'))->toStartWith('850 ')->toContain('،66');
});

it('leaves text without Arabic untouched and still joins and reverses Arabic words', function () {
    expect(ArabicShaper::shape('Glass Soap Dispenser, 400 ml'))->toBe('Glass Soap Dispenser, 400 ml')
        ->and(ArabicShaper::shape('شارع'))->toBe('ﻉﺭﺎﺷ')
        ->and(ArabicShaper::shape('لا'))->toBe('ﻻ');
});
