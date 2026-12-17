<?php
declare(strict_types=1);
namespace App\Entity;
use InvalidArgumentException;
//gabungin produk dan jumlah beli dalam satu baris
final class OrderItem
{
    //validasi jumlah beli minimal 1 agar tidak ada item 0 atau minus
    public function __construct(
        private AbstractProduct $product,
        private int $quantity
    ) {
        if ($this->quantity < 1) {
            throw new InvalidArgumentException('Jumlah item minimal 1.');
        }
    }

    public function getProduct(): AbstractProduct
    {
        return $this->product;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    //hitung total harga item
    public function getSubtotal(): int
    {
        return $this->product->getPrice() * $this->quantity;
    }
}