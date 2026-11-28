<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Xendit\Configuration;
use Xendit\Invoice\CreateInvoiceRequest;
use Xendit\Invoice\Invoice;
use Xendit\Invoice\InvoiceApi;

class XenditService
{
    private ?InvoiceApi $invoiceApi = null;

    /**
     * Gunakan instance InvoiceApi kustom (misalnya untuk mock pada unit test).
     */
    public function setInvoiceApi(InvoiceApi $invoiceApi): self
    {
        $this->invoiceApi = $invoiceApi;

        return $this;
    }

    /**
     * Ambil dan validasi XENDIT_SECRET_KEY dari config/services.php (dengan fallback .env).
     */
    public function secretKey(): string
    {
        $raw = config('services.xendit.secret') ?: config('services.xendit.secret_key');
        $secret = trim((string) $raw, " \t\n\r\0\x0B\"'");

        if (($secret === '' || $secret === 'secret') && !app()->runningUnitTests()) {
            $envPath = base_path('.env');
            if (is_file($envPath) && is_readable($envPath)) {
                $parsed = \Dotenv\Dotenv::parse((string) file_get_contents($envPath));
                $secret = trim((string) ($parsed['XENDIT_SECRET_KEY'] ?? ''), " \t\n\r\0\x0B\"'");
            }
        }

        if ($secret === '' || $secret === 'secret') {
            throw new RuntimeException('Kunci API Xendit (XENDIT_SECRET_KEY) belum diisi dengan Secret Key Xendit yang valid.');
        }

        if (str_starts_with($secret, 'xnd_public_')) {
            throw new RuntimeException('XENDIT_SECRET_KEY berisi Public Key (xnd_public_...). Gunakan Secret Key (xnd_development_... atau xnd_production_...) dari Xendit Dashboard.');
        }

        if (!str_starts_with($secret, 'xnd_development_') && !str_starts_with($secret, 'xnd_production_')) {
            throw new RuntimeException('Format XENDIT_SECRET_KEY tidak valid (harus diawali xnd_development_ atau xnd_production_).');
        }

        return $secret;
    }

    /**
     * Buat instance InvoiceApi sesuai panduan resmi Xendit PHP SDK.
     */
    protected function api(): InvoiceApi
    {
        if ($this->invoiceApi !== null) {
            return $this->invoiceApi;
        }

        $secret = $this->secretKey();
        Configuration::setXenditKey($secret);
        $config = (new Configuration())->setApiKey($secret);

        return new InvoiceApi(null, $config);
    }

    /**
     * Buat invoice Xendit tanpa menulis ke tabel bookings terlebih dahulu.
     * Detail sewa dititipkan di metadata invoice dan baru disimpan ke DB setelah PAID.
     *
     * @return array{id: string, invoice_url: string, status: string}
     */
    public function createPendingInvoice(array $payload): array
    {
        $invoice = $this->api()->createInvoice(new CreateInvoiceRequest($payload));

        return [
            'id' => (string) $invoice->getId(),
            'invoice_url' => (string) $invoice->getInvoiceUrl(),
            'status' => (string) $invoice->getStatus(),
        ];
    }

    /**
     * Rekonstruksi Booking & Payment dari metadata invoice Xendit secara idempoten.
     */
    public function createBookingFromInvoice(Invoice $invoice, string $invoiceId): ?Booking
    {
        $existing = Payment::where('provider_invoice_id', $invoiceId)->with('booking.car')->first();
        if ($existing && $existing->booking) {
            return $existing->booking;
        }

        $metadata = (array) ($invoice->getMetadata() ?? []);
        $car = \App\Models\Car::find($metadata['car_id'] ?? null);
        $user = \App\Models\User::find($metadata['user_id'] ?? null);

        if (!$car || !$user || empty($metadata['start_time']) || empty($metadata['end_time'])) {
            return null;
        }

        $start = \Illuminate\Support\Carbon::parse($metadata['start_time']);
        $end = \Illuminate\Support\Carbon::parse($metadata['end_time']);
        $total = isset($metadata['total_price']) ? (float) $metadata['total_price'] : (float) $invoice->getAmount();

        return DB::transaction(function () use ($car, $user, $metadata, $start, $end, $total, $invoiceId) {
            $alreadyPaid = Payment::where('provider_invoice_id', $invoiceId)->lockForUpdate()->first();
            if ($alreadyPaid && $alreadyPaid->booking) {
                return $alreadyPaid->booking;
            }

            $booking = $car->bookings()->create([
                'user_id' => $user->id,
                'booking_code' => 'BK-' . strtoupper(\Illuminate\Support\Str::random(10)),
                'pickup_location' => ($metadata['pickup_location'] ?? '') !== '' ? $metadata['pickup_location'] : null,
                'dropoff_location' => ($metadata['dropoff_location'] ?? '') !== '' ? $metadata['dropoff_location'] : null,
                'start_time' => $start,
                'end_time' => $end,
                'status' => 'confirmed',
                'total_price' => $total,
                'customer_note' => ($metadata['customer_note'] ?? '') !== '' ? $metadata['customer_note'] : null,
                'expires_at' => $end,
            ]);

            $booking->payments()->create([
                'method' => 'transfer',
                'provider_invoice_id' => $invoiceId,
                'amount' => $total,
                'status' => 'completed',
                'expires_at' => $end,
                'paid_at' => now(),
            ]);

            return $booking->load('car');
        });
    }

