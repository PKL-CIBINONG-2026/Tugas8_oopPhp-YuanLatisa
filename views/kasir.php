<?php
declare(strict_types=1);
use App\Contract\DiscountStrategyInterface;
use App\Discount\FixedDiscount;
use App\Discount\MinimumSpendDiscount;
use App\Discount\NoDiscount;
use App\Discount\PercentageDiscount;
use App\Entity\AbstractProduct;
use App\Entity\DigitalProduct;
use App\Entity\Order;
use App\Entity\PhysicalProduct;
use App\Exception\InvalidOrderStateException;
use App\Exception\OutOfStockException;
use App\Exception\ProductNotFoundException;
use App\Exporter\CsvSalesReporter;
use App\Service\CheckoutService;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

//inisialisasi nilai default state transaksi di session
$_SESSION['cart'] ??= [];
$_SESSION['cashier_items'] ??= [];
$_SESSION['last_receipt'] ??= null;

$error = null;
//ambil pesan flash sekali pakai  (misalnya alert saat coba pindah halaman ketika transaksi aktif)
$info = $_SESSION['cashier_flash'] ?? null;
unset($_SESSION['cashier_flash']);

$warnings = [];

//normalisasi input uang bayar dari format ribuan menjadi angka bulat
$rawCashPaid = (string) ($_POST['cash_paid'] ?? '');
$cleanCashPaid = preg_replace('/\D+/', '', $rawCashPaid) ?? '';
$cashPaid = max(0, (int) $cleanCashPaid);

//menentukan strategi diskon otomatis: produk digital dapat diskon persentase/potongan minimal belanja
$resolveDiscount = static function (array $entries, int $subtotal): DiscountStrategyInterface {
    if ($entries === [] || $subtotal <= 0) {
        return new NoDiscount();
    }

    foreach ($entries as $entry) {
        if (($entry['product'] ?? null) instanceof DigitalProduct) {
            return new PercentageDiscount('Diskon 10% Produk Digital (Maks Rp50.000)', 10.0, 50000);
        }
    }

    if ($subtotal >= 300000) {
        return new MinimumSpendDiscount(300000, new FixedDiscount('Potongan Rp30.000', 30000));
    }

    return new NoDiscount();
};

//validasi kelayakan item seperti qty minimal 1, harga valid, dan stok fisik mencukupi
$assertValidItem = static function (AbstractProduct $product, int $qty): void {
    if ($qty <= 0) {
        throw new \InvalidArgumentException("Jumlah produk {$product->getName()} ({$product->getSku()}) minimal 1.");
    }

    if ($product->getPrice() < 0) {
        throw new \InvalidArgumentException("Harga produk {$product->getName()} ({$product->getSku()}) tidak valid.");
    }

    if ($product instanceof PhysicalProduct) {
        $stock = $product->getStock();
        if ($stock <= 0 || $qty > $stock) {
            throw new OutOfStockException(
                "Produk {$product->getName()} ({$product->getSku()}) habis atau stok tidak cukup (tersisa {$stock}, diminta {$qty})."
            );
        }
    }
};

//menambahkan informasi uang dibayar dan kembalian ke akhir file struk teks jika belum tercatat
$appendPaymentToReceiptFile = static function (string $receiptPath, int $cashPaid, int $change): void {
    if ($receiptPath === '' || !is_file($receiptPath) || !is_writable($receiptPath)) {
        return;
    }

    $currentContent = file_get_contents($receiptPath);
    if ($currentContent === false || str_contains($currentContent, 'Uang Dibayar')) {
        return;
    }

    $paymentBlock = PHP_EOL
        . "Uang Dibayar : " . formatRupiah($cashPaid) . PHP_EOL
        . "Kembalian    : " . formatRupiah($change) . PHP_EOL;

    file_put_contents($receiptPath, $paymentBlock, FILE_APPEND | LOCK_EX);
};

//aksi setelah selesai bayar: bersihkan sesi struk & kasir lalu kembali ke katalog
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'back_to_catalog') {
    $_SESSION['last_receipt'] = null;
    $_SESSION['cashier_items'] = [];
    header('Location: ?page=katalog');
    exit;
}

