<?php

use Illuminate\Support\Facades\Validator;

$first = fn (array $rules, array $attributes = []) => Validator::make([], $rules, [], $attributes)->errors()->first();

it('names a dashboard form field by its label, not by where the page keeps it', function () use ($first) {
    expect($first(['form.name_en' => 'required']))->toBe('The English name field is required.')
        ->and($first(['form.code' => 'required']))->toBe('The code field is required.')
        ->and($first(['form.some_new_field' => 'required']))->toBe('The some new field field is required.');
});

it('does so in Arabic too', function () use ($first) {
    app()->setLocale('ar');

    expect($first(['form.name_en' => 'required']))->toContain('الاسم بالإنجليزية')->not->toContain('form');
});

it('leaves out the position in a list', function () {
    $errors = Validator::make(['lines' => [['quantity' => null]]], ['lines.*.quantity' => 'required'])->errors();

    expect($errors->first('lines.0.quantity'))->toBe('The quantity field is required.');
});

it('keeps a name the rules give themselves', function () use ($first) {
    expect($first(['form.name_en' => 'required'], ['form.name_en' => 'shop name']))->toBe('The shop name field is required.');
});

it('has the same field names in both languages', function () {
    expect(array_keys(trans('validation.attributes', [], 'ar')))->toEqualCanonicalizing(array_keys(trans('validation.attributes', [], 'en')));
});
