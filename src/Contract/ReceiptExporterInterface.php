<?php
declare(strict_types=1);
namespace App\Contract;
use App\Entity\Order;
//aturan wajib buat ekspor hasil transaksi. misalnya ke file struk atau csv rekap
interface ReceiptExporterInterface
{
    /** @param string[] $fulfillmentNotes */
    public function export(
        Order $order,
        array $fulfillmentNotes,
        int $discountAmount,
        string $discountLabel
    ): string;
}