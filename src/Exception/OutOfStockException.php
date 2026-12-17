<?php
declare(strict_types=1);
namespace App\Exception;
use DomainException;
//dipakai pas jumlah barang fisik yang mau dibeli melebihi stok yg ada.
//misalnya stok tinggal 2, tapi kasir input beli 10. jadi ditolak
final class OutOfStockException extends DomainException{}