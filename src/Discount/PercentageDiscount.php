<?php
declare(strict_types=1);
namespace App\Discount;
use App\Contract\DiscountStrategyInterface;
use InvalidArgumentException;
//dipakai buat diskon persen, dan bisa dikasih batas maksimal potongan
//biar diskonnya gak kebesaran kalau belanjaannya banyak
final class PercentageDiscount implements DiscountStrategyInterface
{
    //simpan
    public function __construct(
        private string $name,
        private float $percentage,
        private ?int $maxDiscount = null
    ) {
        if ($this->percentage < 0.0 || $this->percentage > 100.0) {
            throw new InvalidArgumentException('Persentase diskon harus di antara 0 sampai 100.');
        }

        if ($this->maxDiscount !== null && $this->maxDiscount < 0) {
            throw new InvalidArgumentException('Batas maksimal diskon tidak boleh negatif.');
        }
    }

    //itung persen dari subtotal pakai pembulatan (round), trus batasi klo lewat maxDiscount
    public function calculate(int $subtotal): int
    {
        if ($subtotal <= 0 || $this->percentage === 0.0) {
            return 0;
        }

        $discount = (int) round($subtotal * ($this->percentage / 100.0));

        if ($this->maxDiscount !== null) {
            return min($discount, $this->maxDiscount);
        }

        return $discount;
    }

    public function getLabel(): string
    {
        return $this->name;
    }
}