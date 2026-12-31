<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Names a nested field by its last part: dashboard pages keep their fields in an array (`form.name_en`), and Laravel then wrote
 * "The form.name en field is required". `validation.attributes` is asked for that last part, else it is shown as words.
 * A name given on purpose (the rules' own attribute names, or a translation of the full key) still comes first.
 */
class ReadableValidator extends Validator
{
    public function getDisplayableAttribute($attribute)
    {
        $shown = parent::getDisplayableAttribute($attribute);

        if (! str_contains($attribute, '.') || $shown !== str_replace('_', ' ', Str::snake($attribute))) {
            return $shown;
        }

        // The position in a list (`items.0`) says nothing to the reader.
        $parts = array_filter(explode('.', $attribute), fn (string $part) => $part !== '*' && ! ctype_digit($part));

        return $parts === [] ? $shown : parent::getDisplayableAttribute(end($parts));
    }
}
