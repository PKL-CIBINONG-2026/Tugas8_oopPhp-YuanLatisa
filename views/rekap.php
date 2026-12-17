<?php
declare(strict_types=1);
use App\Entity\AbstractProduct;
//lokasi file rekap CSV dan folder penyimpanan struk transaksi
$salesFile = __DIR__ . '/../storage/sales.csv';
$receiptsDir = __DIR__ . '/../storage/receipts';
$rows = [];
$headers = [];
$readError = null;

//bersihkan nilai angka uang (termasuk tanda minus untuk diskon) menjadi integer
$parseMoney = static function (string $rawValue): int {
    $cleaned = preg_replace('/[^\d-]/', '', $rawValue);
    if ($cleaned === null || $cleaned === '' || $cleaned === '-') {
        return 0;
    }

    return (int) $cleaned;
};

//baca dan bersihkan baris data transaksi dari sales.csv
if (is_file($salesFile)) {
    if (!is_readable($salesFile)) {
        $readError = 'File rekap penjualan tidak dapat dibaca.';
    } else {
        $handle = fopen($salesFile, 'rb');
        if ($handle === false) {
            $readError = 'Gagal membuka file rekap penjualan.';
        } else {
            $lineIndex = 0;
            while (($data = fgetcsv($handle)) !== false) {
                if ($data === [null] || $data === []) {
                    continue;
                }

                $trimmed = array_map(static fn ($col): string => trim((string) $col), $data);
                $isAllEmpty = count(array_filter($trimmed, static fn (string $v): bool => $v !== '')) === 0;
                if ($isAllEmpty) {
                    continue;
                }

                //baris pertama dianggap header jika bukan kode order ORD-...
                if ($lineIndex === 0 && !str_starts_with(strtoupper($trimmed[0] ?? ''), 'ORD-')) {
                    $headers = $trimmed;
                } else {
                    $rows[] = $trimmed;
                }

                $lineIndex++;
            }
            fclose($handle);
        }
    }
}

//petakan referensi SKU dan nama produk dari katalog untuk pencocokan item
$catalogBySku = [];
$catalogByNameLower = [];
if (isset($products) && is_array($products)) {
    foreach ($products as $product) {
        if ($product instanceof AbstractProduct) {
            $sku = trim($product->getSku());
            $name = trim($product->getName());
            if ($sku !== '' && $name !== '') {
                $entry = ['sku' => $sku, 'name' => $name];
                $catalogBySku[strtoupper($sku)] = $entry;
                $catalogByNameLower[strtolower($name)] = $entry;
            }
        }
    }
}

//ekstrak rincian barang dan kuantitas per Order ID dari file struk TRX-<OrderId>.txt
$receiptItemsByOrder = [];
if (is_dir($receiptsDir)) {
    $txtFiles = glob(rtrim($receiptsDir, '/\\') . DIRECTORY_SEPARATOR . 'TRX-*.txt') ?: [];
    foreach ($txtFiles as $txtFile) {
        $baseName = pathinfo($txtFile, PATHINFO_FILENAME); // contoh: TRX-ORD-2026...
        if (!str_starts_with($baseName, 'TRX-')) {
            continue;
        }
        $orderId = strtoupper(substr($baseName, 4));
        if ($orderId === '') {
            continue;
        }

        $content = @file_get_contents($txtFile);
        if (!is_string($content) || $content === '') {
            continue;
        }

        $lines = preg_split('/\R/', $content) ?: [];
        $parsedItems = [];
        $pendingProduct = null;

        foreach ($lines as $line) {
            $trimmedLine = trim($line);
            if ($trimmedLine === '' || str_starts_with($trimmedLine, '===') || str_starts_with($trimmedLine, '---')) {
                $pendingProduct = null;
                continue;
            }

            //tangkap baris judul item berformat: "Nama Produk (SKU-001)"
            if (preg_match('/^(.+?)\s+\(([^()]+)\)$/', $trimmedLine, $m) === 1) {
                $itemName = trim($m[1]);
                $itemSku = strtoupper(trim($m[2]));
                $ref = $catalogBySku[$itemSku] ?? ['sku' => $itemSku, 'name' => $itemName];
                $pendingProduct = $ref;
                continue;
            }

            //tangkap baris kuantitas & harga berformat: "2 x Rp450.000 = Rp900.000"
            if ($pendingProduct !== null && preg_match('/^(\d+)\s+x\s+Rp/i', $trimmedLine, $qtyMatch) === 1) {
                $qty = (int) $qtyMatch[1];
                if ($qty > 0) {
                    $key = $pendingProduct['sku'];
                    if (!isset($parsedItems[$key])) {
                        $parsedItems[$key] = [
                            'name' => $pendingProduct['name'],
                            'qty' => 0,
                        ];
                    }
                    $parsedItems[$key]['qty'] += $qty;
                }
                $pendingProduct = null;
            }
        }

        if ($parsedItems !== []) {
            $receiptItemsByOrder[$orderId] = $parsedItems;
        }
    }
}

