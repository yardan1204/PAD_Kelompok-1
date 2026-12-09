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

    // Jeda pengaman: scan ulang dalam jeda ini setelah check-in tidak langsung check-out (cegah dobel).
    public const RECENT_CHECK_IN_SECONDS = 60;

    /**
     * @param bool $autoConfirm aksi boleh dijalankan otomatis oleh scan (false: butuh tombol manual,
     *                          mis. baru saja check-in)
     * @param bool $performed   aksi sudah tercatat (hasil BookingService::scanRoom)
     */
    private function __construct(
        public readonly ?string $action,
        public readonly ?Booking $booking,
        public readonly string $message,
        public readonly bool $autoConfirm = true,
        public readonly bool $performed = false,
    ) {
    }

    public static function checkIn(Booking $booking, string $message, bool $performed = false): self
    {
        return new self(self::ACTION_CHECK_IN, $booking, $message, true, $performed);
    }

    public static function checkOut(Booking $booking, string $message, bool $autoConfirm = true, bool $performed = false): self
    {
        return new self(self::ACTION_CHECK_OUT, $booking, $message, $autoConfirm, $performed);
    }

    public static function denied(string $message, ?Booking $booking = null): self
    {
        return new self(null, $booking, $message, false);
    }

    public function isAllowed(): bool
    {
        return $this->action !== null;
    }
}
