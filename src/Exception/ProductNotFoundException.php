<?php
declare(strict_types=1);
namespace App\Exception;
use DomainException;
//dipakai pas kode barang/SKU yg dicari gak ketemu di data produk
//misalnya, kasir manggil SKU barang yg gak ada di daftar produk
final class ProductNotFoundException extends DomainException{}