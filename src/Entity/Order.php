<?php
declare(strict_types=1);
namespace App\Entity;
use App\Entity\OrderStatus;
use App\Exception\InvalidOrderStateException;
use DateTimeImmutable;
use InvalidArgumentException;
//wadah utama satu transaksi/pesanan
final class Order
{
    /** @var list<OrderItem> */
    private array $items = [];
    private OrderStatus $status;
    private DateTimeImmutable $createdAt;

    public function __construct(
        private string $id
    ) {
        if (trim($this->id) === '') {
            throw new InvalidArgumentException('ID pesanan tidak boleh kosong.');
        }
        //order baru mulai dari draft dan nyatat waktu dibuat
        $this->status = OrderStatus::DRAFT;
        $this->createdAt = new DateTimeImmutable();
    }

    //menambah item saat order masih berstatus DRAFT
    public function addItem(AbstractProduct $product, int $qty): void
    {
        if ($this->status !== OrderStatus::DRAFT) {
            throw new InvalidOrderStateException(
                "Tidak bisa menambah item pada order '{$this->id}' karena status '{$this->status->value}'."
            );
        }

        $this->items[] = new OrderItem($product, $qty);
    }

    //mengubah status saat ini(DRAFT) menjadi PAID
    public function markAsPaid(): void
    {
        if ($this->status !== OrderStatus::DRAFT) {
            throw new InvalidOrderStateException(
                "Order '{$this->id}' tidak bisa ditandai PAID dari status '{$this->status->value}'."
            );
        }

        $this->status = OrderStatus::PAID;
    }

    //total harga semua item sebelum ongkir dan diskon
    public function getSubtotal(): int
    {
        $total = 0;

        foreach ($this->items as $item) {
            $total += $item->getSubtotal();
        }

        return $total;
    }

    //jumlahkan ongkos kirim seluruh item lewat polymorphism
    public function getTotalShippingCost(): int
    {
        $totalShipping = 0;

        foreach ($this->items as $item) {
            $totalShipping += $item->getProduct()->calculateShippingCost($item->getQuantity());
        }

        return $totalShipping;
    }

    public function getId(): string
    {
        return $this->id;
    }

    /** @return list<OrderItem> */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}