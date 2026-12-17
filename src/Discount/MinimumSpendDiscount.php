<?php
declare(strict_types=1);
namespace App\Discount;
use App\Contract\DiscountStrategyInterface;
use InvalidArgumentException;
//dipakai buat ngasih syarat minimal belanja sebelum diskon jalan
final class MinimumSpendDiscount implements DiscountStrategyInterface
{
    //bungkus strategi diskon lain, jadi hanya aktif jika subtotal memenuhi minimal belanja
    public function __construct(
        private int $minimumSpend,
        private DiscountStrategyInterface $discount
    ) {
        if ($this->minimumSpend < 0) {
            throw new InvalidArgumentException('Minimal belanja tidak boleh negatif.');
        }
    }

    //potongan hanya berlaku jika subtotal >= minimal belanja
    public function calculate(int $subtotal): int
    {
        if ($subtotal < $this->minimumSpend) {
            return 0;
        }

        return $this->discount->calculate($subtotal);
    }
    
    //menampilkan label diskon+info minimal belanjanya biar jelas di kasir
    public function getLabel(): string
    {
        $formattedMin = number_format($this->minimumSpend, 0, ',', '.');

        return "{$this->discount->getLabel()} (Min. Rp{$formattedMin})";
    }
}