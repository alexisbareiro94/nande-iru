<?php

use App\Services\PriceListParserService;

test('parses whatsapp price list with emojis, ARO headers and standard measures', function () {
    $parser = new PriceListParserService;

    $rawText = <<<'TEXT'
🛞 ACTUALIZACION DE PRECIOS 🛞

ARO 12
▪️145/70R12 = 25$

ARO 13
▪️165/65R13 = 18$
▪️165/70R13 = 20$
▪️175/70R13 = 22$
▪️185/70R13 = 23$

ARO 14
▪️165/60R14 = 20$
▪️175/65R14 = 27$
▪️175/70R14 = 31$
TEXT;

    $result = $parser->parse($rawText);

    expect($result['items'])->toHaveCount(8)
        ->and($result['lineas_no_reconocidas'])->toBeEmpty()
        ->and($result['advertencias'])->toBeEmpty();

    expect($result['items'][0])->toMatchArray([
        'aro' => '12',
        'medida_display' => '145/70R12',
        'medida_base' => '145/70R12',
        'sufijo' => null,
        'medida_normalizada' => '145/70R12',
        'precio_usd' => 25.0,
    ]);

    expect($result['items'][7])->toMatchArray([
        'aro' => '14',
        'medida_display' => '175/70R14',
        'precio_usd' => 31.0,
    ]);
});

test('parses tire measures with suffixes like HT, AT, MT, C and varied price formats', function () {
    $parser = new PriceListParserService;

    $rawText = <<<'TEXT'
ARO 20
▪️275/60R20 HT = 82$
• 265/70 R16 AT - $75.50
* 235/75R15 MT : 90 USD
195R14C = US$ 45,25
31X10.50R15 LT = 95
TEXT;

    $result = $parser->parse($rawText);

    expect($result['items'])->toHaveCount(5)
        ->and($result['lineas_no_reconocidas'])->toBeEmpty();

    expect($result['items'][0])->toMatchArray([
        'aro' => '20',
        'medida_display' => '275/60R20 HT',
        'medida_base' => '275/60R20',
        'sufijo' => 'HT',
        'medida_normalizada' => '275/60R20HT',
        'medida_base_normalizada' => '275/60R20',
        'precio_usd' => 82.0,
    ]);

    expect($result['items'][1])->toMatchArray([
        'medida_display' => '265/70R16 AT',
        'sufijo' => 'AT',
        'precio_usd' => 75.5,
    ]);

    expect($result['items'][2])->toMatchArray([
        'medida_display' => '235/75R15 MT',
        'sufijo' => 'MT',
        'precio_usd' => 90.0,
    ]);

    expect($result['items'][3])->toMatchArray([
        'medida_display' => '195R14C',
        'sufijo' => null,
        'precio_usd' => 45.25,
    ]);

    expect($result['items'][4])->toMatchArray([
        'medida_display' => '31X10.50R15 LT',
        'sufijo' => 'LT',
        'precio_usd' => 95.0,
    ]);
});

test('flags malformed numeric lines as unrecognized and warns on duplicates', function () {
    $parser = new PriceListParserService;

    $rawText = <<<'TEXT'
LISTA GENERAL
▪️175/70R14 = 30$
▪️175/70 R14 = 32$
▪️cubierta rara 45$
TEXT;

    $result = $parser->parse($rawText);

    expect($result['items'])->toHaveCount(1)
        ->and($result['items'][0]['precio_usd'])->toBe(32.0)
        ->and($result['advertencias'])->toHaveCount(1)
        ->and($result['lineas_no_reconocidas'])->toHaveCount(1)
        ->and($result['lineas_no_reconocidas'][0]['texto'])->toContain('cubierta rara 45$');
});

test('rounds guaranies up cleanly for different steps', function () {
    $parser = new PriceListParserService;

    expect($parser->roundUpGuaranies(187500, 5000))->toBe(190000)
        ->and($parser->roundUpGuaranies(185000, 5000))->toBe(185000)
        ->and($parser->roundUpGuaranies(185001, 5000))->toBe(190000)
        ->and($parser->roundUpGuaranies(187100, 1000))->toBe(188000)
        ->and($parser->roundUpGuaranies(187500.2, 0))->toBe(187501)
        ->and($parser->roundUpGuaranies(195000.00000000003, 5000))->toBe(195000);
});
