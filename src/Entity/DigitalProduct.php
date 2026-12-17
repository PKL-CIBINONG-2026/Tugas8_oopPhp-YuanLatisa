<?php
declare(strict_types=1);
namespace App\Entity;
//produk digital(tanpa ongkir fisik, menghasilkan kode lisensi dan link download)
final class DigitalProduct extends AbstractProduct
{
    //terusin data dasar ke induk, dan simpan link download khusus produk digital
    public function __construct(
        string $sku,
        string $name,
        int $price,
        private string $downloadUrl
    ) {
        parent::__construct($sku, $name, $price);
    }

    public function getDownloadUrl(): string
    {
        return $this->downloadUrl;
    }

    //tanpa ongkos kirim
    public function calculateShippingCost(int $qty): int
    {
        return 0;
    }

    //buat kode lisensi unik sebanyak jumlah yang dibeli beserta link download
        public function fulfill(int $qty): string
    {
        $licenses = [];
        for ($i = 0; $i < $qty; $i++) {
            $partOne = strtoupper(bin2hex(random_bytes(2)));
            $partTwo = strtoupper(bin2hex(random_bytes(2)));
            $licenses[] = "{$partOne}-{$partTwo}";
        }
        $licenseText = implode(', ', $licenses);
        return "Lisensi {$this->name} ({$qty}x):" . PHP_EOL
            . "  Kode: [{$licenseText}]" . PHP_EOL
            . "  Download: {$this->downloadUrl}";
    }
}