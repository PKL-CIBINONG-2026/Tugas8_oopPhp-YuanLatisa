<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

//inisialisasi nilai default state aplikasi di session
$_SESSION['cart'] ??= [];
$_SESSION['cashier_items'] ??= [];
$_SESSION['last_receipt'] ??= null;

//muat autoloader kelas aplikasi (PSR-4 / namespace App\)
require_once __DIR__ . '/autoload.php';

use App\Exporter\TxtReceiptExporter;
use App\Repository\JsonProductRepository;

//inisialisasi repository produk, exporter struk, dan path penyimpanan
$productsPath = __DIR__ . '/storage/products.json';
$receiptsDir = __DIR__ . '/storage/receipts';
$repo = new JsonProductRepository($productsPath);
$exporter = new TxtReceiptExporter($receiptsDir);

//validasi halaman tujuan agar hanya mengizinkan rute yang terdaftar
$allowedPages = ['kasir', 'katalog', 'struk', 'rekap'];
$page = (string) ($_GET['page'] ?? 'katalog');
if (!in_array($page, $allowedPages, true)) {
    $page = 'katalog';
}

//cek apakah sedang ada transaksi kasir aktif atau struk yang belum ditutup
$hasActiveCheckout = $_SESSION['cashier_items'] !== [] || $_SESSION['last_receipt'] !== null;
$isCartSyncRequest = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['session_cart_sync']);

//kunci navigasi ke halaman kasir selama checkout/struk aktif (kecuali request sync keranjang)
if ($hasActiveCheckout && $page !== 'kasir' && !$isCartSyncRequest) {
    $_SESSION['cashier_flash'] = 'Selesaikan atau klik Cancel pada transaksi kasir dulu sebelum pindah halaman.';
    header('Location: ?page=kasir');
    exit;
}

//pemetaan judul halaman untuk <title> dan topbar
$pageTitleMap = [
    'kasir' => 'Kasir',
    'katalog' => 'Katalog Barang',
    'struk' => 'Data Struk',
    'rekap' => 'Data Rekap',
];

//ambil daftar produk katalog dan daftar file struk terbaru (diurutkan menurun)
$products = $repo->findAll();
$receiptFiles = [];
if (is_dir($receiptsDir)) {
    $files = glob(rtrim($receiptsDir, '/\\') . DIRECTORY_SEPARATOR . '*.txt') ?: [];
    rsort($files);
    $receiptFiles = $files;
}

//helper global format nominal ke Rupiah (contoh: Rp10.000)
function formatRupiah(int $nominal): string
{
    return 'Rp' . number_format($nominal, 0, ',', '.');
}

//daftar menu navigasi utama di sidebar (kasir dibuka lewat alur checkout)
$navItems = [
    'katalog' => 'Katalog Barang',
    'struk' => 'Data Struk',
    'rekap' => 'Data Rekap',
];

//helper render item menu sidebar dengan status aktif atau terkunci saat checkout berjalan
$renderNavItem = static function (string $targetPage, string $label) use ($page, $hasActiveCheckout): void {
    $isActive = $page === $targetPage ? 'aktif' : '';
    $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    if ($hasActiveCheckout) {
        echo '<a href="?page=kasir" class="nav-locked" aria-disabled="true" title="Selesaikan atau klik Cancel pada transaksi kasir dulu">' . $safeLabel . '</a>';
        return;
    }

    echo '<a href="?page=' . urlencode($targetPage) . '" class="' . $isActive . '">' . $safeLabel . '</a>';
};

//versi file CSS berdasarkan waktu modifikasi terakhir untuk cache busting
$cssVersion = is_file(__DIR__ . '/style.css') ? (string) filemtime(__DIR__ . '/style.css') : '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mini POS - <?= htmlspecialchars($pageTitleMap[$page], ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="style.css?v=<?= htmlspecialchars($cssVersion, ENT_QUOTES, 'UTF-8') ?>">
</head>

<body>
  <!-- kerangka utama layout dashboard (sidebar kiri + konten kanan) -->
  <div class="dashboard">
    <!-- sidebar navigasi utama -->
    <aside class="sidebar">
      <div class="brand">
        <span class="brand-mark" aria-hidden="true"></span>
        <span class="brand-name">Mini POS</span>
      </div>

      <nav>
        <?php foreach ($navItems as $navPage => $navLabel): ?>
          <?php $renderNavItem($navPage, $navLabel); ?>
        <?php endforeach; ?>
      </nav>
    </aside>

    <!-- wrapper area konten utama -->
    <div class="main-wrapper">
      <!-- topbar informasi judul halaman dan ringkasan jumlah data -->
      <header class="topbar">
        <span class="topbar-title"><?= htmlspecialchars($pageTitleMap[$page], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="topbar-meta"><?= count($products) ?> Produk &bull; <?= count($receiptFiles) ?> Struk</span>
      </header>

      <!-- area dinamis untuk memuat view halaman aktif -->
      <main class="konten">
        <?php
        if ($page === 'katalog') {
            require __DIR__ . '/views/katalog.php';
        } elseif ($page === 'struk') {
            require __DIR__ . '/views/struk.php';
        } elseif ($page === 'rekap') {
            require __DIR__ . '/views/rekap.php';
        } else {
            require __DIR__ . '/views/kasir.php';
        }
        ?>
      </main>
    </div>
  </div>
</body>
</html>