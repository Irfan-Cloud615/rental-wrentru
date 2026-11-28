<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\XenditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class XenditWebhookController extends Controller
{
    /**
     * Terima callback webhook invoice dari Xendit.
     */
    public function handle(Request $request, XenditService $xendit): JsonResponse
    {
        if (!$xendit->verifyWebhookToken($request->header('x-callback-token'))) {
            return response()->json(['message' => 'Token webhook tidak valid.'], 401);
        }

        try {
            $payment = $xendit->handleWebhookPayload($request->all());
        } catch (Throwable $e) {
            Log::error('Gagal memproses webhook Xendit', [
                'payload' => $request->only(['id', 'external_id', 'status']),
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (!$payment) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        }

        return response()->json([
            'message' => 'Webhook berhasil diproses.',
            'payment_number' => $payment->number,
            'payment_status' => $payment->status,
            'booking_status' => $payment->booking?->status,
        ]);
    }
}

