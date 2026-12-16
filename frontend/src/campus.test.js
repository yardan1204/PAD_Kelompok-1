import assert from 'node:assert/strict'
import test from 'node:test'
import { checkBooking, dateKey, rooms, startOfWeek, withinCheckInWindow } from './campus.js'

const room = rooms[0]
const now = new Date('2026-12-14T17:00:00Z')
const booking = {
  id: 'old', roomId: room.id, title: 'Simulasi', date: '2026-12-15',
  start: '18:30', end: '19:30', participants: 4,
}

test('tanggal dan batas minggu mengikuti kalender Jakarta', () => {
  assert.equal(dateKey(now), '2026-12-15')
  assert.equal(startOfWeek(dateKey(now)), '2026-12-14')
})

test('pengajuan boleh dimulai saat jadwal sebelumnya selesai', () => {
  assert.equal(checkBooking(booking, room, [], now), '')
  assert.match(checkBooking({ ...booking, start: '18:29' }, room, [], now), /jadwal kuliah/)
})

test('check-in mengikuti jam harian WIB, termasuk awal dan sebelum akhir', () => {
  const range = { ...booking, endDate: '2026-12-17' }
  const accepts = time => withinCheckInWindow(range, Date.parse(time + '+07:00'))
  assert.equal(accepts('2026-12-15T18:29:59'), false)
  assert.equal(accepts('2026-12-15T18:30:00'), true)
  assert.equal(accepts('2026-12-16T19:29:59'), true)
  assert.equal(accepts('2026-12-16T19:30:00'), false)
  assert.equal(accepts('2026-12-17T01:00:00'), false)
  assert.equal(accepts('2026-12-18T18:30:00'), false)
})

test('pengajuan sendiri dapat diubah dan bentrok dengan pengajuan aktif lain ditolak', () => {
  assert.equal(checkBooking(booking, room, [{ ...booking, status: 'pending' }], now), '')
  assert.match(checkBooking(booking, room, [{ ...booking, id: 'other', status: 'approved' }], now), /peminjaman lain/)
  assert.equal(checkBooking(booking, room, [{ ...booking, id: 'other', status: 'cancelled' }], now), '')
})

test('memeriksa kapasitas, waktu, dan kondisi ruangan', () => {
  assert.match(checkBooking({ ...booking, participants: 49 }, room, [], now), /Jumlah peserta/)
  assert.match(checkBooking({ ...booking, end: '18:30' }, room, [], now), /Jam selesai/)
  assert.match(checkBooking({ ...booking, date: '2026-12-14' }, room, [], now), /waktu mulai/)
  assert.match(checkBooking(booking, { ...room, status: 'maintenance' }, [], now), /tidak dapat dipinjam/)
})

test('peminjaman beberapa hari memeriksa bentrok pada setiap tanggal', () => {
  const range = { ...booking, endDate: '2026-12-16', start: '22:00', end: '23:00' }
  assert.equal(checkBooking(range, room, [], now), '')
  assert.match(checkBooking({ ...range, endDate: '2026-12-14' }, room, [], now), /Tanggal selesai/)
  assert.match(checkBooking(range, room, [], now, [
    { ...range, id: 'class', date: range.endDate },
  ]), /jadwal kuliah/)
  assert.match(checkBooking(range, room, [
    { ...range, id: 'other', date: range.endDate, status: 'approved' },
  ], now), /peminjaman lain/)
  const nextDay = Date.parse(range.endDate + 'T22:00:00+07:00')
  assert.equal(withinCheckInWindow(range, nextDay), true)
  assert.equal(withinCheckInWindow(booking, nextDay), false)
})
