{{-- Field form booking, dipakai bersama oleh bookings/create (ajukan) dan bookings/edit (ubah).
     Variabel:
       $rooms     collection Room (data ruang dari backend; option membawa data-capacity untuk cek kapasitas)
       $booking   (opsional) Booking yang diubah; nilai awal = old() lalu fallback ke data model.
       $selectedRoomId (opsional, bookings.create?room_id=..) ruang yang langsung terpilih.
       $maintenanceRoom (opsional) ruang perawatan dari ?room_id= (diabaikan, tampil pesan; R5)
       $prefill   (opsional, bookings.create?date=YYYY-MM-DD[&start=HH:MM] dari kalender/grid) ['date', 'start', 'end']
                  nilai awal tanggal & jam bila belum ada old() / data booking.
       $slotAdjustment (opsional, form Ubah) ['date', 'start', 'end', 'message']: booking lama yang tidak pas slot
                  langsung diisi slot terdekat yang valid + peringatan (BookingController::slotAdjustment).
     Pemilihan ruang: <x-search-combobox source="booking-rooms"> (komponen yang sama dengan Jelajahi Ruangan) memanggil
     bookings.availability (cari kode/nama/tipe/unit/gedung/fasilitas, tersedia/bentrok pada slot terpilih).
     <select id="room_id"> di slot komponen tetap pembawa nilai & fallback bila JavaScript mati.
     Waktu (R2): Tanggal (type=date, Senin–Sabtu) + Jam mulai/selesai (select per 30 menit dari OperatingHours).
     Setelah ruang & tanggal dipilih, campus-space.js ([data-booking-slots]) memanggil rooms.slots dan menonaktifkan
     slot terisi "(terisi)" / lewat; jam selesai tidak boleh melewati slot terisi berikutnya.
     Data pemohon (nama & peran) tidak diinput: diambil dari akun login oleh BookingService (B2).
     Nama field = key StoreBookingRequest:
       room_id, participant_count, date, start_slot, end_slot (digabung server menjadi start_time/end_time), purpose.
     Validasi HTML5 + campus-space.js hanya umpan balik awal; validasi utama tetap di server
     (FormRequest + BookingService: ruang maintenance, kapasitas, bentrok jadwal).
     Halaman pemakai wajib mendaftarkan @section('inline_error_fields', ...) dengan nama field di atas. --}}
@php
    $booking = $booking ?? null;
    $selectedRoom = old('room_id', $booking?->room_id ?? ($selectedRoomId ?? null));
    $prefill = $prefill ?? null;
@endphp

@php
    // Form Ubah: ruang booking ini kini perawatan (tidak ada di $rooms) -> peringatan, pilih ruang lain (R5).
    $bookingRoomInMaintenance = $booking?->room?->getStatus() === \App\Models\Room::LIVE_MAINTENANCE;
@endphp

@if ($bookingRoomInMaintenance)
    <div role="alert" class="cs-alert cs-alert-warning">
        <span aria-hidden="true" class="cs-alert-icon">!</span>
        <p>Ruang ini sedang perawatan, pilih ruang lain. ({{ $booking->room->code }} — {{ $booking->room->name }})</p>
    </div>
@elseif (! empty($maintenanceRoom))
    <div role="status" class="cs-alert cs-alert-warning">
        <span aria-hidden="true" class="cs-alert-icon">!</span>
        <p>{{ $maintenanceRoom->code }} — {{ $maintenanceRoom->name }} sedang perawatan dan tidak dapat dipinjam. Pilih ruang lain.</p>
    </div>
@endif

@if ($rooms->isEmpty())
    <div role="alert" class="cs-alert cs-alert-warning">
        <span aria-hidden="true" class="cs-alert-icon">!</span>
        <p>Belum ada ruang terdaftar, sehingga peminjaman belum dapat diajukan.
            <a href="{{ route('rooms.create') }}" class="cs-link">Tambah ruang</a> terlebih dahulu.</p>
    </div>
@endif

{{-- Data pemohon --}}
<fieldset class="cs-fieldset">
    <legend class="cs-legend">Data Pemohon</legend>
    <dl class="grid gap-5 sm:grid-cols-2">
        <div>
            <dt class="cs-form-label">Nama Pemohon</dt>
            <dd class="text-ink">{{ $booking?->requester_name ?? auth()->user()->name }}</dd>
        </div>

        <div>
            <dt class="cs-form-label">Peran</dt>
            <dd class="text-ink">{{ $booking?->requester_role ?? auth()->user()->roleLabel() }}</dd>
        </div>
    </dl>
    <p class="cs-form-hint mt-2">Diambil otomatis dari akun yang sedang login.</p>
