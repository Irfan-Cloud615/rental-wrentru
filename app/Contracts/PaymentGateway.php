<?php

namespace App\Contracts;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Kontrak payment gateway. Driver "manual" memproses cash & transfer tanpa API eksternal,
 * driver lain (midtrans/xendit) nanti cukup implements interface yang sama.
 */
interface PaymentGateway
{
    /**
     * Nama driver, sama dengan kolom payments.gateway.
     */
    public function name(): string;

    /**
     * Gateway yang membutuhkan notifikasi webhook dari luar.
     */
    public function supportsWebhook(): bool;

    /**
     * Buat tagihan untuk pembayaran yang belum lunas.
     * Mengembalikan data yang dibutuhkan UI: instruksi transfer, nomor VA, QRIS, URL checkout, jatuh tempo.
     *
     * @return array{virtual_account?: string|null, qris_payload?: string|null, checkout_url?: string|null, expires_at?: \DateTimeInterface|null, reference?: string|null, instructions?: string|null, payload?: array}
     */
    public function createCharge(Payment $payment): array;

    /**
     * Cek status terakhir ke gateway (dianggap lunas untuk metode cash yang sudah dikonfirmasi admin).
     *
     * @return array{status: string, reference?: string|null, payload?: array}
     */
    public function fetchStatus(Payment $payment): array;

    /**
     * Validasi permintaan webhook sebelum diproses.
     */
    public function validateWebhook(Request $request): bool;

    /**
     * Terjemahkan payload webhook ke status internal payments.status.
     *
     * @return array{status: string, reference?: string|null, payload?: array}
     */
    public function handleWebhook(Request $request): array;
}