    /**
     * Buat invoice Xendit untuk booking & payment terkait, lalu simpan provider_invoice_id.
     *
     * @return array{id: string, invoice_url: string, status: string}
     */
    public function createInvoice(Booking $booking, Payment $payment): array
    {
        $booking->loadMissing(['car', 'user.identity']);

        $days = Booking::calculateDurationDays($booking->start_time, $booking->end_time);
        $carName = $booking->car?->name ?? 'Mobil Rental';
        $customerEmail = $booking->user?->email ?? 'customer@example.com';

        $customerPayload = [
            'given_names' => $booking->user?->name ?? 'Pelanggan',
            'email' => $customerEmail,
        ];

        $phone = $booking->user?->identity?->phone;
        if (filled($phone)) {
            $customerPayload['mobile_number'] = $phone;
        }

        $payload = [
            'external_id' => $payment->number,
            'amount' => (float) $payment->amount,
            'payer_email' => $customerEmail,
            'description' => sprintf('Sewa %s (%s) - %d hari', $carName, $booking->booking_code, $days),
            'invoice_duration' => 86400,
            'currency' => 'IDR',
            'locale' => 'id',
            'customer' => $customerPayload,
            'success_redirect_url' => $this->appendBookingParam(
                (string) (config('services.xendit.success_url') ?: route('payment.success')),
                $booking->booking_code
            ),
            'failure_redirect_url' => $this->appendBookingParam(
                (string) (config('services.xendit.failure_url') ?: route('payment.failed')),
                $booking->booking_code
            ),
            'items' => [
                [
                    'name' => sprintf('%s (%d hari)', $carName, $days),
                    'quantity' => $days,
                    'price' => (float) ($booking->car?->price_per_day ?? $payment->amount),
                ],
            ],
        ];

        $invoice = $this->api()->createInvoice(new CreateInvoiceRequest($payload));
        $invoiceId = (string) $invoice->getId();
        $invoiceUrl = (string) $invoice->getInvoiceUrl();
        $status = (string) $invoice->getStatus();

        $payment->update([
            'provider_invoice_id' => $invoiceId,
        ]);

        return [
            'id' => $invoiceId,
            'invoice_url' => $invoiceUrl,
            'status' => $status,
        ];
    }

    /**
     * Ambil detail invoice Xendit berdasarkan ID invoice.
     */
    public function getInvoice(string $invoiceId): Invoice
    {
        return $this->api()->getInvoiceById($invoiceId);
    }

    /**
     * Sinkronisasi status pembayaran langsung dari API Xendit (berguna saat redirect kembali).
     */
    public function syncPaymentStatus(Payment $payment): Payment
    {
        if (blank($payment->provider_invoice_id) || $payment->isPaid()) {
            return $payment;
        }

        $invoice = $this->getInvoice($payment->provider_invoice_id);
        $status = strtoupper((string) $invoice->getStatus());

        return $this->applyGatewayStatus($payment, $status);
    }

    /**
     * Verifikasi token callback webhook Xendit dari header x-callback-token.
     */
    public function verifyWebhookToken(?string $token): bool
    {
        $expected = (string) config('services.xendit.webhook_secret');
        if ($expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Proses payload webhook invoice dari Xendit secara idempoten.
     */
    public function handleWebhookPayload(array $payload): ?Payment
    {
        $invoiceId = $payload['id'] ?? null;
        $externalId = $payload['external_id'] ?? null;
        $status = strtoupper((string) ($payload['status'] ?? ''));

        if (blank($invoiceId) && blank($externalId)) {
            return null;
        }

        $payment = Payment::query()
            ->when(filled($invoiceId), fn($q) => $q->where('provider_invoice_id', $invoiceId))
            ->when(blank($invoiceId) && filled($externalId), fn($q) => $q->where('number', $externalId))
            ->first();

        if (!$payment && filled($externalId)) {
            $payment = Payment::where('number', $externalId)->first();
        }

        if (!$payment) {
            return null;
        }

        if (isset($payload['amount']) && (float) $payload['amount'] < (float) $payment->amount) {
            throw new RuntimeException('Nominal pembayaran webhook tidak sesuai dengan tagihan.');
        }

        if (filled($invoiceId) && blank($payment->provider_invoice_id)) {
            $payment->provider_invoice_id = (string) $invoiceId;
            $payment->save();
        }

        return $this->applyGatewayStatus($payment, $status);
    }

    /**
     * Terapkan status invoice Xendit ke record Payment & Booking dalam transaksi DB.
     */
    public function applyGatewayStatus(Payment $payment, string $gatewayStatus): Payment
    {
        $normalized = strtoupper($gatewayStatus);

        return DB::transaction(function () use ($payment, $normalized) {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $booking = $lockedPayment->booking()->lockForUpdate()->first();

            if (in_array($normalized, ['PAID', 'SETTLED'], true)) {
                if (!$lockedPayment->isPaid()) {
                    $lockedPayment->markAsPaid();
                }

                if ($booking && in_array($booking->status, ['pending_payment', 'waiting_verification'], true)) {
                    $booking->update(['status' => 'confirmed']);
                }
            } elseif ($normalized === 'EXPIRED') {
                if ($lockedPayment->isPending()) {
                    $lockedPayment->update(['status' => 'expired']);
                }

                if ($booking && $booking->status === 'pending_payment' && !$booking->isPaid()) {
                    $booking->update(['status' => 'cancelled']);
                }
            }

            return $lockedPayment->fresh(['booking']);
        });
    }

    private function appendBookingParam(string $baseUrl, string $bookingCode): string
    {
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl . $separator . 'booking=' . urlencode($bookingCode);
    }
}
