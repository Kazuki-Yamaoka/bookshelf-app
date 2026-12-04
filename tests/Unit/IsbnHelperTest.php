<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class IsbnHelperTest extends TestCase
{
    /**
     * 入力文字列から数字のみを取り出し、13桁であれば返し、それ以外は null を返す
     */
    private function normalizeIsbn13(string $input): ?string
    {
        $digitsOnly = preg_replace('/[^0-9]/', '', $input) ?? '';

        return strlen($digitsOnly) === 13 ? $digitsOnly : null;
    }

    /**
     * ハイフンや空白を含む13桁ISBNが数字13桁に整形され、桁数不足や空文字は null になるか確認
     */
    public function test_normalize_isbn13_strips_hyphens_and_validates_length(): void
    {
        $this->assertSame('9784873119038', $this->normalizeIsbn13('978-4-87311-903-8'));
        $this->assertSame('9784873119038', $this->normalizeIsbn13(' 9784873119038 '));
        $this->assertNull($this->normalizeIsbn13('12345'));
        $this->assertNull($this->normalizeIsbn13(''));
    }
}