//aksi cancel transaksi sebelum bayar: hapus item checkout dari cart dan kosongkan sesi kasir
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    $canceledSkus = [];
    foreach ($_SESSION['cashier_items'] as $item) {
        if (is_array($item)) {
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku !== '') {
                $canceledSkus[] = $sku;
            }
        }
    }

    if ($canceledSkus !== [] && is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = array_values(array_filter(
            $_SESSION['cart'],
            static fn ($row): bool => is_array($row) && !in_array((string) ($row['sku'] ?? ''), $canceledSkus, true)
        ));
    }

    $_SESSION['cashier_items'] = [];
    $_SESSION['last_receipt'] = null;
    header('Location: ?page=katalog');
    exit;
}

// menerima daftar item terpilih dari keranjang saat memulai sesi kasir baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists('cart_items', $_POST)) {
    if ($_SESSION['cashier_items'] !== [] || $_SESSION['last_receipt'] !== null) {
        $info = 'Masih ada transaksi atau struk kasir yang aktif. Selesaikan pembayaran atau klik "Cancel Transaksi" dulu.';
    } else {
        $rawItems = json_decode((string) $_POST['cart_items'], true);
        $postedItems = is_array($rawItems) ? $rawItems : [];

        //fallback ke item yang dicentang di session cart jika payload POST kosong
        if ($postedItems === [] && $_SESSION['cart'] !== []) {
            foreach ($_SESSION['cart'] as $row) {
                if (is_array($row) && ($row['selected'] ?? true)) {
                    $postedItems[] = [
                        'sku' => $row['sku'] ?? '',
                        'qty' => $row['qty'] ?? 0,
                    ];
                }
            }
        }

        if ($postedItems === []) {
            $warnings[] = 'Tidak ada item terpilih untuk dibawa ke kasir.';
        }

        $nextItems = [];
        foreach ($postedItems as $item) {
            if (!is_array($item)) {
                continue;
            }

            $sku = trim((string) ($item['sku'] ?? ''));
            $qty = (int) ($item['qty'] ?? 0);
            if ($sku === '') {
                $warnings[] = 'Ada item tanpa SKU yang dilewati.';
                continue;
            }
            if ($qty <= 0) {
                $warnings[] = "Jumlah produk SKU '{$sku}' tidak boleh 0 atau minus (minimal 1).";
                continue;
            }

            try {
                $product = $repo->findBySku($sku);
                $assertValidItem($product, $qty);
                $nextItems[$product->getSku()] = [
                    'sku' => $product->getSku(),
                    'qty' => $qty,
                ];
            } catch (ProductNotFoundException) {
                $warnings[] = "Produk SKU '{$sku}' tidak ditemukan.";
            } catch (OutOfStockException | \InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        $_SESSION['cashier_items'] = array_values($nextItems);
    }
}

//menyusun entri produk aktif dari session kasir beserta objek entity-nya
$activeEntries = [];
foreach ($_SESSION['cashier_items'] as $item) {
    $sku = (string) ($item['sku'] ?? '');
    $qty = (int) ($item['qty'] ?? 0);
    if ($sku === '' || $qty <= 0) {
        continue;
    }

    try {
        $product = $repo->findBySku($sku);
        $activeEntries[] = [
            'product' => $product,
            'qty' => $qty,
        ];
    } catch (ProductNotFoundException) {
        $warnings[] = "Produk SKU '{$sku}' sudah tidak ada.";
    }
}

//menghitung estimasi subtotal, ongkir, diskon, total bayar, dan kembalian
$estSubtotal = 0;
$estShipping = 0;
foreach ($activeEntries as $entry) {
    /** @var AbstractProduct $product */
    $product = $entry['product'];
    $qty = (int) $entry['qty'];
    $estSubtotal += $product->getPrice() * $qty;
    $estShipping += $product->calculateShippingCost($qty);
}

$activeDiscount = $resolveDiscount($activeEntries, $estSubtotal);
$estDiscount = max(0, min($activeDiscount->calculate($estSubtotal), $estSubtotal));
$estTotal = max(0, ($estSubtotal - $estDiscount) + $estShipping);

//jika opsi 'Uang Pas' dicentang, nominal bayar disamakan otomatis dengan total bayar
$isExactCashChecked = isset($_POST['exact_cash']) && $_POST['exact_cash'] === '1';
if ($isExactCashChecked) {
    $cashPaid = $estTotal;
}
$estChange = $cashPaid - $estTotal;

//memproses pembayaran, pemotongan stok via CheckoutService, pencetakan struk, dan rekap CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cash_paid']) && !array_key_exists('cart_items', $_POST)) {
    try {
        if ($activeEntries === []) {
            throw new InvalidOrderStateException('Belum ada item di kasir.');
        }

        if ($cleanCashPaid === '' || $cashPaid <= 0) {
            throw new \InvalidArgumentException('Uang dibayar wajib diisi dan lebih dari Rp0.');
        }

        foreach ($activeEntries as $entry) {
            $assertValidItem($entry['product'], (int) $entry['qty']);
        }

        if ($cashPaid < $estTotal) {
            throw new InvalidOrderStateException(
                'Uang dibayar (' . formatRupiah($cashPaid) . ') kurang dari total bayar (' . formatRupiah($estTotal) . ').'
            );
        }

        $paidOrder = new Order('ORD-' . date('YmdHis'));
        $receiptItems = [];
        foreach ($activeEntries as $entry) {
            /** @var AbstractProduct $product */
            $product = $entry['product'];
            $qty = (int) $entry['qty'];
            $paidOrder->addItem($product, $qty);
            $receiptItems[] = [
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'qty' => $qty,
                'price' => $product->getPrice(),
                'line_total' => $product->getPrice() * $qty,
            ];
        }

        $discountStrategy = $resolveDiscount($activeEntries, $paidOrder->getSubtotal());
        $service = new CheckoutService($repo, $exporter);
        $result = $service->checkout($paidOrder, $discountStrategy);

        $finalTotal = (int) $result['total'];
        $finalChange = max(0, $cashPaid - $finalTotal);
        $receiptPath = (string) ($result['receipt_path'] ?? '');

        $appendPaymentToReceiptFile($receiptPath, $cashPaid, $finalChange);

        $salesReporter = new CsvSalesReporter(__DIR__ . '/../storage/sales.csv');
        $salesReporter->appendOrder($paidOrder, (int) $result['discount']);

        //simpan data struk untuk ditampilkan di tampilan rincian pembayaran
        $_SESSION['last_receipt'] = [
            'order_id' => $paidOrder->getId(),
            'status_label' => $paidOrder->getStatus()->label(),
            'discount_label' => $discountStrategy->getLabel(),
            'subtotal' => (int) $result['subtotal'],
            'discount' => (int) $result['discount'],
            'shipping' => (int) $result['shipping'],
            'total' => $finalTotal,
            'cash_paid' => $cashPaid,
            'change' => $finalChange,
            'receipt_path' => $receiptPath,
            'items' => $receiptItems,
        ];

        //hapus item yang sudah dibayar dari cart session
        $paidSkus = array_column($receiptItems, 'sku');
        if ($paidSkus !== [] && is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = array_values(array_filter(
                $_SESSION['cart'],
                static fn ($row): bool => is_array($row) && !in_array((string) ($row['sku'] ?? ''), $paidSkus, true)
            ));
        }

        //perbarui data produk dan daftar file struk terbaru setelah checkout berhasil
        $products = $repo->findAll();
        $receiptFiles = glob(rtrim($receiptsDir, '/\\') . DIRECTORY_SEPARATOR . '*.txt') ?: [];
        rsort($receiptFiles);

        $_SESSION['cashier_items'] = [];
        $activeEntries = [];
    } catch (ProductNotFoundException | OutOfStockException | InvalidOrderStateException | \InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (\Throwable $e) {
        $error = 'Terjadi kesalahan: ' . $e->getMessage();
    }
}

//flag penentu apakah halaman menampilkan struk hasil bayar atau form pembayaran aktif
$lastReceipt = $_SESSION['last_receipt'];
$hasActiveCheckout = $_SESSION['cashier_items'] !== [];
$isReceiptView = $lastReceipt !== null;
?>

<!-- header halaman dan tombol batal transaksi selama checkout berlangsung -->
<div class="page-head">
  <div>
    <h1>Pembayaran Kasir</h1>
    <?php if (!$isReceiptView && $hasActiveCheckout): ?>
      <p class="sub">Periksa daftar barang lalu masukkan nominal pembayaran.</p>
    <?php endif; ?>
  </div>

  <?php if (!$isReceiptView && $activeEntries !== []): ?>
    <form method="post" class="inline-form" onsubmit="return confirm('Batalkan transaksi ini dan kembali ke katalog?');">
      <input type="hidden" name="action" value="cancel">
      <button type="submit" class="btn-cancel-top">Cancel Transaksi</button>
    </form>
  <?php endif; ?>
</div>

<!-- blok notifikasi informasi, peringatan, dan error -->
<?php if ($info !== null): ?>
  <div class="alert peringatan"><?= htmlspecialchars($info, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php foreach ($warnings as $warning): ?>
  <div class="alert peringatan"><?= htmlspecialchars($warning, ENT_QUOTES, 'UTF-8') ?></div>
<?php endforeach; ?>

<?php if ($error !== null): ?>
  <div class="alert error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<?php if ($isReceiptView): ?>
  <!-- tampilan struk setelah pembayaran sukses -->
  <?php
  $receiptPath = (string) ($lastReceipt['receipt_path'] ?? '');
  $receiptContent = ($receiptPath !== '' && is_file($receiptPath))
      ? (string) file_get_contents($receiptPath)
      : '';
  ?>
  <div class="alert sukses">
    Transaksi <strong><?= htmlspecialchars((string) $lastReceipt['order_id'], ENT_QUOTES, 'UTF-8') ?></strong> berhasil
    (Status: <?= htmlspecialchars((string) $lastReceipt['status_label'], ENT_QUOTES, 'UTF-8') ?>).
  </div>

  <div class="card">
    <h2>Rincian Pembayaran &amp; Struk</h2>

    <?php if ($receiptContent !== ''): ?>
      <pre class="struk-txt"><?= htmlspecialchars($receiptContent, ENT_QUOTES, 'UTF-8') ?></pre>
    <?php else: ?>
      <pre class="struk-txt"><?= htmlspecialchars(
        "Order: " . $lastReceipt['order_id'] . "\n"
        . "Status: " . $lastReceipt['status_label'] . "\n"
        . "Subtotal: " . formatRupiah((int) $lastReceipt['subtotal']) . "\n"
        . "Diskon: -" . formatRupiah((int) $lastReceipt['discount']) . "\n"
        . "Ongkir: " . formatRupiah((int) $lastReceipt['shipping']) . "\n"
        . "Total Bayar: " . formatRupiah((int) $lastReceipt['total']) . "\n"
        . "Uang Dibayar: " . formatRupiah((int) $lastReceipt['cash_paid']) . "\n"
        . "Kembalian: " . formatRupiah((int) $lastReceipt['change']),
        ENT_QUOTES,
        'UTF-8'
      ) ?></pre>
    <?php endif; ?>

    <p class="path">File: <?= htmlspecialchars($receiptPath, ENT_QUOTES, 'UTF-8') ?></p>

    <form method="post">
      <input type="hidden" name="action" value="back_to_catalog">
      <button type="submit">Kembali ke Katalog</button>
    </form>
  </div>
<?php else: ?>
  <!-- tabel daftar barang yang sedang diproses di kasir -->
  <div class="card">
    <h2>Daftar Barang</h2>

    <?php if ($activeEntries === []): ?>
      <p>Belum ada barang di kasir. Silakan buka <a href="?page=katalog">Katalog</a>.</p>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>SKU</th>
            <th>Produk</th>
            <th>Qty</th>
            <th>Harga</th>
            <th>Subtotal</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($activeEntries as $entry): ?>
            <?php
            /** @var AbstractProduct $product */
            $product = $entry['product'];
            $qty = (int) $entry['qty'];
            ?>
            <tr>
              <td><?= htmlspecialchars($product->getSku(), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($product->getName(), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= $qty ?></td>
              <td><?= formatRupiah($product->getPrice()) ?></td>
              <td><?= formatRupiah($product->getPrice() * $qty) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- ringkasan biaya dan form input nominal pembayaran -->
  <div class="card">
    <h2>Ringkasan &amp; Pembayaran</h2>

    <div class="ringkasan">
      <p>Subtotal: <strong><?= formatRupiah($estSubtotal) ?></strong></p>
      <p>Diskon Otomatis: <strong>-<?= formatRupiah($estDiscount) ?></strong></p>
      <p>Ongkir: <strong><?= formatRupiah($estShipping) ?></strong></p>
      <p class="total-highlight">Total Bayar: <strong><?= formatRupiah($estTotal) ?></strong></p>
      <p>Kembalian: <strong id="preview-change"><?= formatRupiah(max(0, $estChange)) ?></strong></p>
    </div>

    <form method="post" id="form-kasir">
      <label for="cash_paid">Uang Dibayar Pembeli (Rp)</label>
      <input
        type="text"
        inputmode="numeric"
        autocomplete="off"
        name="cash_paid"
        id="cash_paid"
        placeholder="Contoh: 10.000"
        value="<?= $cashPaid > 0 ? number_format($cashPaid, 0, ',', '.') : '' ?>"
        <?= $isExactCashChecked ? 'readonly' : '' ?>
        <?= $activeEntries === [] ? 'disabled' : 'required' ?>
      >

      <label class="checkbox-uang-pas" for="chk-uang-pas">
        <input
          type="checkbox"
          name="exact_cash"
          id="chk-uang-pas"
          value="1"
          <?= $isExactCashChecked ? 'checked' : '' ?>
          <?= $activeEntries === [] ? 'disabled' : '' ?>
        >
        <span>Bayar dengan <strong>Uang Pas</strong> (<?= formatRupiah($estTotal) ?>)</span>
      </label>

      <div class="form-actions">
        <button type="submit" <?= $activeEntries === [] ? 'disabled' : '' ?>>Bayar &amp; Cetak Struk</button>
      </div>
    </form>
  </div>

  <!-- script format titik ribuan otomatis, toggle Uang Pas, dan hitung kembalian realtime -->
  <script>
    (() => {
      const cashInput = document.getElementById('cash_paid');
      const exactCashCheckbox = document.getElementById('chk-uang-pas');
      const changePreview = document.getElementById('preview-change');
      if (!cashInput || !changePreview) return;

      const total = <?= (int) $estTotal ?>;
      const parseDigits = (val) => Number(String(val || '').replace(/\D+/g, '') || 0);
      const formatDots = (num) => Math.max(0, Math.round(num)).toLocaleString('id-ID');
      const formatIdr = (amount) => 'Rp' + formatDots(amount);

      //hitung ulang tampilan kembalian setiap kali nominal berubah
      const updateChange = () => {
        const paid = parseDigits(cashInput.value);
        const change = paid - total;
        changePreview.textContent = change < 0 ? '-' + formatIdr(Math.abs(change)) : formatIdr(change);
      };

      //sinkronkan status input saat checkbox Uang Pas diubah
      const syncExactCashState = () => {
        if (!exactCashCheckbox) return;
        if (exactCashCheckbox.checked) {
          cashInput.value = formatDots(total);
          cashInput.readOnly = true;
        } else {
          cashInput.readOnly = false;
          if (parseDigits(cashInput.value) === total) {
            cashInput.value = '';
          }
          cashInput.focus();
        }
        updateChange();
      };

      exactCashCheckbox?.addEventListener('change', syncExactCashState);
      cashInput.addEventListener('input', () => {
        const digits = parseDigits(cashInput.value);
        if (exactCashCheckbox && exactCashCheckbox.checked && digits !== total) {
          exactCashCheckbox.checked = false;
          cashInput.readOnly = false;
        }

        const rawStr = String(cashInput.value).replace(/\D+/g, '');
        cashInput.value = rawStr === '' ? '' : formatDots(Number(rawStr));
        updateChange();
      });
      cashInput.addEventListener('change', updateChange);
      updateChange();
    })();
  </script>
<?php endif; ?>