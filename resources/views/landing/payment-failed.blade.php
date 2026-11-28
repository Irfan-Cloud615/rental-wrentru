@extends('landing.layouts.app')

@section('content')

    <section class="hero-wrap hero-wrap-2 js-fullheight" style="background-image: url('{{ asset('landing/car-img/car4.jpeg') }}');" data-stellar-background-ratio="0.5">
      <div class="overlay"></div>
      <div class="container">
        <div class="row no-gutters slider-text js-fullheight align-items-end justify-content-start">
          <div class="col-md-9 ftco-animate pb-5">
            <p class="breadcrumbs">
              <span class="mr-2"><a href="{{ route('landing.index') }}">Beranda <i class="ion-ios-arrow-forward"></i></a></span>
              <span>Pembayaran Gagal <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Pembayaran Belum Selesai</h1>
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
                <span class="ion-ios-close-circle text-danger" style="font-size: 64px;"></span>
              </div>
              <h2 class="mb-2">Pembayaran Dibatalkan / Gagal</h2>
              <p class="text-muted mb-4">
                Pembayaran melalui Xendit belum selesai atau telah melewati batas waktu. Anda dapat melakukan pembayaran ulang selama pesanan masih berstatus menunggu pembayaran.
              </p>

              @include('landing.partials.payment-booking-summary', ['booking' => $booking])

              <div class="d-flex justify-content-center flex-wrap">
                @if ($booking)
                  @if ($booking->status === 'pending_payment' && !$booking->isPaid())
                    <form action="{{ route('landing.booking.pay', $booking) }}" method="POST" class="mr-2 mb-2">
                      @csrf
                      <button type="submit" class="btn btn-primary py-2 px-4">Bayar Ulang via Xendit</button>
                    </form>
                  @endif
                  <a href="{{ route('landing.booking.show', $booking) }}" class="btn btn-secondary py-2 px-4 mr-2 mb-2">Detail Pesanan</a>
                  <a href="{{ route('pesanan-saya.index') }}" class="btn btn-outline-secondary py-2 px-4 mr-2 mb-2">Pesanan Saya</a>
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

