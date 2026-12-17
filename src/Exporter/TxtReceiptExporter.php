<?php
declare(strict_types=1);
namespace App\Exporter;
use App\Contract\ReceiptExporterInterface;
use App\Entity\Order;
use RuntimeException;
//mencetak struk transaksi order ke file txt
final class TxtReceiptExporter implements ReceiptExporterInterface
{
    public function __construct(
        private string $outputDir
    ) {
        //buat folder output struk kalau blm ada
        if (!is_dir($this->outputDir) && !mkdir($this->outputDir, 0777, true) && !is_dir($this->outputDir)) {
            throw new RuntimeException("Gagal membuat direktori struk: {$this->outputDir}");
        }
    }

    /** @param string[] $fulfillmentNotes */
    public function export(
        Order $order,
        array $fulfillmentNotes,
        int $discountAmount,
        string $discountLabel
    ): string {
        //itung ulang angka ringkasan dan amankan nilai diskon
        $subtotal = $order->getSubtotal();
        $shipping = $order->getTotalShippingCost();
        $safeDiscount = max(0, min($discountAmount, $subtotal));
        $grandTotal = ($subtotal - $safeDiscount) + $shipping;

        //Susun baris teks struk mulai dari header dan info pesanan
        $lines = [
            '========================================',
            '           MINI POS RECEIPT             ',
            '========================================',
            'Order ID : ' . $order->getId(),
            'Status   : ' . $order->getStatus()->value,
            '----------------------------------------',
        ];
        //masukkan rincian tiap barang yg dibeli
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            $qty = $item->getQuantity();
            $lineSubtotal = $item->getSubtotal();
            $lines[] = sprintf('%s (%s)', $product->getName(), $product->getSku());
            $lines[] = sprintf(
                '  %d x Rp%s = Rp%s',
                $qty,
                number_format($product->getPrice(), 0, ',', '.'),
                number_format($lineSubtotal, 0, ',', '.')
            );
        }
        //masukkan catatan pemenuhan
        $lines[] = '----------------------------------------';
        $lines[] = 'Catatan Pemenuhan:';
        foreach ($fulfillmentNotes as $note) {
            $subLines = preg_split('/\R/', $note) ?: [$note];
            foreach ($subLines as $idx => $subLine) {
                $lines[] = ($idx === 0 ? '- ' : '  ') . $subLine;
            }
        }
        //ringkasan pembayaran
        $lines[] = '----------------------------------------';
        $lines[] = sprintf('Subtotal : Rp%s', number_format($subtotal, 0, ',', '.'));
        $lines[] = sprintf('Diskon   : -Rp%s (%s)', number_format($safeDiscount, 0, ',', '.'), $discountLabel);
        $lines[] = sprintf('Ongkir   : Rp%s', number_format($shipping, 0, ',', '.'));
        $lines[] = sprintf('Total    : Rp%s', number_format($grandTotal, 0, ',', '.'));
        $lines[] = '========================================';

        //bungkus tiap baris biar nggak lewat dari lebar 40 karakter (sesuai garis '===')
        $wrappedLines = [];
        foreach ($lines as $line) {
            foreach (explode(PHP_EOL, wordwrap($line, 40, PHP_EOL, true)) as $wLine) {
                $wrappedLines[] = $wLine;
            }
        }
        //simpan isi struk ke file TRX-<OrderId>.txt
        $filename = rtrim($this->outputDir, '/\\') . DIRECTORY_SEPARATOR . 'TRX-' . $order->getId() . '.txt';
        $content = implode(PHP_EOL, $wrappedLines) . PHP_EOL;

        if (file_put_contents($filename, $content) === false) {
            throw new RuntimeException("Gagal menulis file struk: {$filename}");
        }

        return $filename;
    }
}