//susun ringkasan barang dibeli per baris transaksi berdasarkan Order ID atau referensi katalog
$resolveItemsSummary = static function (array $row) use ($receiptItemsByOrder, $catalogBySku, $catalogByNameLower): string {
    $firstCol = strtoupper(trim((string) ($row[0] ?? '')));
    if ($firstCol !== '' && isset($receiptItemsByOrder[$firstCol])) {
        $parts = array_map(
            static fn (array $item): string => $item['name'] . ' (' . $item['qty'] . 'x)',
            array_values($receiptItemsByOrder[$firstCol])
        );
        return implode(', ', $parts);
    }

    //fallback jika baris CSV langsung memuat SKU atau nama produk katalog
    foreach ($row as $cell) {
        $val = trim((string) $cell);
        if ($val === '') {
            continue;
        }
        $upper = strtoupper($val);
        if (isset($catalogBySku[$upper])) {
            return $catalogBySku[$upper]['name'];
        }
        $lower = strtolower($val);
        if (isset($catalogByNameLower[$lower])) {
            return $catalogByNameLower[$lower]['name'];
        }
    }

    return '-';
};

//tentukan jumlah kolom maksimum dan lengkapi header default bila file CSV tanpa header
$maxCols = 0;
if ($headers !== []) {
    $maxCols = max($maxCols, count($headers));
}
if ($rows !== []) {
    $maxCols = max($maxCols, max(array_map('count', $rows)));
}

if ($headers === [] && $maxCols > 0) {
    for ($i = 0; $i < $maxCols; $i++) {
        $headers[] = 'Column ' . ($i + 1);
    }
}

//deteksi indeks kolom bernilai uang agar otomatis diformat ke Rupiah
$moneyColIndices = [];
foreach ($headers as $idx => $colName) {
    $lower = strtolower($colName);
    if (
        str_contains($lower, 'subtotal')
        || str_contains($lower, 'diskon')
        || str_contains($lower, 'discount')
        || str_contains($lower, 'ongkir')
        || str_contains($lower, 'shipping')
        || str_contains($lower, 'total')
        || str_contains($lower, 'bayar')
        || str_contains($lower, 'harga')
    ) {
        $moneyColIndices[] = $idx;
    }
}
?>

<h1>Rekap Penjualan</h1>

<!-- tampilkan pesan error jika file rekap gagal dibaca -->
<?php if ($readError !== null): ?>
  <div class="alert error">
    <?= htmlspecialchars($readError, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<!-- tabel riwayat transaksi penjualan -->
<div class="card">
  <h2>Riwayat Transaksi</h2>

  <?php if ($rows === []): ?>
    <p>Belum ada transaksi yang tercatat.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table>
        <thead>
          <tr>
            <?php foreach ($headers as $col): ?>
              <th><?= htmlspecialchars($col, ENT_QUOTES, 'UTF-8') ?></th>
            <?php endforeach; ?>
            <th>Barang Dibeli</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php $itemsSummary = $resolveItemsSummary($row); ?>
            <tr>
              <?php for ($i = 0; $i < $maxCols; $i++): ?>
                <?php
                $rawCell = $row[$i] ?? '-';
                $isMoneyCol = in_array($i, $moneyColIndices, true);

                if ($rawCell === '') {
                    $displayVal = '-';
                } elseif ($isMoneyCol && preg_match('/^-?\d+$/', preg_replace('/[^\d-]/', '', $rawCell) ?? '') === 1) {
                    $displayVal = formatRupiah($parseMoney($rawCell));
                } else {
                    $displayVal = $rawCell;
                }
                ?>
                <td><?= htmlspecialchars($displayVal, ENT_QUOTES, 'UTF-8') ?></td>
              <?php endfor; ?>
              <td><?= htmlspecialchars($itemsSummary, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>