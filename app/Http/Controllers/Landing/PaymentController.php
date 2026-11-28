<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\XenditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class PaymentController extends Controller
{
    /**
     * Tujuan redirect Xendit saat pembayaran BERHASIL.
     * Tabel bookings baru diisi setelah status invoice terverifikasi lunas.
     */
    public function success(Request $request, XenditService $xendit): View
    {
        $invoiceId = $request->query('invoice_id')
            ?? $request->query('id')
            ?? $request->session()->get('pending_xendit_invoice_id');

        if ($invoiceId) {
            $existing = Payment::where('provider_invoice_id', $invoiceId)->with('booking.car')->first();
            if ($existing && $existing->booking) {
                $request->session()->forget('pending_xendit_invoice_id');

                return $this->renderSuccess($existing->booking, true, 'Lunas');
            }
        }

        if (!$invoiceId) {
            return $this->renderSuccess(null, false, 'Invoice tidak dikenali');
        }

        try {
            $invoice = $xendit->getInvoice((string) $invoiceId);
        } catch (Throwable $e) {
            Log::warning('Gagal mengambil status invoice Xendit pada payment-success', [
                'invoice_id' => $invoiceId,
                'error' => $e->getMessage(),
            ]);

            return $this->renderSuccess(null, false, 'Menunggu verifikasi pembayaran');
        }

        $statusObj = $invoice->getStatus();
        $status = strtoupper(
            is_object($statusObj) && method_exists($statusObj, 'getValue')
                ? (string) $statusObj->getValue()
                : (string) $statusObj
        );

        if (in_array($status, ['PAID', 'SETTLED'], true)) {
            $booking = $xendit->createBookingFromInvoice($invoice, (string) $invoiceId);
            $request->session()->forget('pending_xendit_invoice_id');

            return $booking
                ? $this->renderSuccess($booking, true, 'Lunas')
                : $this->renderSuccess(null, false, 'Data pemesanan tidak valid');
        }

        if ($status === 'EXPIRED') {
            $request->session()->forget('pending_xendit_invoice_id');

            return $this->renderSuccess(null, false, 'Kedaluwarsa');
        }

        return $this->renderSuccess(null, false, 'Sedang diproses');
    }

    /**
     * Tujuan redirect Xendit saat pembayaran GAGAL atau DIBATALKAN.
     * Tidak menulis apa pun ke tabel bookings.
     */
    public function failed(Request $request): View
    {
        $request->session()->forget('pending_xendit_invoice_id');

        return view('landing.payment-failed', [
            'title' => 'Pembayaran Belum Selesai',
            'activeNav' => 'orders',
            'booking' => null,
            'paid' => false,
            'statusLabel' => 'Pembayaran gagal atau dibatalkan',
        ]);
    }

    private function renderSuccess(?Booking $booking, bool $paid, string $statusLabel): View
    {
        if ($booking) {
            $booking->load('car');
        }

        return view('landing.payment-success', [
            'title' => $paid ? 'Pembayaran Berhasil' : $statusLabel,
            'activeNav' => 'orders',
            'booking' => $booking,
            'paid' => $paid,
            'statusLabel' => $statusLabel,
        ]);
    }
}
