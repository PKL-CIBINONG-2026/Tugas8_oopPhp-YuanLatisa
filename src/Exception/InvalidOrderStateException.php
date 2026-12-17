<?php
declare(strict_types=1);
namespace App\Exception;
use DomainException;
//dipakai pas ada aksi yg gak nyambung sama status pesanan di alur kasir.
//misalnya pesanan udah lunas, tapi masih dipaksa nambah barang.
final class InvalidOrderStateException extends DomainException{}  