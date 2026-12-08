<?php

namespace Tests\Unit;

use App\Rules\BrazilianDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BrazilianDocumentTest extends TestCase
{
    #[DataProvider('documents')]
    public function test_checks_document_format_and_both_check_digits(mixed $document, bool $valid): void
    {
        $failed = false;
        (new BrazilianDocument)->validate('document', $document, function () use (&$failed) {
            $failed = true;
        });
        $this->assertSame($valid, ! $failed);
    }

    public static function documents(): array
    {
        return [
            ['52998224725', true],
            ['11222333000181', true],
            ['12ABC34501DE35', true],
            ['52998224724', false],
            ['11222333000180', false],
            ['12ABC34501DE34', false],
            ['11111111111', false],
            ['00000000000000', false],
            ['wrong', false],
            [[], false],
        ];
    }
}
