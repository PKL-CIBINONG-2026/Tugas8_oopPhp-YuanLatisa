<?php
declare(strict_types=1);
namespace App\Exporter;
use App\Entity\Order;
use RuntimeException;
//menulis rekap transaksi order ke file csv
final class CsvSalesReporter
{
    private const HEADERS = [
        'order_id',
        'status',
        'items_count',
        'subtotal',
        'discount',
        'shipping',
        'total',
    ];

    public function __construct(
        private string $filePath
    ) {
        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori laporan: {$dir}");
        }
    }

    //tambah 1 baris data rekap order ke akhir file CSV
    public function appendOrder(Order $order, int $discountAmount): string
    {
        //cek apakah file masih baru/kosong biar header kolom ditulis dulu
        $isNewFile = !file_exists($this->filePath) || filesize($this->filePath) === 0;
        $handle = fopen($this->filePath, 'ab');
        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV: {$this->filePath}");
        }
        try {
            if ($isNewFile) {
                fputcsv($handle, self::HEADERS);
            }
            //amankan nilai diskon biar gak minus atau lebih besar dari subtotal
            $subtotal = $order->getSubtotal();
            $shipping = $order->getTotalShippingCost();
            $safeDiscount = max(0, min($discountAmount, $subtotal));
            $total = ($subtotal - $safeDiscount) + $shipping;
            //itung total kuantitas seluruh barang yg ada di pesanan
            $itemCount = 0;
            foreach ($order->getItems() as $item) {
                $itemCount += $item->getQuantity();
            }

            fputcsv($handle, [
                $order->getId(),
                $order->getStatus()->value,
                $itemCount,
                $subtotal,
                $safeDiscount,
                $shipping,
                $total,
            ]);
        } finally {
            fclose($handle);
        }

        return $this->filePath;
    }
}