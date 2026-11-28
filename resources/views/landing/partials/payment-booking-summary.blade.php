@if ($booking)
  <div class="text-left bg-light p-4 rounded border mb-4">
    <div class="d-flex justify-content-between mb-2">
      <span class="text-muted">Kode Pesanan</span>
      <strong>{{ $booking->booking_code }}</strong>
    </div>
    <div class="d-flex justify-content-between mb-2">
      <span class="text-muted">Mobil</span>
      <strong>{{ $booking->car?->name ?? '-' }}</strong>
    </div>
    <div class="d-flex justify-content-between mb-2">
      <span class="text-muted">Jadwal Sewa</span>
      <strong>{{ $booking->start_time->format('d M Y H:i') }} &ndash; {{ $booking->end_time->format('d M Y H:i') }}</strong>
    </div>
    <div class="d-flex justify-content-between mb-2">
      <span class="text-muted">Total Tagihan</span>
      <strong class="text-primary">Rp{{ number_format($booking->total_price, 0, ',', '.') }}</strong>
    </div>
    <div class="d-flex justify-content-between">
      <span class="text-muted">Status Pesanan</span>
      <strong>{{ ucfirst(str_replace('_', ' ', $booking->status)) }}</strong>
    </div>
  </div>
@endif

