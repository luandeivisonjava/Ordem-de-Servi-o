<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class SafeServiceOrderPhoto implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $image = $value instanceof UploadedFile && $value->isValid() ? @getimagesize($value->getRealPath()) : false;
        if ($image === false || ! in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $fail('Envie uma fotografia JPEG, PNG ou WebP com conteúdo de imagem válido.');
        }
    }
}
