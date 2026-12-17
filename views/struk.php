<?php
declare(strict_types=1);

//lokasi folder tempat menyimpan file struk transaksi (.txt)
$receiptsDir = __DIR__ . '/../storage/receipts';

//ambil daftar file struk terbaru jika belum dikirim dari router/parent scope
if (!isset($receiptFiles) || !is_array($receiptFiles)) {
    $receiptFiles = is_dir($receiptsDir)
        ? (glob(rtrim($receiptsDir, '/\\') . DIRECTORY_SEPARATOR . '*.txt') ?: [])
        : [];
    rsort($receiptFiles);
}

//pastikan hanya path file valid yang ada di disk yang diproses
$receiptFiles = array_values(array_filter(
    $receiptFiles,
    static fn ($path): bool => is_string($path) && is_file($path)
));

//ambil dan validasi parameter nama file struk yang dipilih dari query string (?file=...)
$selectedFile = isset($_GET['file']) ? basename((string) $_GET['file']) : '';
$selectedPath = null;
$receiptContent = null;

if ($selectedFile !== '' && preg_match('/^[a-zA-Z0-9._-]+\.txt$/', $selectedFile) === 1) {
    foreach ($receiptFiles as $filePath) {
        if (basename($filePath) === $selectedFile) {
            $selectedPath = $filePath;
            $rawContent = file_get_contents($filePath);
            $receiptContent = $rawContent !== false ? $rawContent : 'Gagal membaca isi file struk.';
            break;
        }
    }
}
?>

<h1>Data Struk</h1>

<!-- tabel daftar file struk yang tersimpan -->
<div class="card">
  <?php if ($receiptFiles === []): ?>
    <p>Belum ada file struk yang tersimpan.</p>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>Nama File</th>
          <th>Waktu Dibuat</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($receiptFiles as $filePath): ?>
          <?php
          $fileName = basename($filePath);
          $modifiedAt = filemtime($filePath);
          $timeLabel = $modifiedAt !== false ? date('d-m-Y H:i:s', $modifiedAt) : '-';
          ?>
          <tr>
            <td><?= htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($timeLabel, ENT_QUOTES, 'UTF-8') ?></td>
            <td>
              <a href="?page=struk&amp;file=<?= urlencode($fileName) ?>">Lihat Struk</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- panel pratinjau isi struk terpilih -->
<?php if ($selectedPath !== null && $receiptContent !== null): ?>
  <div class="card">
    <h2>Isi Struk: <?= htmlspecialchars(basename($selectedPath), ENT_QUOTES, 'UTF-8') ?></h2>
    <pre class="struk-box"><?= htmlspecialchars($receiptContent, ENT_QUOTES, 'UTF-8') ?></pre>
  </div>
<?php endif; ?>