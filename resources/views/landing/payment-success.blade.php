@extends('landing.layouts.app')

@section('content')

    <section class="hero-wrap hero-wrap-2 js-fullheight" style="background-image: url('{{ asset('landing/car-img/car4.jpeg') }}');" data-stellar-background-ratio="0.5">
      <div class="overlay"></div>
      <div class="container">
        <div class="row no-gutters slider-text js-fullheight align-items-end justify-content-start">
          <div class="col-md-9 ftco-animate pb-5">
            <p class="breadcrumbs">
              <span class="mr-2"><a href="{{ route('landing.index') }}">Beranda <i class="ion-ios-arrow-forward"></i></a></span>
              <span>Pembayaran Berhasil <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Pembayaran Berhasil</h1>
          </div>
        </div>
      </div>
    </section>

    <section class="ftco-section bg-light">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-lg-8">
            <div class="bg-white p-4 p-md-5 rounded shadow-sm text-center">
              <div class="mb-3">
                <span class="ion-ios-checkmark-circle text-primary" style="font-size: 64px;"></span>
              </div>
              <h2 class="mb-2">Terima Kasih!</h2>

              @if ($booking && $booking->isPaid())
                <p class="text-muted mb-4">
                  Pembayaran untuk pesanan <strong>{{ $booking->booking_code }}</strong> telah berhasil diverifikasi oleh Xendit dan pesanan Anda sudah <strong>Dikonfirmasi</strong>.
                </p>
              @elseif ($booking)
                <p class="text-muted mb-4">
                  Anda telah kembali dari halaman pembayaran Xendit untuk pesanan <strong>{{ $booking->booking_code }}</strong>. Status pesanan akan otomatis terkonfirmasi segera setelah notifikasi pembayaran diterima.
                </p>
              @else
                <p class="text-muted mb-4">
                  Pembayaran Anda telah diproses melalui Xendit. Silakan masuk ke akun Anda untuk memantau status konfirmasi pesanan.
                </p>
              @endif

              @include('landing.partials.payment-booking-summary', ['booking' => $booking])

              <div class="d-flex justify-content-center flex-wrap">
                @if ($booking)
                  <a href="{{ route('landing.booking.show', $booking) }}" class="btn btn-primary py-2 px-4 mr-2 mb-2">Detail Pesanan</a>
                  <a href="{{ route('pesanan-saya.index') }}" class="btn btn-secondary py-2 px-4 mr-2 mb-2">Pesanan Saya</a>
                @elseif (auth()->check())
                  <a href="{{ route('pesanan-saya.index') }}" class="btn btn-primary py-2 px-4 mr-2 mb-2">Pesanan Saya</a>
                @else
                  <a href="{{ route('login') }}" class="btn btn-primary py-2 px-4 mr-2 mb-2">Masuk ke Akun</a>
                @endif
                <a href="{{ route('landing.index') }}" class="btn btn-outline-secondary py-2 px-4 mb-2">Beranda</a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

@endsection

