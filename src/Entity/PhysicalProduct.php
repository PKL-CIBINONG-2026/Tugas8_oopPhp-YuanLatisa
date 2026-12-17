<?php
declare(strict_types=1);
namespace App\Entity;
use App\Exception\OutOfStockException;
//produk fisik(punya berat, stok, itung ongkir per kg)
final class PhysicalProduct extends AbstractProduct {
    //isi data induk trus simpan berat dan stok awal
    public function __construct(
        string $sku, 
        string $name, 
        int $price,
        private int $weightGram,
        private int $stock
        ){
            parent::__construct($sku, $name, $price);
        }
        public function getWeightGram(): int {
            return $this->weightGram;
        }
        public function getStock(): int {
            return $this->stock;
        }
        //itung ongkir, 10000 per 1000g
        public function calculateShippingCost(int $qty): int {
            $totalWeightGram = $this->weightGram * $qty;
            $unitsOfThousandGram = (int) ceil($totalWeightGram/1000);
            return $unitsOfThousandGram * 10000;
        }
        //cek stok dulu, klo vukup baru kurangi stok dan balikin catatan kirim
        public function fulfill(int $qty): string{
            if ($qty > $this->stock) {
                throw new OutOfStockException(
                    "Stok {$this->name} ({$this->sku}) tidak cukup: diminta {$qty}, sisa {$this->stock}"
                );
            }
            $this->stock -= $qty;
            return "Kirim {$qty}x {$this->name} (Sisa stok: {$this->stock})";
        }
}