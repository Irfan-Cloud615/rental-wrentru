<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use App\Services\XenditService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;
use Xendit\Configuration;
use Xendit\Invoice\InvoiceApi;

class XenditServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_invoice_sends_basic_auth_header_and_valid_payload(): void
    {
        $secretKey = 'xnd_development_unit_test_secret_key';
        $history = [];

        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'inv_mock_001',
                'external_id' => 'PAY-TEST0001',
                'user_id' => 'usr_123',
                'status' => 'PENDING',
                'merchant_name' => 'WrentRU',
                'amount' => 500000,
                'payer_email' => 'penyewa@example.com',
                'description' => 'Sewa Toyota Avanza',
                'expiry_date' => now()->addDay()->toIso8601String(),
                'invoice_url' => 'https://checkout.xendit.co/web/inv_mock_001',
                'should_exclude_credit_card' => false,
                'should_send_email' => false,
                'created' => now()->toIso8601String(),
                'updated' => now()->toIso8601String(),
                'currency' => 'IDR',
            ])),
        ]);

        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack]);
        $config = (new Configuration())->setApiKey($secretKey);
        $invoiceApi = new InvoiceApi($client, $config);

        $service = (new XenditService())->setInvoiceApi($invoiceApi);

        $user = User::factory()->create(['email' => 'penyewa@example.com', 'name' => 'Budi']);
        $car = Car::factory()->create(['name' => 'Toyota Avanza', 'price_per_day' => 250000]);
        $booking = Booking::factory()->create([
            'user_id' => $user->id,
            'car_id' => $car->id,
            'booking_code' => 'BK-UNIT01',
            'start_time' => now()->addDay(),
            'end_time' => now()->addDays(3),
            'total_price' => 500000,
        ]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'number' => 'PAY-TEST0001',
            'amount' => 500000,
            'status' => 'pending',
            'proof_image_path' => null,
        ]);

        $result = $service->createInvoice($booking, $payment);

        $this->assertSame('inv_mock_001', $result['id']);
        $this->assertSame('https://checkout.xendit.co/web/inv_mock_001', $result['invoice_url']);
        $this->assertSame('PENDING', $result['status']);
        $this->assertSame('inv_mock_001', $payment->fresh()->provider_invoice_id);

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.xendit.co/v2/invoices/', (string) $request->getUri());
        $this->assertSame('Basic ' . base64_encode($secretKey . ':'), $request->getHeaderLine('Authorization'));

        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('PAY-TEST0001', $body['external_id']);
        $this->assertEquals(500000, $body['amount']);
        $this->assertSame('IDR', $body['currency']);
    }

    public function test_get_invoice_sends_basic_auth_header_and_parses_status(): void
    {
        $secretKey = 'xnd_development_unit_test_secret_key';
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'inv_mock_002',
                'external_id' => 'PEND-123',
                'user_id' => 'usr_123',
                'status' => 'PAID',
                'merchant_name' => 'WrentRU',
                'amount' => 500000,
                'payer_email' => 'penyewa@example.com',
                'description' => 'Sewa Mobil',
                'expiry_date' => now()->addDay()->toIso8601String(),
                'invoice_url' => 'https://checkout.xendit.co/web/inv_mock_002',
                'should_exclude_credit_card' => false,
                'should_send_email' => false,
                'created' => now()->toIso8601String(),
                'updated' => now()->toIso8601String(),
                'currency' => 'IDR',
            ])),
        ]);

        $client = new Client(['handler' => HandlerStack::create($mock)]);
        $config = (new Configuration())->setApiKey($secretKey);
        $service = (new XenditService())->setInvoiceApi(new InvoiceApi($client, $config));

        $invoice = $service->getInvoice('inv_mock_002');

        $this->assertSame('inv_mock_002', $invoice->getId());
        $this->assertSame('PAID', (string) $invoice->getStatus());
        $this->assertSame('https://checkout.xendit.co/web/inv_mock_002', $invoice->getInvoiceUrl());
    }

    public function test_create_invoice_rejects_empty_or_placeholder_secret_key(): void
    {
        config(['services.xendit.secret' => 'secret']);

        $booking = Booking::factory()->create();
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'proof_image_path' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('XENDIT_SECRET_KEY');

        (new XenditService())->createInvoice($booking, $payment);
    }

    public function test_create_invoice_rejects_public_key_or_invalid_prefix(): void
    {
        config(['services.xendit.secret' => 'xnd_public_development_12345']);

        $booking = Booking::factory()->create();
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'proof_image_path' => null,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Public Key');

        (new XenditService())->createInvoice($booking, $payment);
    }

    public function test_container_resolved_xendit_service_uses_configured_secret_key(): void
    {
        config(['services.xendit.secret' => 'xnd_development_container_resolved_key']);

        $service = $this->app->make(XenditService::class);

        $this->assertSame('xnd_development_container_resolved_key', $service->secretKey());
    }
}
