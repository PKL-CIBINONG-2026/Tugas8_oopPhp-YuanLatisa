<?php
declare(strict_types=1);
namespace App\Entity;
//class induk produk yg menyimpan data umum(SKU, nama, harga) dan
//mewajibkan class anak nentuin cara hitung ongkir dan memproses barang saat dibeli
abstract class AbstractProduct
{
    public function __construct(
        protected string $sku,
        protected string $name,
        protected int $price
    ) {
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    //buat aturan, gmn nanti punya rumus sendiri sesuai jenis barangnya.
    abstract public function calculateShippingCost(int $qty): int;

    //proses penyiapan barang pas dibeli(kurangi stok barang fisik, atau bikin kode lisensi barang digital)
    abstract public function fulfill(int $qty): string;
}