</fieldset>

{{-- Ruang & peserta --}}
<fieldset class="cs-fieldset">
    <legend class="cs-legend">Ruang &amp; Peserta</legend>
    <div class="grid gap-5 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <label for="room_id" class="cs-form-label">
                Ruang / Lab <span class="cs-form-required" aria-hidden="true">*</span>
            </label>

            {{-- Combobox pencarian ruang (bagian pencarian tampil bila JavaScript aktif). --}}
            <x-search-combobox id="room_search" source="booking-rooms" select="room_id" :endpoint="route('bookings.availability')"
                               data-date="date" data-start="start_slot" data-end="end_slot" :min-chars="0"
                               placeholder="Cari kode, nama, tipe, unit/gedung, atau fasilitas…">
                <select id="room_id" name="room_id" required class="cs-form-control"
                        @error('room_id') aria-describedby="room_id-error" aria-invalid="true" @enderror>
                    <option value="">— Pilih ruang —</option>
                    {{-- Ruang perawatan tidak ada di $rooms (BookingService::roomsForBooking). --}}
                    @foreach ($rooms as $room)
                        <option value="{{ $room->id }}" data-capacity="{{ $room->getCapacity() }}"
                                data-label="{{ $room->code }} — {{ $room->name }}"
                                @selected($selectedRoom == $room->id)>
                            {{ $room->code }} — {{ $room->name }} (kapasitas {{ $room->getCapacity() }})
                        </option>
                    @endforeach
                </select>
            </x-search-combobox>
            <x-field-error for="room_id" />
        </div>

        <div>
            <label for="participant_count" class="cs-form-label">
                Jumlah Peserta <span class="cs-form-required" aria-hidden="true">*</span>
            </label>
            <input id="participant_count" name="participant_count" type="number" value="{{ old('participant_count', $booking?->participant_count) }}"
                   required min="1" step="1" inputmode="numeric" data-capacity-from="room_id"
                   class="cs-form-control"
                   aria-describedby="participant_count-hint participant_count-capacity @error('participant_count') participant_count-error @enderror"
                   @error('participant_count') aria-invalid="true" @enderror>
            <p id="participant_count-hint" class="cs-form-hint">Tidak boleh melebihi kapasitas ruang.</p>
            {{-- Kapasitas ruang terpilih hanya diumumkan ke pembaca layar (tidak tampil visual). --}}
            <p id="participant_count-capacity" class="sr-only" aria-live="polite" data-default=""></p>
            <x-field-error for="participant_count" />
        </div>
    </div>
</fieldset>

{{-- Waktu: tanggal + slot 30 menit (OperatingHours / config/campus.php) --}}
@php
    $slotAdjustment = $slotAdjustment ?? null;
    // Prioritas: old() setelah validasi gagal -> slot hasil penyesuaian booking lama -> data booking -> prefill.
    $slotDate = old('date', $slotAdjustment ? $slotAdjustment['date'] : ($booking?->start_time?->toDateString() ?? ($prefill['date'] ?? null)));
    $slotStart = old('start_slot', $slotAdjustment['start'] ?? $booking?->start_time?->format('H:i') ?? ($prefill['start'] ?? null));
    $slotEnd = old('end_slot', $slotAdjustment['end'] ?? $booking?->end_time?->format('H:i') ?? ($prefill['end'] ?? null));
    $adjustNote = $slotAdjustment ? 'slot-adjust-note' : '';
    $dotted = fn (string $time) => str_replace(':', '.', $time);
