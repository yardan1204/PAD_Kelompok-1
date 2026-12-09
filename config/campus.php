<?php

/*
 * Jam operasional ruang kampus: satu sumber untuk jam tersedia (utilisasi & XLSX), validasi booking/jadwal,
 * pilihan jam di form booking, dan grid jam di kalender. Dibaca lewat App\Support\OperatingHours.
 */
return [
    // Jam buka & tutup (HH:MM, zona waktu aplikasi). Slot terakhir dimulai slot_minutes sebelum tutup.
    'opening_time' => env('CAMPUS_OPENING_TIME', '06:00'),
    'closing_time' => env('CAMPUS_CLOSING_TIME', '21:00'),

    // Hari operasional (ISO-8601: Senin = 1 ... Minggu = 7). Minggu libur.
    'operating_days' => [1, 2, 3, 4, 5, 6],

    // Panjang satu slot peminjaman/jadwal (menit). Waktu mulai & selesai harus kelipatan slot ini.
    'slot_minutes' => 30,
];
