{{-- Hasil pindai QR ruangan (scan.room). Dibuka dari kamera bawaan ponsel, kode cadangan, atau setelah POST.
     Variabel dari ScanController@show:
       $room    Room yang QR-nya dipindai
       $result  ?ScanResult evaluasi (action check_in | check_out | null, booking, message, autoConfirm); null bila $done
       $done    ?array hasil POST yang berhasil: action, message, booking (tautan ke detail peminjaman)
     GET tidak mengubah data. Bila evaluasi boleh otomatis, form POST (auto=1) dikirim sendiri saat halaman dimuat
     (campus-space.js, form[data-auto-confirm]); tombolnya hanya di <noscript>. Tidak dikirim ulang bila ada galat
     flash (cegah loop). Baru saja check-in (< 60 detik): tombol check-out manual (tanpa auto). --}}
@extends('layouts.app')

@use('App\Support\DateFormat')
@use('App\Support\Scan\ScanResult')

@section('title', 'Hasil Pindai QR')

@section('page_header')
    <x-page-header eyebrow="Penggunaan aktual" title="Ruangan {{ $room->name }}" crumb="Pindai QR"
                   subtitle="{{ $room->code }} · {{ $room->building }}">
        <x-slot:actions>
            <a href="{{ route('scan.index') }}" class="cs-btn cs-btn-secondary">Pindai QR lain</a>
        </x-slot:actions>
    </x-page-header>
@endsection

@section('content')
    <section class="cs-card cs-card-body mx-auto max-w-xl space-y-5 text-center lg:mx-0" aria-live="polite">
        @if ($done)
            {{-- Hasil POST yang berhasil --}}
            <span class="cs-icon-chip mx-auto h-14 w-14" data-status="{{ $done['action'] === ScanResult::ACTION_CHECK_OUT ? 'completed' : 'checked_in' }}">
                <x-icon name="check-circle" />
            </span>
            <div>
                <p class="text-xl font-extrabold text-ink">
                    {{ $done['action'] === ScanResult::ACTION_CHECK_OUT ? 'Check-out berhasil' : 'Check-in berhasil' }}
                </p>
                <p class="mt-1 text-ink-soft" role="status">{{ $done['message'] }}</p>
            </div>
            @if ($done['booking'])
                <dl class="grid gap-3 rounded-xl bg-[color:var(--cs-color-surface-muted)] p-4 text-left text-sm sm:grid-cols-2">
                    <div>
                        <dt class="cs-caption">Keperluan</dt>
                        <dd class="font-semibold text-ink">{{ $done['booking']->purpose }}</dd>
                    </div>
                    <div>
                        <dt class="cs-caption">{{ $done['action'] === ScanResult::ACTION_CHECK_OUT ? 'Check-out' : 'Check-in' }}</dt>
                        <dd class="font-semibold text-ink">
                            {{ DateFormat::dateTime($done['action'] === ScanResult::ACTION_CHECK_OUT ? $done['booking']->checked_out_at : $done['booking']->checked_in_at) }}
                        </dd>
                    </div>
                </dl>
            @endif
            <div class="flex flex-wrap justify-center gap-2">
                @if ($done['booking'])
                    <a href="{{ route('bookings.show', $done['booking']) }}" class="cs-btn cs-btn-primary">Lihat detail peminjaman</a>
                @endif
                <a href="{{ route('bookings.mine') }}" class="cs-btn cs-btn-ghost">Peminjaman Saya</a>
            </div>
        @elseif ($result->isAllowed())
            @php
                $isCheckOut = $result->action === ScanResult::ACTION_CHECK_OUT;
                // Kirim otomatis hanya bila boleh otomatis dan tidak sedang menampilkan galat POST sebelumnya.
                $autoSubmit = $result->autoConfirm && ! session()->has('error');
            @endphp
            <span class="cs-icon-chip mx-auto h-14 w-14" data-status="{{ $isCheckOut ? 'checked_in' : 'completed' }}">
                <x-icon name="{{ $isCheckOut ? 'logout' : 'door' }}" />
            </span>
            <div>
                <p class="text-xl font-extrabold text-ink">
                    @if (! $result->autoConfirm)
                        Anda baru saja check-in
                    @elseif ($autoSubmit)
                        {{ $isCheckOut ? 'Memproses check-out…' : 'Memproses check-in…' }}
                    @else
                        {{ $isCheckOut ? 'Siap check-out' : 'Peminjaman ditemukan' }}
                    @endif
                </p>
                <p class="mt-1 text-ink-soft">{{ $result->message }}</p>
            </div>

            <dl class="grid gap-3 rounded-xl bg-[color:var(--cs-color-surface-muted)] p-4 text-left text-sm sm:grid-cols-2">
                <div>
                    <dt class="cs-caption">Keperluan</dt>
                    <dd class="font-semibold text-ink">{{ $result->booking->purpose }}</dd>
                </div>
                <div>
                    <dt class="cs-caption">Waktu</dt>
                    <dd class="font-semibold text-ink">{{ DateFormat::range($result->booking->start_time, $result->booking->end_time) }}</dd>
                </div>
            </dl>

            @if ($autoSubmit)
                <form method="POST" action="{{ route('scan.confirm', $room) }}" data-auto-confirm>
                    @csrf
                    <input type="hidden" name="auto" value="1">
                    <noscript>
                        <button type="submit" class="cs-btn cs-btn-primary w-full">
                            {{ $isCheckOut ? 'Konfirmasi Check-out' : 'Konfirmasi Check-in' }}
                        </button>
                    </noscript>
                </form>
            @else
                {{-- Konfirmasi manual (baru saja check-in, atau setelah galat): tanpa auto --}}
                <form method="POST" action="{{ route('scan.confirm', $room) }}">
                    @csrf
                    <button type="submit" class="cs-btn {{ $result->autoConfirm ? 'cs-btn-primary' : 'cs-btn-secondary' }} w-full">
                        {{ $isCheckOut ? 'Check-out sekarang' : 'Konfirmasi Check-in' }}
                    </button>
                </form>
                <a href="{{ route('bookings.show', $result->booking) }}" class="cs-link inline-block text-sm">Lihat detail peminjaman</a>
            @endif
        @else
            <span class="cs-icon-chip mx-auto h-14 w-14" data-status="booked"><x-icon name="alert" /></span>
            <div>
                <p class="text-xl font-extrabold text-ink">Belum bisa check-in / check-out</p>
                <p class="mt-1 text-ink-soft" role="alert">{{ $result->message }}</p>
            </div>

            <div class="flex flex-wrap justify-center gap-2">
                @if ($result->booking)
                    <a href="{{ route('bookings.show', $result->booking) }}" class="cs-btn cs-btn-secondary">Lihat detail peminjaman</a>
                @elseif ($room->getStatus() !== 'maintenance')
                    <a href="{{ route('bookings.create', ['room_id' => $room->id]) }}" class="cs-btn cs-btn-secondary">Ajukan peminjaman ruang ini</a>
                @endif
                <a href="{{ route('bookings.mine') }}" class="cs-btn cs-btn-ghost">Peminjaman Saya</a>
            </div>
        @endif
    </section>
@endsection
