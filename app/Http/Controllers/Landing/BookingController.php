<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Services\XenditService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class BookingController extends Controller
{
    /**
     * Halaman form pemesanan mobil di landing page.
     */
    public function index(Request $request): View
    {
        $cars = Car::query()
            ->where('status', 'active')
            ->withExists(['activeBookings as is_booked'])
            ->orderBy('name')
            ->get();

        $selectedCarId = $request->integer('car');
        $selectedCar = $selectedCarId ? $cars->firstWhere('id', $selectedCarId) : null;
        if (!$selectedCar) {
            $selectedCar = $cars->firstWhere('is_booked', false) ?? $cars->first();
        }

        $pickupDate = $this->normalizePrefillDate($request->query('pickup_date')) ?? now()->addDay()->format('Y-m-d');
        $dropoffDate = $this->normalizePrefillDate($request->query('dropoff_date')) ?? now()->addDays(2)->format('Y-m-d');

        return view('landing.booking', [
            'title' => 'Pemesanan Mobil',
            'activeNav' => 'booking',
            'cars' => $cars,
            'selectedCar' => $selectedCar,
            'identity' => $request->user()?->identity,
            'prefill' => [
                'pickup_location' => $request->query('pickup_location', ''),
                'dropoff_location' => $request->query('dropoff_location', ''),
                'pickup_date' => $pickupDate,
                'dropoff_date' => $dropoffDate,
                'pickup_time' => $this->normalizePrefillTime($request->query('pickup_time')) ?? '09:00',
                'dropoff_time' => '09:00',
            ],
        ]);
    }

    /**
     * Validasi jadwal & ketersediaan mobil, buat invoice Xendit dengan metadata sewa,
     * lalu arahkan ke Xendit. Data booking baru ditulis ke DB setelah pembayaran lunas.
     */
    public function store(Request $request, XenditService $xendit): RedirectResponse
    {
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'pickup_location' => ['required', 'string', 'max:150'],
            'dropoff_location' => ['required', 'string', 'max:150'],
            'pickup_date' => ['required', 'date'],
            'pickup_time' => ['required', 'string', 'max:20'],
            'dropoff_date' => ['required', 'date'],
            'dropoff_time' => ['required', 'string', 'max:20'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'car_id.required' => 'Silakan pilih mobil yang ingin disewa.',
            'car_id.exists' => 'Mobil yang dipilih tidak ditemukan.',
            'pickup_location.required' => 'Lokasi penjemputan wajib diisi.',
            'dropoff_location.required' => 'Lokasi pengembalian wajib diisi.',
            'pickup_date.required' => 'Tanggal penjemputan wajib diisi.',
            'pickup_time.required' => 'Waktu penjemputan wajib diisi.',
            'dropoff_date.required' => 'Tanggal pengembalian wajib diisi.',
            'dropoff_time.required' => 'Waktu pengembalian wajib diisi.',
            'phone.required' => 'Nomor HP/WhatsApp wajib diisi untuk koordinasi penjemputan.',
        ]);

        $startTime = $this->parseDateTime($validated['pickup_date'], $validated['pickup_time'], 'pickup_time');
        $endTime = $this->parseDateTime($validated['dropoff_date'], $validated['dropoff_time'], 'dropoff_time');

        if ($startTime->lt(now()->subMinutes(15))) {
            throw ValidationException::withMessages([
                'pickup_date' => 'Waktu penjemputan tidak boleh di masa lalu.',
            ]);
        }

        if ($endTime->lte($startTime)) {
            throw ValidationException::withMessages([
                'dropoff_date' => 'Waktu pengembalian harus lebih lambat dari waktu penjemputan.',
            ]);
        }

        $car = Car::findOrFail($validated['car_id']);

        if ($car->status !== 'active') {
            throw ValidationException::withMessages([
                'car_id' => 'Mobil sedang dalam perawatan dan belum dapat disewa.',
            ]);
        }

        if (Booking::hasActiveOverlap($car->id, $startTime, $endTime)) {
            throw ValidationException::withMessages([
                'car_id' => 'Mobil sudah dibooking pada jadwal tersebut. Silakan pilih jadwal atau mobil lain.',
            ]);
        }

        $user = $request->user();
        $user->identity()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'phone' => $validated['phone'],
                'address' => $validated['address'] ?? $user->identity?->address,
            ]
        );

        $days = Booking::calculateDurationDays($startTime, $endTime);
        $totalPrice = $days * (float) $car->price_per_day;
        $externalId = 'PEND-' . strtoupper(Str::random(10));

        try {
            $invoice = $xendit->createPendingInvoice([
                'external_id' => $externalId,
                'amount' => (float) $totalPrice,
                'currency' => 'IDR',
                'locale' => 'id',
                'payer_email' => $user->email,
                'description' => sprintf('Sewa %s (%s - %s)', $car->name, $startTime->format('d M Y H:i'), $endTime->format('d M Y H:i')),
                'success_redirect_url' => (string) (config('services.xendit.success_url') ?: route('payment.success')),
                'failure_redirect_url' => (string) (config('services.xendit.failure_url') ?: route('payment.failed')),
                'invoice_duration' => 86400,
                'customer' => array_filter([
                    'given_names' => $user->name,
                    'email' => $user->email,
                    'mobile_number' => $validated['phone'],
                ]),
                'items' => [
                    [
                        'name' => sprintf('%s (%d hari)', $car->name, $days),
                        'quantity' => $days,
                        'price' => (float) $car->price_per_day,
                    ],
                ],
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'car_id' => (string) $car->id,
                    'pickup_location' => (string) ($validated['pickup_location'] ?? ''),
                    'dropoff_location' => (string) ($validated['dropoff_location'] ?? ''),
                    'start_time' => $startTime->toIso8601String(),
                    'end_time' => $endTime->toIso8601String(),
                    'total_price' => (string) $totalPrice,
                    'customer_note' => (string) ($validated['customer_note'] ?? ''),
                ],
            ]);

            if (filled($invoice['id'])) {
                $request->session()->put('pending_xendit_invoice_id', $invoice['id']);
            }

            return redirect()->away($invoice['invoice_url']);
        } catch (Throwable $e) {
            Log::error('Gagal membuat invoice Xendit', [
                'external_id' => $externalId,
                'error' => $e->getMessage(),
            ]);

            $detail = config('app.debug') ? ' (' . $e->getMessage() . ')' : '';

            return back()
                ->withInput()
                ->with('error', 'Gerbang pembayaran tidak dapat dihubungi. Silakan coba lagi.' . $detail);
        }
    }

    /**
     * Halaman daftar pesanan milik pengguna yang sedang login.
     */
    public function myOrders(Request $request): View
    {
        $status = $request->query('status');
        $allowedStatuses = ['pending_payment', 'waiting_verification', 'confirmed', 'completed', 'cancelled'];
        $activeStatus = in_array($status, $allowedStatuses, true) ? $status : null;

        $baseQuery = $request->user()->bookings();

        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookings = (clone $baseQuery)
            ->with(['car', 'latestPayment'])
            ->when($activeStatus !== null, fn($q) => $q->where('status', $activeStatus))
            ->orderByDesc('created_at')
            ->paginate(10)
            ->withQueryString();

        return view('landing.my-orders', [
            'title' => 'Pesanan Saya',
            'activeNav' => 'orders',
            'bookings' => $bookings,
            'activeStatus' => $activeStatus,
            'counts' => $counts,
        ]);
    }

    /**
     * Halaman riwayat transaksi selesai & dibatalkan milik pengguna yang sedang login.
     */
    public function history(Request $request): View
    {
        $historyStatuses = ['completed', 'cancelled'];
        $status = $request->query('status');
        $activeStatus = in_array($status, $historyStatuses, true) ? $status : null;

        $baseQuery = $request->user()->bookings()->whereIn('status', $historyStatuses);

        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookings = (clone $baseQuery)
            ->with(['car', 'latestPayment'])
            ->when($activeStatus !== null, fn($q) => $q->where('status', $activeStatus))
            ->orderByDesc('end_time')
            ->paginate(10)
            ->withQueryString();

        return view('landing.history', [
            'title' => 'Riwayat Sewa',
            'activeNav' => 'history',
            'bookings' => $bookings,
            'activeStatus' => $activeStatus,
            'counts' => $counts,
        ]);
    }

    /**
     * Halaman detail pesanan dan status pembayaran.
     */
    public function show(Request $request, Booking $booking): View
    {
        $this->authorizeOwner($request, $booking);

        $booking->load(['car', 'user.identity', 'payments']);

        return view('landing.booking-show', [
            'title' => 'Detail Pesanan ' . $booking->booking_code,
            'activeNav' => 'orders',
            'booking' => $booking,
            'latestPayment' => $booking->payments->sortByDesc('id')->first(),
        ]);
    }

    /**
     * Buat atau lanjutkan pembayaran Xendit untuk pesanan yang masih pending_payment.
     */
    public function pay(Request $request, Booking $booking, XenditService $xendit): RedirectResponse
    {
        $this->authorizeOwner($request, $booking);

        if ($booking->isPaid() || $booking->status !== 'pending_payment') {
            return redirect()
                ->route('landing.booking.show', $booking)
                ->with('info', 'Pesanan ini tidak memerlukan pembayaran lagi.');
        }

        $payment = $booking->latestPayment;

        if ($payment && $payment->isPending() && filled($payment->provider_invoice_id)) {
            try {
                $existing = $xendit->getInvoice($payment->provider_invoice_id);
                $status = strtoupper((string) $existing->getStatus());

                if ($status === 'PENDING' && filled($existing->getInvoiceUrl())) {
                    return redirect()->away((string) $existing->getInvoiceUrl());
                }

                if (in_array($status, ['PAID', 'SETTLED'], true)) {
                    $xendit->applyGatewayStatus($payment, $status);

                    return redirect()
                        ->route('landing.booking.show', $booking)
                        ->with('success', 'Pembayaran sudah lunas dan pesanan Anda telah dikonfirmasi.');
                }
            } catch (Throwable $e) {
                Log::warning('Gagal mengecek invoice Xendit sebelumnya, membuat invoice baru.', [
                    'booking_code' => $booking->booking_code,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (!$payment || !$payment->isPending() || filled($payment->provider_invoice_id)) {
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'method' => 'transfer',
                'rental_bank_account_id' => null,
                'amount' => $booking->total_price,
                'status' => 'pending',
                'expires_at' => now()->addHours(24),
            ]);
        }

        try {
            $invoice = $xendit->createInvoice($booking, $payment);

            return redirect()->away($invoice['invoice_url']);
        } catch (Throwable $e) {
            Log::error('Gagal membuat ulang invoice Xendit', [
                'booking_code' => $booking->booking_code,
                'error' => $e->getMessage(),
            ]);

            $detail = config('app.debug') ? ' (' . $e->getMessage() . ')' : '';

            return redirect()
                ->route('landing.booking.show', $booking)
                ->with('error', 'Tidak dapat terhubung ke Xendit saat ini. Periksa konfigurasi XENDIT_SECRET_KEY atau coba beberapa saat lagi.' . $detail);
        }
    }

    /**
     * Sinkronkan status pembayaran secara manual dengan API Xendit.
     */
    public function syncStatus(Request $request, Booking $booking, XenditService $xendit): RedirectResponse
    {
        $this->authorizeOwner($request, $booking);

        $payment = $booking->latestPayment;
        if (!$payment || blank($payment->provider_invoice_id)) {
            return redirect()
                ->route('landing.booking.show', $booking)
                ->with('info', 'Belum ada invoice Xendit untuk diperiksa.');
        }

        try {
            $updated = $xendit->syncPaymentStatus($payment);
            $message = $updated->isPaid()
                ? 'Pembayaran berhasil diverifikasi dan pesanan Anda dikonfirmasi!'
                : 'Status pembayaran saat ini: ' . strtoupper($updated->status) . '.';

            return redirect()
                ->route('landing.booking.show', $booking)
                ->with($updated->isPaid() ? 'success' : 'info', $message);
        } catch (Throwable $e) {
            Log::error('Gagal sinkronisasi status Xendit', [
                'booking_code' => $booking->booking_code,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('landing.booking.show', $booking)
                ->with('error', 'Gagal memeriksa status pembayaran ke Xendit.');
        }
    }

    /**
     * Batalkan pesanan yang masih menunggu pembayaran.
     */
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        $this->authorizeOwner($request, $booking);

        if ($booking->status !== 'pending_payment' || $booking->isPaid()) {
            return redirect()
                ->route('landing.booking.show', $booking)
                ->with('error', 'Hanya pesanan yang belum dibayar yang dapat dibatalkan.');
        }

        DB::transaction(function () use ($booking) {
            $booking->update(['status' => 'cancelled']);
            $booking->payments()
                ->whereIn('status', Payment::PENDING_STATUSES)
                ->update(['status' => 'expired']);
        });

        return redirect()
            ->route('landing.booking.show', $booking)
            ->with('success', 'Pesanan ' . $booking->booking_code . ' telah dibatalkan.');
    }

    private function authorizeOwner(Request $request, Booking $booking): void
    {
        $user = $request->user();
        if (!$user || ($booking->user_id !== $user->id && $user->role !== 'admin')) {
            abort(403, 'Anda tidak memiliki akses ke pesanan ini.');
        }
    }

    private function parseDateTime(string $date, string $time, string $field): Carbon
    {
        try {
            return Carbon::parse(trim($date . ' ' . $time));
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $field => 'Format tanggal atau waktu tidak valid.',
            ]);
        }
    }

    private function normalizePrefillDate(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizePrefillTime(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i');
        } catch (Throwable) {
            return null;
        }
    }
}
