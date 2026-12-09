<?php

namespace App\Support\Scan;

use App\Models\Booking;

/**
 * Hasil evaluasi scan QR ruangan untuk satu user:
 * aksi yang akan dilakukan (check-in / check-out) atau alasan penolakan.
 */
final class ScanResult
{
    public const ACTION_CHECK_IN = 'check_in';
    public const ACTION_CHECK_OUT = 'check_out';

    public const ACTION_LABELS = [
        self::ACTION_CHECK_IN => 'Check-in',
        self::ACTION_CHECK_OUT => 'Check-out',
    ];

    // Umur token konfirmasi (R3): tombol "Ya, check-in/check-out sekarang" hanya berlaku sesingkat ini.
    public const CONFIRM_TTL_SECONDS = 120;

    /**
     * @param bool $performed aksi sudah tercatat (hasil BookingService::confirmScan)
     */
    private function __construct(
        public readonly ?string $action,
        public readonly ?Booking $booking,
        public readonly string $message,
        public readonly bool $performed = false,
    ) {
    }

    public static function checkIn(Booking $booking, string $message, bool $performed = false): self
    {
        return new self(self::ACTION_CHECK_IN, $booking, $message, $performed);
    }

    public static function checkOut(Booking $booking, string $message, bool $performed = false): self
    {
        return new self(self::ACTION_CHECK_OUT, $booking, $message, $performed);
    }

    public static function denied(string $message, ?Booking $booking = null): self
    {
        return new self(null, $booking, $message);
    }

    public function isAllowed(): bool
    {
        return $this->action !== null;
    }
}
