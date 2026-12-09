{{-- Field form jadwal, dipakai schedules/index (tambah) dan schedules/edit (ubah).
     Variabel: $rooms collection Room, $schedule (opsional) Schedule yang diubah.
     Nama field = StoreScheduleRequest: room_id, title, date, start_slot, end_slot (-> start_time, end_time).
     Bentrok dengan jadwal lain / booking approved ditolak server dan tampil di bawah field start_time (D2, D8). --}}
@php
    $schedule = $schedule ?? null;
@endphp

@if ($schedule?->room?->getStatus() === \App\Models\Room::LIVE_MAINTENANCE)
    <div role="alert" class="cs-alert cs-alert-warning mb-0">
        <span aria-hidden="true" class="cs-alert-icon">!</span>
        <p>Ruang ini sedang perawatan, pilih ruang lain. ({{ $schedule->room->code }} — {{ $schedule->room->name }})</p>
    </div>
@endif

@if ($rooms->isEmpty())
    <div role="alert" class="cs-alert cs-alert-warning mb-0">
        <span aria-hidden="true" class="cs-alert-icon">!</span>
        <p>Belum ada ruang terdaftar. <a href="{{ route('rooms.create') }}" class="cs-link">Tambah ruang</a> terlebih dahulu.</p>
    </div>
@endif

<div>
    <label for="room_id" class="cs-form-label">Ruang <span class="cs-form-required" aria-hidden="true">*</span></label>
    <select id="room_id" name="room_id" required class="cs-form-control"
            @error('room_id') aria-invalid="true" aria-describedby="room_id-error" @enderror>
        <option value="">— Pilih ruang —</option>
        @foreach ($rooms as $room)
            <option value="{{ $room->id }}" @selected(old('room_id', $schedule?->room_id) == $room->id)>{{ $room->code }} — {{ $room->name }}</option>
        @endforeach
    </select>
    <x-field-error for="room_id" />
</div>

<div>
    <label for="title" class="cs-form-label">Nama Kegiatan <span class="cs-form-required" aria-hidden="true">*</span></label>
    <input id="title" name="title" type="text" value="{{ old('title', $schedule?->title) }}" required maxlength="150"
           pattern=".*\S.*" data-pattern-message="Nama kegiatan tidak boleh hanya berisi spasi."
           placeholder="Praktikum ALPRO" class="cs-form-control"
           @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
    <x-field-error for="title" />
</div>

{{-- Waktu (R2): Tanggal (Senin–Sabtu) + Jam mulai/selesai per 30 menit dari OperatingHours; digabung server menjadi
     start_time/end_time (ValidatesSlotTime). Form tambah memakai rooms.slots untuk menonaktifkan slot terisi. --}}
@php
    $slotDate = old('date', $schedule?->start_time?->toDateString());
    $slotStart = old('start_slot', $schedule?->start_time?->format('H:i'));
    $slotEnd = old('end_slot', $schedule?->end_time?->format('H:i'));
    $dotted = fn (string $time) => str_replace(':', '.', $time);
@endphp
<div class="space-y-4" @unless ($schedule) data-booking-slots data-room="room_id" data-date="date" data-start="start_slot" data-end="end_slot"
     data-endpoint="{{ route('rooms.slots', ['room' => '__ROOM__']) }}" @endunless>
    <div>
        <label for="date" class="cs-form-label">Tanggal <span class="cs-form-required" aria-hidden="true">*</span></label>
        <input id="date" name="date" type="date" value="{{ $slotDate }}" required
               data-operating-days="{{ implode(',', \App\Support\OperatingHours::operatingDays()) }}"
               data-closed-message="{{ \App\Http\Requests\StoreScheduleRequest::closedDayMessage() }}"
               class="cs-form-control"
               aria-describedby="date-hint @error('date') date-error @enderror"
               @error('date') aria-invalid="true" @enderror>
        <p id="date-hint" class="cs-form-hint">{{ \App\Support\OperatingHours::daysLabel() }}, {{ \App\Support\OperatingHours::label() }}.</p>
        <x-field-error for="date" />
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div>
            <label for="start_slot" class="cs-form-label">Mulai <span class="cs-form-required" aria-hidden="true">*</span></label>
            <select id="start_slot" name="start_slot" required class="cs-form-control"
                    @if ($errors->hasAny(['start_slot', 'start_time'])) aria-invalid="true" aria-describedby="{{ $errors->has('start_slot') ? 'start_slot-error' : 'start_time-error' }}" @endif>
                <option value="">— Jam —</option>
                @foreach (\App\Support\OperatingHours::startSlots() as $time)
                    <option value="{{ $time }}" data-label="{{ $dotted($time) }}" @selected($slotStart === $time)>{{ $dotted($time) }}</option>
                @endforeach
            </select>
            <x-field-error for="start_slot" />
            <x-field-error for="start_time" />
        </div>
        <div>
            <label for="end_slot" class="cs-form-label">Selesai <span class="cs-form-required" aria-hidden="true">*</span></label>
            <select id="end_slot" name="end_slot" required data-after="start_slot" class="cs-form-control"
                    @if ($errors->hasAny(['end_slot', 'end_time'])) aria-invalid="true" aria-describedby="{{ $errors->has('end_slot') ? 'end_slot-error' : 'end_time-error' }}" @endif>
                <option value="">— Jam —</option>
                @foreach (\App\Support\OperatingHours::endSlots() as $time)
                    <option value="{{ $time }}" data-label="{{ $dotted($time) }}" @selected($slotEnd === $time)>{{ $dotted($time) }}</option>
                @endforeach
            </select>
            <x-field-error for="end_slot" />
            <x-field-error for="end_time" />
        </div>
    </div>
    <p class="sr-only" aria-live="polite" data-slots-live></p>
</div>
