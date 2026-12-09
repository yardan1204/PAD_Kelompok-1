{{-- Konfirmasi pindai QR ruangan (scan.room). Dibuka dari pemindai di aplikasi, kamera bawaan ponsel, atau kode cadangan.
     Variabel dari ScanController@show:
       $room          Room yang QR-nya dipindai
       $result        ?ScanResult evaluasi (action check_in | check_out | null, booking, message); null bila $done
       $done          ?array hasil POST yang berhasil: action, message, booking (tautan ke detail peminjaman)
       $confirmToken  ?string token sekali pakai (±2 menit, BookingService::issueScanConfirmation) untuk tombol konfirmasi
     GET tidak mengubah data (R3): tidak ada kiriman otomatis. Data baru berubah setelah tombol
     "Ya, check-in/check-out sekarang" (POST scan.confirm + CSRF + confirm_token). "Batal" kembali ke pemindai. --}}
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
                $actionLabel = ScanResult::ACTION_LABELS[$result->action];
            @endphp
            <span class="cs-icon-chip mx-auto h-14 w-14" data-status="{{ $isCheckOut ? 'checked_in' : 'completed' }}">
                <x-icon name="{{ $isCheckOut ? 'logout' : 'door' }}" />
            </span>
            <div>
                <h2 id="scan-confirm-heading" class="text-xl font-extrabold text-ink">Konfirmasi {{ mb_strtolower($actionLabel) }}</h2>
                <p class="mt-1 text-ink-soft">{{ $result->message }}</p>
            </div>

            <dl class="grid gap-3 rounded-xl bg-[color:var(--cs-color-surface-muted)] p-4 text-left text-sm sm:grid-cols-2" aria-labelledby="scan-confirm-heading">
                <div>
                    <dt class="cs-caption">Ruang</dt>
                    <dd class="font-semibold text-ink">{{ $room->code }} — {{ $room->name }}</dd>
                </div>
                <div>
                    <dt class="cs-caption">Jam peminjaman</dt>
                    <dd class="font-semibold text-ink">{{ DateFormat::range($result->booking->start_time, $result->booking->end_time) }}</dd>
                </div>
                <div>
                    <dt class="cs-caption">Keperluan</dt>
                    <dd class="font-semibold text-ink">{{ $result->booking->purpose }}</dd>
                </div>
                <div>
                    <dt class="cs-caption">Aksi yang akan dilakukan</dt>
                    <dd class="font-semibold text-ink">{{ $actionLabel }} sekarang</dd>
                </div>
            </dl>

            <form method="POST" action="{{ route('scan.confirm', $room) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="confirm_token" value="{{ $confirmToken }}">
                <div class="flex flex-col gap-2 sm:flex-row sm:justify-center">
                    <button type="submit" class="cs-btn cs-btn-primary">
                        {{ $isCheckOut ? 'Ya, check-out sekarang' : 'Ya, check-in sekarang' }}
                    </button>
                    <a href="{{ route('scan.index') }}" class="cs-btn cs-btn-ghost">Batal</a>
                </div>
                <p class="cs-form-hint">Belum ada yang dicatat sampai tombol di atas ditekan. Konfirmasi berlaku
                    {{ intdiv(ScanResult::CONFIRM_TTL_SECONDS, 60) }} menit; setelah itu pindai ulang QR ruangan.</p>
            </form>
            <a href="{{ route('bookings.show', $result->booking) }}" class="cs-link inline-block text-sm">Lihat detail peminjaman</a>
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
