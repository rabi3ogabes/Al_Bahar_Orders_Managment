<?php

// Al Bahar sells home essentials (kitchen, cleaning, laundry, home goods), not furniture. The live test found the customer app's intro
// and the web store's search title calling it a furniture and décor shop; these guard the texts customers see first.

$furniture = '/furniture|d[ée]cor|sofa|أثاث|ديكور|كنب/iu';

it('never describes the store as a furniture shop in the intro slides or the store search title', function () use ($furniture) {
    $texts = [];
    $defaults = config('platform.customer_app.intro_defaults');
    array_walk_recursive($defaults, function ($v) use (&$texts) {
        $texts[] = $v;
    });
    foreach (['en', 'ar'] as $lang) {
        foreach (['home_title', 'home_description', 'shop_description'] as $key) {
            $texts[] = trans("storefront_seo.{$key}", [], $lang);
        }
        foreach ((array) trans('intro_admin.slide_meaning', [], $lang) as $line) {
            $texts[] = $line;
        }
    }

    expect(collect($texts)->filter(fn ($t) => preg_match($furniture, (string) $t) === 1)->values()->all())->toBe([]);
});

it('keeps the customer app\'s own intro texts free of furniture wording too', function () use ($furniture) {
    foreach (['en', 'ar'] as $lang) {
        $arb = json_decode((string) file_get_contents(base_path("../mobile/lib/l10n/app_{$lang}.arb")), true);
        foreach ([1, 2, 3] as $i) {
            expect(preg_match($furniture, $arb["onboardingTitle{$i}"].' '.$arb["onboardingBody{$i}"]))->toBe(0, "app_{$lang}.arb slide {$i}");
        }
    }
});
