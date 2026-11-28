<nav class="navbar navbar-expand-lg navbar-dark ftco_navbar bg-dark ftco-navbar-light" id="ftco-navbar">
  <div class="container">
    <a class="navbar-brand" href="{{ route('landing.index') }}">Wrent<span>RU</span></a>
    <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#ftco-nav" aria-controls="ftco-nav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="oi oi-menu"></span> Menu
    </button>

    <div class="collapse navbar-collapse" id="ftco-nav">
      <ul class="navbar-nav ml-auto align-items-lg-center">
        @foreach ([
          'index' => ['label' => 'Beranda', 'route' => 'landing.index'],
          'about' => ['label' => 'Tentang', 'route' => 'landing.about'],
          'cars' => ['label' => 'Mobil', 'route' => 'landing.cars'],
          'booking' => ['label' => 'Booking', 'route' => 'landing.booking'],
          'contact' => ['label' => 'Kontak', 'route' => 'landing.contact'],
        ] as $key => $item)
          <li class="nav-item {{ ($activeNav ?? '') === $key ? 'active' : '' }}">
            <a href="{{ route($item['route']) }}" class="nav-link text-nowrap">{{ $item['label'] }}</a>
          </li>
        @endforeach

        @auth
          <li class="nav-item {{ ($activeNav ?? '') === 'orders' ? 'active' : '' }}">
            <a href="{{ route('pesanan-saya.index') }}" class="nav-link text-nowrap">Pesanan Saya</a>
          </li>
          <li class="nav-item {{ ($activeNav ?? '') === 'history' ? 'active' : '' }}">
            <a href="{{ route('riwayat.index') }}" class="nav-link text-nowrap">Riwayat</a>
          </li>
          <li class="nav-item">
            <a
              href="{{ route('logout') }}"
              class="nav-link text-nowrap"
              onclick="event.preventDefault(); document.getElementById('landing-logout-form').submit();"
            >
              Keluar
            </a>
            <form id="landing-logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
              @csrf
            </form>
          </li>
        @else
          <li class="nav-item">
            <a href="{{ route('login') }}" class="nav-link text-nowrap">Masuk</a>
          </li>
        @endauth
      </ul>
    </div>
  </div>
</nav>
<!-- END nav -->
