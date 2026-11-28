@extends('landing.layouts.app')

@section('content')

    @php
      $statusMap = [
        'pending_payment' => ['label' => 'Menunggu Pembayaran', 'class' => 'badge-warning'],
        'waiting_verification' => ['label' => 'Menunggu Verifikasi', 'class' => 'badge-info'],
        'confirmed' => ['label' => 'Dikonfirmasi', 'class' => 'badge-primary'],
        'completed' => ['label' => 'Selesai', 'class' => 'badge-success'],
        'cancelled' => ['label' => 'Dibatalkan', 'class' => 'badge-secondary'],
      ];
      $bookingBadge = $statusMap[$booking->status] ?? ['label' => ucfirst($booking->status), 'class' => 'badge-secondary'];

      $paymentStatusMap = [
        'pending' => ['label' => 'Menunggu Pembayaran', 'class' => 'badge-warning'],
        'submitted' => ['label' => 'Menunggu Verifikasi', 'class' => 'badge-info'],
        'completed' => ['label' => 'Lunas', 'class' => 'badge-success'],
        'rejected' => ['label' => 'Ditolak', 'class' => 'badge-danger'],
        'expired' => ['label' => 'Kedaluwarsa', 'class' => 'badge-secondary'],
      ];
      $days = \App\Models\Booking::calculateDurationDays($booking->start_time, $booking->end_time);
    @endphp

    <section class="hero-wrap hero-wrap-2 js-fullheight" style="background-image: url('{{ asset('landing/car-img/car4.jpeg') }}');" data-stellar-background-ratio="0.5">
      <div class="overlay"></div>
      <div class="container">
        <div class="row no-gutters slider-text js-fullheight align-items-end justify-content-start">
          <div class="col-md-9 ftco-animate pb-5">
            <p class="breadcrumbs">
              <span class="mr-2"><a href="{{ route('landing.index') }}">Beranda <i class="ion-ios-arrow-forward"></i></a></span>
              <span class="mr-2"><a href="{{ route('pesanan-saya.index') }}">Pesanan Saya <i class="ion-ios-arrow-forward"></i></a></span>
              <span>{{ $booking->booking_code }} <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Detail Pesanan {{ $booking->booking_code }}</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="ftco-section bg-light">
      <div class="container">
        @if (session('success'))
          <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
          <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if (session('info'))
          <div class="alert alert-info">{{ session('info') }}</div>
        @endif

        <div class="row">
          <div class="col-lg-8 mb-4">
            <div class="bg-white p-4 p-md-5 rounded shadow-sm mb-4">
              <div class="d-flex justify-content-between align-items-center flex-wrap mb-4">
                <div>
                  <span class="text-muted small d-block">Kode Pemesanan</span>
                  <h3 class="mb-0">{{ $booking->booking_code }}</h3>
                </div>
                <span class="badge {{ $bookingBadge['class'] }} p-2 px-3">{{ $bookingBadge['label'] }}</span>
              </div>

              <div class="row mb-4">
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Lokasi Penjemputan</span>
                  <strong>{{ $booking->pickup_location ?: '-' }}</strong>
                </div>
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Lokasi Pengembalian</span>
                  <strong>{{ $booking->dropoff_location ?: '-' }}</strong>
                </div>
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Waktu Ambil</span>
                  <strong>{{ $booking->start_time->format('d M Y, H:i') }}</strong>
                </div>
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Waktu Kembali</span>
                  <strong>{{ $booking->end_time->format('d M Y, H:i') }}</strong>
                </div>
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Durasi &amp; Total Biaya</span>
                  <strong>{{ $days }} Hari &mdash; Rp{{ number_format($booking->total_price, 0, ',', '.') }}</strong>
                </div>
                <div class="col-md-6 mb-3">
                  <span class="text-muted small d-block">Batas Pembayaran</span>
                  <strong>{{ $booking->expires_at ? $booking->expires_at->format('d M Y, H:i') : '-' }}</strong>
                </div>
                @if ($booking->customer_note)
                  <div class="col-12">
                    <span class="text-muted small d-block">Catatan</span>
                    <p class="mb-0">{{ $booking->customer_note }}</p>
                  </div>
                @endif
              </div>

              @if ($booking->status === 'pending_payment' && !$booking->isPaid())
                <div class="d-flex flex-wrap align-items-center pt-3 border-top">
                  <form action="{{ route('landing.booking.pay', $booking) }}" method="POST" class="mr-2 mb-2">
                    @csrf
                    <button type="submit" class="btn btn-primary py-2 px-4">Bayar Sekarang via Xendit</button>
                  </form>

                  @if ($latestPayment && filled($latestPayment->provider_invoice_id))
                    <form action="{{ route('landing.booking.sync', $booking) }}" method="POST" class="mr-2 mb-2">
                      @csrf
                      <button type="submit" class="btn btn-secondary py-2 px-4">Cek Status Pembayaran</button>
                    </form>
                  @endif

                  <form action="{{ route('landing.booking.cancel', $booking) }}" method="POST" class="mb-2" onsubmit="return confirm('Batalkan pesanan ini?');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger py-2 px-3">Batalkan Pesanan</button>
                  </form>
                </div>
              @endif
            </div>

            <div class="bg-white p-4 rounded shadow-sm">
              <h5 class="mb-3">Riwayat Pembayaran</h5>
              <div class="table-responsive">
                <table class="table table-bordered mb-0">
                  <thead class="thead-light">
                    <tr>
                      <th>No. Pembayaran</th>
                      <th>Gateway / Invoice</th>
                      <th>Nominal</th>
                      <th>Status</th>
                      <th>Waktu Bayar</th>
                    </tr>
                  </thead>
                  <tbody>
                    @forelse ($booking->payments as $payment)
                      @php
                        $pBadge = $paymentStatusMap[$payment->status] ?? ['label' => ucfirst($payment->status), 'class' => 'badge-secondary'];
                      @endphp
                      <tr>
                        <td>{{ $payment->number }}</td>
                        <td>
                          {{ $payment->isGateway() ? 'Xendit' : ucfirst($payment->method) }}
                          @if ($payment->provider_invoice_id)
                            <div class="small text-muted">{{ $payment->provider_invoice_id }}</div>
                          @endif
                        </td>
                        <td>Rp{{ number_format($payment->amount, 0, ',', '.') }}</td>
                        <td><span class="badge {{ $pBadge['class'] }}">{{ $pBadge['label'] }}</span></td>
                        <td>{{ $payment->paid_at ? $payment->paid_at->format('d M Y H:i') : '-' }}</td>
                      </tr>
                    @empty
                      <tr>
                        <td colspan="5" class="text-center text-muted">Belum ada catatan pembayaran.</td>
                      </tr>
                    @endforelse
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="col-lg-4">
            <div class="bg-white p-4 rounded shadow-sm mb-4">
              <h5 class="mb-3">Armada yang Disewa</h5>
              @if ($booking->car)
                <img src="{{ $booking->car->image_url }}" alt="{{ $booking->car->name }}" class="img-fluid rounded mb-3 w-100" style="height: 180px; object-fit: cover;">
                <h5 class="mb-1">{{ $booking->car->name }}</h5>
                <p class="text-muted small mb-2">
                  {{ $booking->car->license_plate }} &middot; {{ ucfirst($booking->car->transmission) }} &middot; {{ $booking->car->seat_capacity }} Kursi
                </p>
                <p class="mb-0 text-primary font-weight-bold">
                  Rp{{ number_format($booking->car->price_per_day, 0, ',', '.') }} <span class="text-muted font-weight-normal">/hari</span>
                </p>
              @endif
            </div>

            <a href="{{ route('pesanan-saya.index') }}" class="btn btn-secondary btn-block py-2">Kembali ke Pesanan Saya</a>
          </div>
        </div>
      </div>
    </section>

@endsection

