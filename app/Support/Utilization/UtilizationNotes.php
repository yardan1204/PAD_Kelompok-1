<?php

namespace App\Support\Utilization;

use App\Models\Booking;
use App\Support\OperatingHours;
use App\Strategies\AbstractUtilizationStrategy;
use App\Strategies\LaboratoryUtilizationStrategy;

/**
 * Satu sumber teks metodologi utilisasi, dibentuk dari konstanta backend: dipakai sheet "Keterangan" pada ekspor
 * XLSX (bagian "Cara membaca angka" di halaman Laporan Utilisasi dihapus pada R6).
 */
final class UtilizationNotes
{
    /** @return list<string> */
    public static function methodology(): array
    {
        return [
            sprintf(
                'Jam tersedia = jam operasional %s, %s (%s libur); jam yang belum terjadi tidak dihitung.',
                OperatingHours::label(),
                OperatingHours::daysLabel(),
                OperatingHours::closedDaysLabel()
            ),
            sprintf(
                'Terjadwal = jadwal resmi + peminjaman disetujui. Aktual = durasi check-in sampai check-out; rumus '
                . 'laboratorium ikut memperhitungkan waktu setup (%d menit per sesi) dan penalti peminjaman tidak hadir (bobot %s).',
                LaboratoryUtilizationStrategy::SETUP_MINUTES,
                rtrim(rtrim(number_format(LaboratoryUtilizationStrategy::GHOST_PENALTY_WEIGHT, 2, ',', ''), '0'), ',')
            ),
            'Efisiensi okupansi kursi = estimasi kursi-jam terpakai dibanding kapasitas kursi-jam tersedia. Okupansi saat '
                . 'ruang dipakai membandingkan kursi-jam terpakai dengan kapasitas selama jam aktual.',
            sprintf(
                'Tidak hadir (ghost booking) = peminjaman disetujui yang tidak check-in lebih dari %d menit setelah jadwal mulai.',
                Booking::GHOST_TOLERANCE_MINUTES
            ),
            'Efisiensi okupansi kursi dan kursi-jam ghost adalah estimasi dari jumlah peserta yang didaftarkan dan jam '
                . 'booking; sistem tidak mencatat jumlah hadir aktual atau permintaan lain yang gagal mendapat ruang.',
            'Rekomendasi kapasitas memakai persentil ke-90 peserta terdaftar pada sesi check-in (minimal 5 sesi) ditambah '
                . 'buffer 10%; validasi manajemen tetap diperlukan sebelum mengubah kapasitas.',
            'Konflik jadwal dicegah saat pengajuan (pengajuan yang bentrok ditolak), sehingga tidak muncul sebagai metrik di dashboard.',
        ];
    }

    /** @return array<string, string> kategori => aturan ambang (persen utilisasi aktual) */
    public static function categoryRules(): array
    {
        $under = self::percent(AbstractUtilizationStrategy::UNDERUTILIZED_BELOW);
        $over = self::percent(AbstractUtilizationStrategy::OVERUTILIZED_FROM);

        return [
            UtilizationResult::CATEGORY_UNDERUTILIZED => "Utilisasi aktual di bawah {$under}",
            UtilizationResult::CATEGORY_NORMAL => "Utilisasi aktual {$under} sampai di bawah {$over}",
            UtilizationResult::CATEGORY_OVERUTILIZED => "Utilisasi aktual {$over} atau lebih",
        ];
    }

    /** Kategori dari nilai persen dengan ambang yang sama dengan Strategy (untuk warna sel). */
    public static function categoryFor(float $rate): string
    {
        return match (true) {
            $rate < AbstractUtilizationStrategy::UNDERUTILIZED_BELOW => UtilizationResult::CATEGORY_UNDERUTILIZED,
            $rate >= AbstractUtilizationStrategy::OVERUTILIZED_FROM => UtilizationResult::CATEGORY_OVERUTILIZED,
            default => UtilizationResult::CATEGORY_NORMAL,
        };
    }

    private static function percent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', ''), '0'), ',') . '%';
    }
}
