<?php
declare(strict_types=1);
namespace App\Contract;
use App\Entity\AbstractProduct;
//buat ngatur baca/simpan data produk
interface ProductRepositoryInterface {
    //cari 1 produk, klo gak ada lempar ke exception
    public function findBySku(string $sku): AbstractProduct;

    //simpan perubahan 1 produk (misalnya stok berkurang setelah dibeli)
    public function save(AbstractProduct $product): void;

    //ambil semua produk dalam bentuk array berisi objek AbstractProduct
    /** @return AbstractProduct[] */
    public function findAll(): array;
}