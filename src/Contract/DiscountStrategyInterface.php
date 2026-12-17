<?php
declare(strict_types=1);
namespace App\Contract;
//aturan wajib buat semua jenis diskon(potongan harga/presentase) 
interface DiscountStrategyInterface
{
    public function calculate(int $subtotal): int;
    public function getLabel(): string;
}