@extends('landing.layouts.app')

@section('content')

    @php
      $statusMap = [
        'completed' => ['label' => 'Selesai', 'class' => 'badge-success'],
        'cancelled' => ['label' => 'Dibatalkan', 'class' => 'badge-secondary'],
      ];

      $paymentStatusMap = [
        'pending' => 'Menunggu',
        'submitted' => 'Verifikasi',
        'completed' => 'Lunas',
        'rejected' => 'Ditolak',
        'expired' => 'Kedaluwarsa',
      ];

      $filterTabs = [
        '' => 'Semua Riwayat',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
      ];
      $totalAll = $counts->sum();
    @endphp

    <section class="hero-wrap hero-wrap-2 js-fullheight" style="background-image: url('{{ asset('landing/car-img/car4.jpeg') }}');" data-stellar-background-ratio="0.5">
      <div class="overlay"></div>
      <div class="container">
        <div class="row no-gutters slider-text js-fullheight align-items-end justify-content-start">
          <div class="col-md-9 ftco-animate pb-5">
            <p class="breadcrumbs">
              <span class="mr-2"><a href="{{ route('landing.index') }}">Beranda <i class="ion-ios-arrow-forward"></i></a></span>
              <span>Riwayat Sewa <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Riwayat Sewa</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="ftco-section bg-light">
      <div class="container">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
          <h3 class="mb-2 mb-md-0">Arsip Perjalanan &amp; Transaksi</h3>
          <a href="{{ route('pesanan-saya.index') }}" class="btn btn-secondary py-2 px-4">Lihat Pesanan Aktif</a>
        </div>

        <div class="d-flex flex-wrap mb-4">
          @foreach ($filterTabs as $tabKey => $tabLabel)
            @php
              $isActive = ($activeStatus ?? '') === $tabKey;
              $count = $tabKey === '' ? $totalAll : (int) ($counts[$tabKey] ?? 0);
            @endphp
            <a
              href="{{ $tabKey === '' ? route('riwayat.index') : route('riwayat.index', ['status' => $tabKey]) }}"
              class="btn btn-sm mr-2 mb-2 {{ $isActive ? 'btn-primary' : 'btn-outline-secondary bg-white' }}"
            >
              {{ $tabLabel }} ({{ $count }})
            </a>
          @endforeach
        </div>

        @forelse ($bookings as $booking)
          @php
            $badge = $statusMap[$booking->status] ?? ['label' => ucfirst($booking->status), 'class' => 'badge-secondary'];
            $latestPayment = $booking->latestPayment;
            $paymentLabel = $latestPayment ? ($paymentStatusMap[$latestPayment->status] ?? ucfirst($latestPayment->status)) : 'Belum Ada';
          @endphp
          <div class="bg-white p-4 rounded shadow-sm mb-3">
            <div class="row align-items-center">
              <div class="col-md-3 mb-3 mb-md-0">
                <img
                  src="{{ $booking->car?->image_url ?? asset('landing/images/car-1.jpg') }}"
                  onerror="this.onerror=null;this.src='{{ asset('landing/images/car-1.jpg') }}';"
                  alt="{{ $booking->car?->name ?? 'Mobil' }}"
                  class="img-fluid rounded w-100"
                  style="height: 130px; object-fit: cover;"
                >
              </div>
              <div class="col-md-6 mb-3 mb-md-0">
                <div class="d-flex align-items-center flex-wrap mb-1">
                  <strong class="mr-2">{{ $booking->booking_code }}</strong>
                  <span class="badge {{ $badge['class'] }} mr-2">{{ $badge['label'] }}</span>
                  <small class="text-muted">Pembayaran: {{ $paymentLabel }}</small>
                </div>
                <h5 class="mb-1">{{ $booking->car?->name ?? 'Armada Dihapus' }}</h5>
                <p class="text-muted small mb-1">
                  Jadwal: {{ $booking->start_time->format('d M Y H:i') }} &rarr; {{ $booking->end_time->format('d M Y H:i') }}
                </p>
                <p class="text-muted small mb-0">
                  {{ $booking->pickup_location ?: '-' }} &rarr; {{ $booking->dropoff_location ?: '-' }}
                </p>
              </div>
              <div class="col-md-3 text-md-right">
                <div class="mb-2">
                  <span class="text-muted small d-block">Total Biaya</span>
                  <h5 class="mb-0 text-primary font-weight-bold">Rp{{ number_format($booking->total_price, 0, ',', '.') }}</h5>
                </div>
                <div class="d-flex justify-content-md-end flex-wrap">
                  @if ($booking->car && $booking->car->status === 'active')
                    <a href="{{ route('landing.booking', ['car' => $booking->car_id]) }}" class="btn btn-primary btn-sm mr-2 mb-1">Sewa Lagi</a>
                  @endif
                  <a href="{{ route('landing.booking.show', $booking) }}" class="btn btn-secondary btn-sm mb-1">Detail</a>
                </div>
              </div>
            </div>
          </div>
        @empty
          <div class="bg-white p-5 rounded shadow-sm text-center">
            <h4 class="mb-2">Belum ada riwayat sewa</h4>
            <p class="text-muted mb-4">
              @if ($activeStatus)
                Tidak ada riwayat dengan status tersebut.
              @else
                Riwayat penyewaan yang sudah selesai atau dibatalkan akan tampil di sini.
              @endif
            </p>
            <a href="{{ route('landing.cars') }}" class="btn btn-primary py-2 px-4">Pilih Mobil</a>
          </div>
        @endforelse

        @if ($bookings->hasPages())
          <div class="row mt-5">
            <div class="col text-center">
              <div class="block-27">
                <ul>
                  @if ($bookings->onFirstPage())
                    <li><span>&lsaquo;</span></li>
                  @else
                    <li><a href="{{ $bookings->previousPageUrl() }}">&lsaquo;</a></li>
                  @endif

                  @foreach (range(max(1, $bookings->currentPage() - 2), min($bookings->lastPage(), $bookings->currentPage() + 2)) as $page)
                    @if ($page === $bookings->currentPage())
                      <li class="active"><span>{{ $page }}</span></li>
                    @else
                      <li><a href="{{ $bookings->url($page) }}">{{ $page }}</a></li>
                    @endif
                  @endforeach

                  @if ($bookings->hasMorePages())
                    <li><a href="{{ $bookings->nextPageUrl() }}">&rsaquo;</a></li>
                  @else
                    <li><span>&rsaquo;</span></li>
                  @endif
                </ul>
              </div>
            </div>
          </div>
        @endif
      </div>
    </section>

@endsection