@endphp
<fieldset class="cs-fieldset" data-booking-slots data-room="room_id" data-date="date" data-start="start_slot" data-end="end_slot"
          data-endpoint="{{ route('rooms.slots', ['room' => '__ROOM__']) }}" @if ($booking) data-except="{{ $booking->id }}" @endif>
    <legend class="cs-legend">Waktu Peminjaman</legend>
    @if ($slotAdjustment)
        <div id="slot-adjust-note" role="status" class="cs-alert cs-alert-warning">
            <span aria-hidden="true" class="cs-alert-icon">!</span>
            <p>{{ $slotAdjustment['message'] }}</p>
        </div>
    @endif
    <div class="grid gap-5 sm:grid-cols-3">
        <div>
            <label for="date" class="cs-form-label">
                Tanggal <span class="cs-form-required" aria-hidden="true">*</span>
            </label>
            <input id="date" name="date" type="date" value="{{ $slotDate }}" required
                   min="{{ now()->toDateString() }}"
                   data-operating-days="{{ implode(',', \App\Support\OperatingHours::operatingDays()) }}"
                   data-closed-message="{{ \App\Http\Requests\StoreBookingRequest::closedDayMessage() }}"
                   class="cs-form-control"
                   aria-describedby="{{ $adjustNote }} date-hint @error('date') date-error @enderror"
                   @error('date') aria-invalid="true" @enderror>
            <p id="date-hint" class="cs-form-hint">{{ \App\Support\OperatingHours::daysLabel() }}, {{ \App\Support\OperatingHours::label() }}.</p>
            <x-field-error for="date" />
        </div>

        <div>
            <label for="start_slot" class="cs-form-label">
                Jam mulai <span class="cs-form-required" aria-hidden="true">*</span>
            </label>
            <select id="start_slot" name="start_slot" required class="cs-form-control"
                    @if ($errors->hasAny(['start_slot', 'start_time'])) aria-invalid="true" aria-describedby="{{ $adjustNote }} {{ $errors->has('start_slot') ? 'start_slot-error' : 'start_time-error' }}"
                    @elseif ($slotAdjustment) aria-describedby="slot-adjust-note" @endif>
                <option value="">— Pilih jam —</option>
                @foreach (\App\Support\OperatingHours::startSlots() as $time)
                    <option value="{{ $time }}" data-label="{{ $dotted($time) }}" @selected($slotStart === $time)>{{ $dotted($time) }}</option>
                @endforeach
            </select>
            <x-field-error for="start_slot" />
            <x-field-error for="start_time" />
        </div>

        <div>
            <label for="end_slot" class="cs-form-label">
                Jam selesai <span class="cs-form-required" aria-hidden="true">*</span>
            </label>
            <select id="end_slot" name="end_slot" required data-after="start_slot" class="cs-form-control"
                    @if ($errors->hasAny(['end_slot', 'end_time'])) aria-invalid="true" aria-describedby="{{ $adjustNote }} {{ $errors->has('end_slot') ? 'end_slot-error' : 'end_time-error' }}"
                    @elseif ($slotAdjustment) aria-describedby="slot-adjust-note" @endif>
                <option value="">— Pilih jam —</option>
                @foreach (\App\Support\OperatingHours::endSlots() as $time)
                    <option value="{{ $time }}" data-label="{{ $dotted($time) }}" @selected($slotEnd === $time)>{{ $dotted($time) }}</option>
                @endforeach
            </select>
            <x-field-error for="end_slot" />
            <x-field-error for="end_time" />
        </div>
    </div>
    {{-- Ringkasan slot terisi untuk pembaca layar (tidak tampil visual). --}}
    <p class="sr-only" aria-live="polite" data-slots-live></p>
</fieldset>

{{-- Keperluan --}}
<fieldset class="cs-fieldset">
    <legend class="cs-legend">Keperluan</legend>
    <label for="purpose" class="cs-form-label">
        Keperluan Peminjaman <span class="cs-form-required" aria-hidden="true">*</span>
    </label>
    <textarea id="purpose" name="purpose" rows="3" required maxlength="255" data-not-blank
              placeholder="Contoh: Praktikum Basis Data kelas A" class="cs-form-control"
              aria-describedby="purpose-hint @error('purpose') purpose-error @enderror"
              @error('purpose') aria-invalid="true" @enderror>{{ old('purpose', $booking?->purpose) }}</textarea>
    <p id="purpose-hint" class="cs-form-hint">Maksimal 255 karakter.</p>
    <x-field-error for="purpose" />
</fieldset>

<div class="cs-alert cs-alert-info mb-0">
    <span aria-hidden="true" class="cs-alert-icon">i</span>
    <p>Sistem akan menolak pengajuan bila ruang sedang perawatan, jadwal bentrok dengan peminjaman/jadwal lain
        di ruang yang sama, atau jumlah peserta melebihi kapasitas ruang.</p>
</div>
