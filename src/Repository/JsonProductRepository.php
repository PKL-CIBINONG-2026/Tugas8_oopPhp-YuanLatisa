<?php
declare(strict_types=1);
namespace App\Repository;
use App\Contract\ProductRepositoryInterface;
use App\Entity\AbstractProduct;
use App\Entity\DigitalProduct;
use App\Entity\PhysicalProduct;
use App\Exception\ProductNotFoundException;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
//mengelola baca-tulis katalog produk ke file JSON tanpa database
final class JsonProductRepository implements ProductRepositoryInterface
{
    public function __construct(
        private string $filePath
    ) {
        //pastikan folder tujuan file JSON tersedia
        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori data produk: {$dir}");
        }
    }
    //baca seluruh data prpoduk dari json, dan ubah tiap baris jadi objek produk
    /** @return AbstractProduct[] */
    public function findAll(): array
    {
        if (!file_exists($this->filePath)) {
            return [];
        }

        $raw = file_get_contents($this->filePath);
        if ($raw === false) {
            throw new RuntimeException("Gagal membaca file JSON produk: {$this->filePath}");
        }

        if (trim($raw) === '') {
            return [];
        }

        try {
            $rows = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("Format JSON produk tidak valid: {$this->filePath}", 0, $e);
        }

        if (!is_array($rows)) {
            throw new RuntimeException("Struktur data JSON produk harus berupa array.");
        }

        $products = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new RuntimeException("Setiap item data produk di JSON harus berupa objek.");
            }
            $products[] = $this->hydrateProduct($row);
        }

        return $products;
    }
    //cari produk berdasarkan sku
    public function findBySku(string $sku): AbstractProduct
    {
        foreach ($this->findAll() as $product) {
            if ($product->getSku() === $sku) {
                return $product;
            }
        }
        throw new ProductNotFoundException("Produk dengan SKU '{$sku}' tidak ditemukan.");
    }
    //perbarui data satu produk berdasarkan SKU trus simpan seluruhnya ke JSON
    public function save(AbstractProduct $product): void
    {
        $products = $this->findAll();
        $updated = false;

        foreach ($products as $index => $existing) {
            if ($existing->getSku() === $product->getSku()) {
                $products[$index] = $product;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            $products[] = $product;
        }
        $this->saveAll($products);
    }
    //ubah semua objek produk menjadi array json dan tulis ke file
    /** @param AbstractProduct[] $products */
    public function saveAll(array $products): void
    {
        $rows = [];
        foreach ($products as $product) {
            if (!$product instanceof AbstractProduct) {
                throw new InvalidArgumentException("Semua item harus berupa instance AbstractProduct.");
            }
            $rows[] = $this->serializeProduct($product);
        }

        try {
            $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException("Gagal mengubah data produk menjadi JSON: {$this->filePath}", 0, $e);
        }

        if (file_put_contents($this->filePath, $json . PHP_EOL) === false) {
            throw new RuntimeException("Gagal menulis file JSON produk: {$this->filePath}");
        }
    }
    //buat objek physical atau digital produk dari array hasil decode() json
    /** @param array<string, mixed> $row */
    private function hydrateProduct(array $row): AbstractProduct
    {
        $type = (string) ($row['type'] ?? '');
        $sku = (string) ($row['sku'] ?? '');
        $name = (string) ($row['name'] ?? '');
        $price = (int) ($row['price'] ?? 0);

        return match ($type) {
            'physical' => new PhysicalProduct(
                $sku,
                $name,
                $price,
                (int) ($row['weightGram'] ?? $row['weight_gram'] ?? 0),
                (int) ($row['stock'] ?? 0)
            ),
            'digital' => new DigitalProduct(
                $sku,
                $name,
                $price,
                (string) ($row['downloadUrl'] ?? $row['download_url'] ?? '')
            ),
            default => throw new InvalidArgumentException("Tipe produk tidak dikenali: '{$type}'"),
        };
    }
    //ubah objek produk kembali ke format array agar bisa disimpan ke json
    /** @return array<string, mixed> */
    private function serializeProduct(AbstractProduct $product): array
    {
        if ($product instanceof PhysicalProduct) {
            return [
                'type' => 'physical',
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'price' => $product->getPrice(),
                'weightGram' => $product->getWeightGram(),
                'stock' => $product->getStock(),
            ];
        }

        if ($product instanceof DigitalProduct) {
            return [
                'type' => 'digital',
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'price' => $product->getPrice(),
                'downloadUrl' => $product->getDownloadUrl(),
            ];
        }

        throw new InvalidArgumentException('Jenis produk tidak didukung untuk disimpan ke JSON.');
    }
}