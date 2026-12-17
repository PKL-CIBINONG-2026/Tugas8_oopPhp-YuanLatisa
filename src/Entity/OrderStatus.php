<?php
declare(strict_types=1);
namespace App\Entity;
enum OrderStatus: string
{
    case DRAFT = 'draft';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';

    //cek apakah boleh pindah dari status skrg ke status tujuan
    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::DRAFT => $next === self::PAID || $next === self::CANCELLED,
            self::PAID, self::CANCELLED => false,
        };
    }

    //label buat tampilan
    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::PAID => 'Dibayar',
            self::CANCELLED => 'Dibatalkan',
        };
    }
}