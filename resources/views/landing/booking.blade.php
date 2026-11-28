@extends('landing.layouts.app')

@section('content')

    <section class="hero-wrap hero-wrap-2 js-fullheight" style="background-image: url('{{ asset('landing/car-img/car4.jpeg') }}');" data-stellar-background-ratio="0.5">
      <div class="overlay"></div>
      <div class="container">
        <div class="row no-gutters slider-text js-fullheight align-items-end justify-content-start">
          <div class="col-md-9 ftco-animate pb-5">
            <p class="breadcrumbs">
              <span class="mr-2"><a href="{{ route('landing.index') }}">Beranda <i class="ion-ios-arrow-forward"></i></a></span>
              <span>Pemesanan <i class="ion-ios-arrow-forward"></i></span>
            </p>
            <h1 class="mb-3 bread">Pemesanan &amp; Pembayaran</h1>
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
        @if ($errors->any())
          <div class="alert alert-danger">
            <strong>Periksa kembali isian Anda:</strong>
            <ul class="mb-0 pl-3 mt-1">
              @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        @guest
          <div class="alert alert-warning d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-4">
            <div class="mb-2 mb-md-0">
              <strong>Belum masuk akun?</strong> Silakan masuk atau daftar terlebih dahulu untuk menyelesaikan pemesanan dan pembayaran via Xendit.
            </div>
            <div class="text-nowrap">
              <a href="{{ route('login') }}" class="btn btn-primary btn-sm mr-2">Masuk</a>
              <a href="{{ route('register') }}" class="btn btn-secondary btn-sm">Daftar</a>
            </div>
          </div>
        @endguest

        <style>
          .booking-form-label {
            font-size: 0.78rem;
            font-weight: 600;
            color: #212529;
            margin-bottom: 0.35rem;
            display: block;
            white-space: nowrap;
          }
          @media (min-width: 992px) {
            .booking-summary-sticky {
              position: sticky;
              top: 90px;
            }
          }
        </style>

        <div class="row">
          <div class="col-lg-8 mb-4">
            <form action="{{ route('landing.booking.store') }}" method="POST" class="bg-white p-4 p-md-5 rounded shadow-sm contact-form">
              @csrf
              <h3 class="mb-4">Formulir Pemesanan Mobil</h3>

              <div class="form-group">
                <label for="car_id" class="booking-form-label">Pilih Mobil</label>
                <select name="car_id" id="car_id" class="form-control @error('car_id') is-invalid @enderror" required>
                  <option value="">-- Pilih Armada Mobil --</option>
                  @foreach ($cars as $car)
                    <option
                      value="{{ $car->id }}"
                      data-name="{{ $car->name }}"
                      data-price="{{ (float) $car->price_per_day }}"
                      data-image="{{ $car->image_url }}"
                      data-transmission="{{ ucfirst($car->transmission) }}"
                      data-seats="{{ $car->seat_capacity }}"
                      data-plate="{{ $car->license_plate }}"
                      @selected((int) old('car_id', $selectedCar?->id) === (int) $car->id)
                    >
                      {{ $car->name }} ({{ ucfirst($car->transmission) }}, {{ $car->seat_capacity }} kursi) &mdash; Rp{{ number_format($car->price_per_day, 0, ',', '.') }}/hari
                    </option>
                  @endforeach
                </select>
                @error('car_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>

              <div class="row">
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="pickup_location" class="booking-form-label">Lokasi Penjemputan</label>
                    <input
                      type="text"
                      name="pickup_location"
                      id="pickup_location"
                      class="form-control @error('pickup_location') is-invalid @enderror"
                      value="{{ old('pickup_location', $prefill['pickup_location']) }}"
                      placeholder="Contoh: Bandara Soekarno-Hatta / Stasiun Gambir"
                      required
                    >
                    @error('pickup_location')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="dropoff_location" class="booking-form-label">Lokasi Pengembalian</label>
                    <input
                      type="text"
                      name="dropoff_location"
                      id="dropoff_location"
                      class="form-control @error('dropoff_location') is-invalid @enderror"
                      value="{{ old('dropoff_location', $prefill['dropoff_location']) }}"
                      placeholder="Contoh: Kantor WrentRU Jakarta Pusat"
                      required
                    >
                    @error('dropoff_location')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-md-3 col-sm-6">
                  <div class="form-group">
                    <label for="pickup_date" class="booking-form-label">Tanggal Ambil</label>
                    <input
                      type="date"
                      name="pickup_date"
                      id="pickup_date"
                      class="form-control @error('pickup_date') is-invalid @enderror"
                      value="{{ old('pickup_date', $prefill['pickup_date']) }}"
                      min="{{ now()->format('Y-m-d') }}"
                      required
                    >
                    @error('pickup_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
                <div class="col-md-3 col-sm-6">
                  <div class="form-group">
                    <label for="pickup_time" class="booking-form-label">Jam Ambil</label>
                    <input
                      type="time"
                      name="pickup_time"
                      id="pickup_time"
                      class="form-control @error('pickup_time') is-invalid @enderror"
                      value="{{ old('pickup_time', $prefill['pickup_time']) }}"
                      required
                    >
                    @error('pickup_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
                <div class="col-md-3 col-sm-6">
                  <div class="form-group">
                    <label for="dropoff_date" class="booking-form-label">Tanggal Kembali</label>
                    <input
                      type="date"
                      name="dropoff_date"
                      id="dropoff_date"
                      class="form-control @error('dropoff_date') is-invalid @enderror"
                      value="{{ old('dropoff_date', $prefill['dropoff_date']) }}"
                      min="{{ now()->format('Y-m-d') }}"
                      required
                    >
                    @error('dropoff_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
                <div class="col-md-3 col-sm-6">
                  <div class="form-group">
                    <label for="dropoff_time" class="booking-form-label">Jam Kembali</label>
                    <input
                      type="time"
                      name="dropoff_time"
                      id="dropoff_time"
                      class="form-control @error('dropoff_time') is-invalid @enderror"
                      value="{{ old('dropoff_time', $prefill['dropoff_time']) }}"
                      required
                    >
                    @error('dropoff_time')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="phone" class="booking-form-label">No. HP / WhatsApp</label>
                    <input
                      type="text"
                      name="phone"
                      id="phone"
                      class="form-control @error('phone') is-invalid @enderror"
                      value="{{ old('phone', $identity?->phone) }}"
                      placeholder="081234567890"
                      maxlength="20"
                      required
                    >
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-group">
                    <label for="address" class="booking-form-label">Alamat Lengkap</label>
                    <input
                      type="text"
                      name="address"
                      id="address"
                      class="form-control @error('address') is-invalid @enderror"
                      value="{{ old('address', $identity?->address) }}"
                      placeholder="Alamat domisili / titik temu"
                    >
                    @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                  </div>
                </div>
              </div>

              <div class="form-group">
                <label for="customer_note" class="booking-form-label">Catatan Tambahan (Opsional)</label>
                <textarea
                  name="customer_note"
                  id="customer_note"
                  rows="3"
                  class="form-control @error('customer_note') is-invalid @enderror"
                  placeholder="Contoh: Butuh kursi anak, lepas kunci / dengan sopir, dll."
                >{{ old('customer_note') }}</textarea>
                @error('customer_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
              </div>

              <div class="form-group mb-0 pt-2">
                @auth
                  <button type="submit" class="btn btn-primary py-3 px-5">
                    Lanjutkan ke Pembayaran Xendit
                  </button>
                @else
                  <a href="{{ route('login') }}" class="btn btn-primary py-3 px-5">
                    Masuk untuk Melanjutkan Pembayaran
                  </a>
                @endauth
              </div>
            </form>
          </div>

          <div class="col-lg-4">
            <div class="bg-white p-4 rounded shadow-sm mb-4 booking-summary-sticky">
              <h4 class="mb-3">Ringkasan Sewa</h4>

              <div class="mb-3">
                <img
                  id="summary-car-image"
                  src="{{ $selectedCar?->image_url ?? asset('landing/images/car-1.jpg') }}"
                  data-default-image="{{ asset('landing/images/car-1.jpg') }}"
                  onerror="this.onerror=null;this.src=this.dataset.defaultImage;"
                  alt="{{ $selectedCar?->name ?? 'Preview Mobil' }}"
                  class="img-fluid rounded w-100"
                  style="height: 190px; object-fit: cover;"
                >
              </div>

              <h5 id="summary-car-name" class="mb-1">{{ $selectedCar?->name ?? 'Pilih Mobil' }}</h5>
              <p id="summary-car-meta" class="text-muted small mb-3">
                @if ($selectedCar)
                  {{ $selectedCar->license_plate }} &middot; {{ ucfirst($selectedCar->transmission) }} &middot; {{ $selectedCar->seat_capacity }} Kursi
                @else
                  Silakan pilih armada di formulir
                @endif
              </p>

              <hr>

              <div class="small mb-3">
                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">Penjemputan</span>
                  <span id="summary-pickup-location" class="font-weight-bold text-dark text-right ml-2">-</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">Pengembalian</span>
                  <span id="summary-dropoff-location" class="font-weight-bold text-dark text-right ml-2">-</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">Jadwal Ambil</span>
                  <span id="summary-pickup-schedule" class="font-weight-bold text-dark text-right ml-2">-</span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                  <span class="text-muted">Jadwal Kembali</span>
                  <span id="summary-dropoff-schedule" class="font-weight-bold text-dark text-right ml-2">-</span>
                </div>
                <div class="d-flex justify-content-between">
                  <span class="text-muted">No. HP</span>
                  <span id="summary-phone" class="font-weight-bold text-dark text-right ml-2">-</span>
                </div>
              </div>

              <hr>

              <div class="d-flex justify-content-between mb-2">
                <span class="text-muted">Harga per Hari</span>
                <strong id="summary-price-per-day" class="text-dark">
                  Rp{{ number_format($selectedCar?->price_per_day ?? 0, 0, ',', '.') }}
                </strong>
              </div>
              <div class="d-flex justify-content-between mb-2">
                <span class="text-muted">Durasi Sewa</span>
                <strong id="summary-days" class="text-dark">1 Hari</strong>
              </div>
              <hr>
              <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="font-weight-bold text-dark">Total Pembayaran</span>
                <h4 id="summary-total" class="mb-0 text-primary font-weight-bold">
                  Rp{{ number_format($selectedCar?->price_per_day ?? 0, 0, ',', '.') }}
                </h4>
              </div>

              <div class="p-3 bg-light rounded border">
                <p class="mb-1 font-weight-bold text-dark small">Payment Gateway: Xendit</p>
                <p class="mb-0 text-muted small">
                  Mendukung Virtual Account (BCA, BNI, BRI, Mandiri, Permata), QRIS, E-Wallet (OVO, DANA, ShopeePay), Kartu Kredit, dan Gerai Retail. Status pesanan terkonfirmasi otomatis setelah pembayaran berhasil.
                </p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

@endsection

@push('scripts')
<script>
  (function () {
    var carSelect = document.getElementById('car_id');
    var pickupLocation = document.getElementById('pickup_location');
    var dropoffLocation = document.getElementById('dropoff_location');
    var pickupDate = document.getElementById('pickup_date');
    var pickupTime = document.getElementById('pickup_time');
    var dropoffDate = document.getElementById('dropoff_date');
    var dropoffTime = document.getElementById('dropoff_time');
    var phoneInput = document.getElementById('phone');

    var summaryImage = document.getElementById('summary-car-image');
    var summaryName = document.getElementById('summary-car-name');
    var summaryMeta = document.getElementById('summary-car-meta');
    var summaryPickupLocation = document.getElementById('summary-pickup-location');
    var summaryDropoffLocation = document.getElementById('summary-dropoff-location');
    var summaryPickupSchedule = document.getElementById('summary-pickup-schedule');
    var summaryDropoffSchedule = document.getElementById('summary-dropoff-schedule');
    var summaryPhone = document.getElementById('summary-phone');
    var summaryPrice = document.getElementById('summary-price-per-day');
    var summaryDays = document.getElementById('summary-days');
    var summaryTotal = document.getElementById('summary-total');

    function formatRupiah(amount) {
      return 'Rp' + Math.round(amount).toLocaleString('id-ID');
    }

    function formatSchedule(dateStr, timeStr) {
      if (!dateStr) {
        return '-';
      }
      var dateObj = new Date(dateStr + 'T' + (timeStr || '00:00'));
      if (isNaN(dateObj.getTime())) {
        return dateStr + (timeStr ? ', ' + timeStr : '');
      }
      var formattedDate = dateObj.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric'
      });
      return timeStr ? formattedDate + ', ' + timeStr : formattedDate;
    }

    function calculateDays() {
      if (!pickupDate.value || !dropoffDate.value) {
        return 1;
      }
      var start = new Date(pickupDate.value + 'T' + (pickupTime.value || '09:00'));
      var end = new Date(dropoffDate.value + 'T' + (dropoffTime.value || '09:00'));
      var diffMs = end.getTime() - start.getTime();
      if (isNaN(diffMs) || diffMs <= 0) {
        return 1;
      }
      return Math.max(1, Math.ceil(diffMs / (1000 * 60 * 60 * 24)));
    }

    function updateSummary() {
      var opt = carSelect.options[carSelect.selectedIndex];
      var price = opt && opt.dataset.price ? parseFloat(opt.dataset.price) : 0;
      var days = calculateDays();

      if (opt && opt.value) {
        summaryImage.src = opt.dataset.image || summaryImage.dataset.defaultImage;
        summaryImage.alt = opt.dataset.name || 'Preview Mobil';
        summaryName.textContent = opt.dataset.name || 'Mobil';
        summaryMeta.textContent = opt.dataset.plate + ' \u00b7 ' + opt.dataset.transmission + ' \u00b7 ' + opt.dataset.seats + ' Kursi';
      } else {
        summaryImage.src = summaryImage.dataset.defaultImage;
        summaryImage.alt = 'Preview Mobil';
        summaryName.textContent = 'Pilih Mobil';
        summaryMeta.textContent = 'Silakan pilih armada di formulir';
      }

      summaryPickupLocation.textContent = pickupLocation.value.trim() || '-';
      summaryDropoffLocation.textContent = dropoffLocation.value.trim() || '-';
      summaryPickupSchedule.textContent = formatSchedule(pickupDate.value, pickupTime.value);
      summaryDropoffSchedule.textContent = formatSchedule(dropoffDate.value, dropoffTime.value);
      summaryPhone.textContent = phoneInput.value.trim() || '-';

      summaryPrice.textContent = formatRupiah(price);
      summaryDays.textContent = days + ' Hari';
      summaryTotal.textContent = formatRupiah(price * days);
    }

    [carSelect, pickupLocation, dropoffLocation, pickupDate, pickupTime, dropoffDate, dropoffTime, phoneInput].forEach(function (el) {
      if (el) {
        el.addEventListener('change', updateSummary);
        el.addEventListener('input', updateSummary);
      }
    });

    updateSummary();
  })();
</script>
@endpush
