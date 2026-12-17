<?php
declare(strict_types=1);
namespace App\Service;
use App\Contract\DiscountStrategyInterface;
use App\Contract\ProductRepositoryInterface;
use App\Contract\ReceiptExporterInterface;
use App\Entity\Order;
use App\Entity\OrderStatus;
use App\Exception\InvalidOrderStateException;
//mengatur alur checkout secara terpusat dan bergantung pada interface
final class CheckoutService
{
    public function __construct(
        private ProductRepositoryInterface $productRepo,
        private ReceiptExporterInterface $exporter
    ) {
    }

    /**
     * @return array{
     *     subtotal: int,
     *     discount: int,
     *     shipping: int,
     *     total: int,
     *     fulfillment_notes: string[],
     *     receipt_path: string
     * }
     */
    public function checkout(Order $order, DiscountStrategyInterface $discount): array
    {
        //pastikan pesanan masih berstatus DRAFT sebelum di proses bayar
        if ($order->getStatus() !== OrderStatus::DRAFT) {
            throw new InvalidOrderStateException(
                "Order '{$order->getId()}' tidak bisa diproses karena statusnya '{$order->getStatus()->value}'."
            );
        }
        //tolak checkout kalau keranjang/pesanan masih kosong
        $items = $order->getItems();
        if ($items === []) {
            throw new InvalidOrderStateException("Order '{$order->getId()}' tidak memiliki item.");
        }

        //jalankan fulfill tiap item dulu agar stok/status tidak berubah jika ada yang gagal
        $fulfillmentNotes = [];
        foreach ($items as $item) {
            $fulfillmentNotes[] = $item->getProduct()->fulfill($item->getQuantity());
        }
        //hitung subtotal, ongkir, potongan diskon dan total akhir
        $subtotal = $order->getSubtotal();
        $shipping = $order->getTotalShippingCost();
        $discountAmount = max(0, min($discount->calculate($subtotal), $subtotal));
        $total = ($subtotal - $discountAmount) + $shipping;
        //simpan kondisi produk terbaru (misalnya stok fisik yg udh berkurang)
        foreach ($items as $item) {
            $this->productRepo->save($item->getProduct());
        }
        //ubah status pesanan jadi PAID setelah semua item berhasil di proses
        $order->markAsPaid();
        //cetak file struk
        $receiptPath = $this->exporter->export(
            $order,
            $fulfillmentNotes,
            $discountAmount,
            $discount->getLabel()
        );
        //kembalikan ringkasan hasil checkout biar bisa di pake di view
        return [
            'subtotal' => $subtotal,
            'discount' => $discountAmount,
            'shipping' => $shipping,
            'total' => $total,
            'fulfillment_notes' => $fulfillmentNotes,
            'receipt_path' => $receiptPath,
        ];
    }
}