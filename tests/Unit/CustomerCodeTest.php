<?php

namespace Tests\Unit;

use App\Models\Customers;
use PHPUnit\Framework\TestCase;

class CustomerCodeTest extends TestCase
{
    public function test_code_uses_padded_id_and_last_five_tazkira_digits(): void
    {
        $this->assertSame('C-01-12345', Customers::codeFor(1, '1400-0101-12345'));
        $this->assertSame('C-10-67890', Customers::codeFor(10, '1234567890'));
        $this->assertSame('C-1234-12345', Customers::codeFor(1234, '12345'));
    }

    public function test_eastern_arabic_and_persian_digits_count(): void
    {
        $this->assertSame('C-07-12345', Customers::codeFor(7, '۱۴۰۰-١٢٣٤٥'));
    }

    public function test_missing_or_short_tazkira_is_padded_with_zeros(): void
    {
        $this->assertSame('C-03-00000', Customers::codeFor(3, null));
        $this->assertSame('C-03-00042', Customers::codeFor(3, 'No. 42'));
    }
}
