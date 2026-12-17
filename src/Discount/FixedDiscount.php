<?php
declare(strict_types=1);
namespace App\Discount;
use App\Contract\DiscountStrategyInterface;
use InvalidArgumentException;
//dipakai buat potongan harga langsung dalam rupiah
//klo nominal diskon minus, langsung ditolak
final class FixedDiscount implements DiscountStrategyInterface
{
    public function __construct(
        private string $label,
        private int $amount
    ) {
        if ($this->amount < 0) {
            throw new InvalidArgumentException('Nominal diskon tidak boleh negatif.');
        }
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    //potongan jangan sampe melebihi subtotal
    public function calculate(int $subtotal): int
    {
        if ($subtotal <= 0 || $this->amount === 0) {
            return 0;
        }

        return min($this->amount, $subtotal);
    }
}