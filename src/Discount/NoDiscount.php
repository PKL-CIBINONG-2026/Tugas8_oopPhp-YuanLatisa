<?php
declare(strict_types=1);
namespace App\Discount;
use App\Contract\DiscountStrategyInterface;
//kalau tidak ada diskon
final class NoDiscount implements DiscountStrategyInterface
{
    public function calculate(int $subtotal): int
    {
        return 0;
    }

    public function getLabel(): string
    {
        return 'Tanpa Diskon';
    }
}