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

      $filterTabs = [
        '' => 'Semua',
        'pending_payment' => 'Menunggu Pembayaran',
        'confirmed' => 'Dikonfirmasi',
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
              <span>Pesanan Saya <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Pesanan Saya</h1>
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

        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
          <h3 class="mb-2 mb-md-0">Riwayat &amp; Status Pemesanan</h3>
          <a href="{{ route('landing.booking') }}" class="btn btn-primary py-2 px-4">+ Buat Pesanan Baru</a>
        </div>

        <div class="d-flex flex-wrap mb-4">
          @foreach ($filterTabs as $tabKey => $tabLabel)
            @php
              $isActive = ($activeStatus ?? '') === $tabKey;
              $count = $tabKey === '' ? $totalAll : (int) ($counts[$tabKey] ?? 0);
            @endphp
            <a
              href="{{ $tabKey === '' ? route('pesanan-saya.index') : route('pesanan-saya.index', ['status' => $tabKey]) }}"
              class="btn btn-sm mr-2 mb-2 {{ $isActive ? 'btn-primary' : 'btn-outline-secondary bg-white' }}"
            >
              {{ $tabLabel }} ({{ $count }})
            </a>
          @endforeach
        </div>

        @forelse ($bookings as $booking)
          @php
            $badge = $statusMap[$booking->status] ?? ['label' => ucfirst($booking->status), 'class' => 'badge-secondary'];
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
                  <span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                </div>
                <h5 class="mb-1">{{ $booking->car?->name ?? 'Armada Dihapus' }}</h5>
                <p class="text-muted small mb-1">
                  Ambil: {{ $booking->start_time->format('d M Y H:i') }} &rarr; Kembali: {{ $booking->end_time->format('d M Y H:i') }}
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
                  @if ($booking->status === 'pending_payment' && !$booking->isPaid())
                    <form action="{{ route('landing.booking.pay', $booking) }}" method="POST" class="mr-2 mb-1">
                      @csrf
                      <button type="submit" class="btn btn-primary btn-sm">Bayar Sekarang</button>
                    </form>
                  @endif
                  <a href="{{ route('landing.booking.show', $booking) }}" class="btn btn-secondary btn-sm mb-1">Detail</a>
                </div>
              </div>
            </div>
          </div>
        @empty
          <div class="bg-white p-5 rounded shadow-sm text-center">
            <h4 class="mb-2">Belum ada pesanan</h4>
            <p class="text-muted mb-4">
              @if ($activeStatus)
                Tidak ada pesanan dengan status tersebut.
              @else
                Anda belum pernah melakukan pemesanan mobil. Pilih mobil favorit Anda sekarang!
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
