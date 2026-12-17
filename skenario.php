<?php
// declare(strict_types=1);
// require_once __DIR__ . '/autoload.php';
// use App\Contract\ReceiptExporterInterface;
// use App\Discount\FixedDiscount;
// use App\Discount\MinimumSpendDiscount;
// use App\Discount\PercentageDiscount;
// use App\Entity\Order;
// use App\Exception\InvalidOrderStateException;
// use App\Exception\OutOfStockException;
// use App\Exporter\CsvSalesReporter;
// use App\Exporter\TxtReceiptExporter;
// use App\Repository\JsonProductRepository;
// use App\Service\CheckoutService;

// final class CsvReceiptExporterAdapter implements ReceiptExporterInterface
// {
//     public function __construct(
//         private CsvSalesReporter $reporter,
//         private ?ReceiptExporterInterface $fallbackExporter = null
//     ) {
//     }

//     /** @param string[] $fulfillmentNotes */
//     public function export(
//         Order $order,
//         array $fulfillmentNotes,
//         int $discountAmount,
//         string $discountLabel
//     ): string {
//         $csvPath = $this->reporter->appendOrder($order, $discountAmount);

//         if ($this->fallbackExporter !== null) {
//             $this->fallbackExporter->export($order, $fulfillmentNotes, $discountAmount, $discountLabel);
//         }

//         return $csvPath;
//     }
// }

// $productsPath = __DIR__ . '/storage/products.json';
// $receiptsDir = __DIR__ . '/storage/receipts';
// $salesCsvPath = __DIR__ . '/storage/sales.csv';

// $repo = new JsonProductRepository($productsPath);
// $txtExporter = new TxtReceiptExporter($receiptsDir);
// $csvReporter = new CsvSalesReporter($salesCsvPath);

// echo "=== SKENARIO 1: Transaksi Hybrid Normal ===" . PHP_EOL;
// $order1 = new Order('001');
// try {
//     $kb = $repo->findBySku('KB-001');
//     $ebook = $repo->findBySku('EB-003');

//     $order1->addItem($kb, 1);
//     $order1->addItem($ebook, 1);

//     $service1 = new CheckoutService($repo, $txtExporter);
//     $discount1 = new PercentageDiscount('Diskon 10% (Maks Rp50.000)', 10.0, 50000);
//     $result1 = $service1->checkout($order1, $discount1);

//     echo "Status Order : {$order1->getStatus()->value}" . PHP_EOL;
//     echo "Subtotal     : Rp" . number_format($result1['subtotal'], 0, ',', '.') . PHP_EOL;
//     echo "Diskon       : -Rp" . number_format($result1['discount'], 0, ',', '.') . PHP_EOL;
//     echo "Ongkir       : Rp" . number_format($result1['shipping'], 0, ',', '.') . PHP_EOL;
//     echo "Total Bayar  : Rp" . number_format($result1['total'], 0, ',', '.') . PHP_EOL;
//     echo "File Struk   : {$result1['receipt_path']}" . PHP_EOL;
//     foreach ($result1['fulfillment_notes'] as $note) {
//         echo "Catatan      : {$note}" . PHP_EOL;
//     }
// } catch (Throwable $e) {
//     echo "[ERROR SKENARIO 1] " . $e->getMessage() . PHP_EOL;
// }
// echo PHP_EOL;

// echo "=== SKENARIO 2: MinimumSpendDiscount & CSV Reporter ===" . PHP_EOL;
// try {
//     $mouse = $repo->findBySku('MS-002');
//     $course = $repo->findBySku('CS-004');

//     $order2 = new Order('002');
//     $order2->addItem($mouse, 1);
//     $order2->addItem($course, 1);

//     $csvAdapter = new CsvReceiptExporterAdapter($csvReporter, $txtExporter);
//     $service2 = new CheckoutService($repo, $csvAdapter);
//     $discount2 = new MinimumSpendDiscount(
//         300000,
//         new FixedDiscount('Potongan Rp30.000', 30000)
//     );

//     $result2 = $service2->checkout($order2, $discount2);

//     echo "Status Order : {$order2->getStatus()->value}" . PHP_EOL;
//     echo "Subtotal     : Rp" . number_format($result2['subtotal'], 0, ',', '.') . PHP_EOL;
//     echo "Diskon       : -Rp" . number_format($result2['discount'], 0, ',', '.') . PHP_EOL;
//     echo "Ongkir       : Rp" . number_format($result2['shipping'], 0, ',', '.') . PHP_EOL;
//     echo "Total Bayar  : Rp" . number_format($result2['total'], 0, ',', '.') . PHP_EOL;
//     echo "File CSV     : {$result2['receipt_path']}" . PHP_EOL;
//     foreach ($result2['fulfillment_notes'] as $note) {
//         echo "Catatan      : {$note}" . PHP_EOL;
//     }
// } catch (Throwable $e) {
//     echo "[ERROR SKENARIO 2] " . $e->getMessage() . PHP_EOL;
// }
// echo PHP_EOL;

// echo "=== SKENARIO 3: Uji Stok Habis (OutOfStockException) ===" . PHP_EOL;
// try {
//     $mouse = $repo->findBySku('MS-002');
//     $order3 = new Order('003');
//     $order3->addItem($mouse, 10);

//     $service3 = new CheckoutService($repo, $txtExporter);
//     $service3->checkout($order3, new FixedDiscount('Tanpa Diskon', 0));
// } catch (OutOfStockException $e) {
//     echo "[TERTANGKAP OutOfStockException] " . $e->getMessage() . PHP_EOL;
// } catch (Throwable $e) {
//     echo "[ERROR LAIN SKENARIO 3] " . $e->getMessage() . PHP_EOL;
// }
// echo PHP_EOL;

// echo "=== SKENARIO 4: Uji Integritas State (InvalidOrderStateException) ===" . PHP_EOL;
// try {
//     $ebook = $repo->findBySku('EB-003');
//     $order1->addItem($ebook, 1);
// } catch (InvalidOrderStateException $e) {
//     echo "[TERTANGKAP InvalidOrderStateException] " . $e->getMessage() . PHP_EOL;
// } catch (Throwable $e) {
//     echo "[ERROR LAIN SKENARIO 4] " . $e->getMessage() . PHP_EOL;
// }