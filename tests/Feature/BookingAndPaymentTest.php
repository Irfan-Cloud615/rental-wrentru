<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use App\Services\XenditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;
use Xendit\Invoice\Invoice;
use Xendit\Invoice\InvoiceStatus;

class BookingAndPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_page_is_accessible_and_displays_active_cars(): void
    {
        $activeCar = Car::factory()->create(['name' => 'Toyota Avanza Veloz', 'status' => 'active']);
        $maintenanceCar = Car::factory()->maintenance()->create(['name' => 'Mobil Perawatan']);

        $response = $this->get(route('landing.booking', ['car' => $activeCar->id]));

        $response->assertOk();
        $response->assertSee('Toyota Avanza Veloz');
        $response->assertDontSee('Mobil Perawatan');
    }

    public function test_authenticated_user_can_create_booking_and_redirect_to_xendit_invoice(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $car = Car::factory()->create(['price_per_day' => 500000, 'status' => 'active']);

        $mockXendit = Mockery::mock(XenditService::class);
        $mockXendit->shouldReceive('createPendingInvoice')
            ->once()
            ->withArgs(function (array $payload) use ($user, $car) {
                return (float) $payload['amount'] === 1000000.0
                    && $payload['metadata']['user_id'] === (string) $user->id
                    && $payload['metadata']['car_id'] === (string) $car->id
                    && (float) $payload['metadata']['total_price'] === 1000000.0;
            })
            ->andReturn([
                'id' => 'inv_test_12345',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_test_12345',
                'status' => 'PENDING',
            ]);
        $this->app->instance(XenditService::class, $mockXendit);

        $pickupDate = now()->addDays(2)->format('Y-m-d');
        $dropoffDate = now()->addDays(4)->format('Y-m-d');

        $response = $this->actingAs($user)->post(route('landing.booking.store'), [
            'car_id' => $car->id,
            'pickup_location' => 'Bandara Soekarno-Hatta',
            'dropoff_location' => 'Stasiun Gambir',
            'pickup_date' => $pickupDate,
            'pickup_time' => '09:00',
            'dropoff_date' => $dropoffDate,
            'dropoff_time' => '09:00',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10',
            'customer_note' => 'Tolong disiapkan bersih',
        ]);

        $response->assertRedirect('https://checkout.xendit.co/web/inv_test_12345');
        $response->assertSessionHas('pending_xendit_invoice_id', 'inv_test_12345');

        // Booking belum ditulis sebelum pembayaran lunas
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('customer_identities', [
            'user_id' => $user->id,
            'phone' => '081234567890',
        ]);
    }

    public function test_overlapping_booking_for_same_car_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $car = Car::factory()->create(['price_per_day' => 400000, 'status' => 'active']);

        Booking::factory()->confirmed()->create([
            'car_id' => $car->id,
            'start_time' => now()->addDays(3)->setTime(9, 0),
            'end_time' => now()->addDays(5)->setTime(9, 0),
        ]);

        $response = $this->actingAs($user)->post(route('landing.booking.store'), [
            'car_id' => $car->id,
            'pickup_location' => 'Jakarta',
            'dropoff_location' => 'Jakarta',
            'pickup_date' => now()->addDays(4)->format('Y-m-d'),
            'pickup_time' => '10:00',
            'dropoff_date' => now()->addDays(6)->format('Y-m-d'),
            'dropoff_time' => '10:00',
            'phone' => '081234567890',
        ]);

        $response->assertSessionHasErrors('car_id');
    }

    public function test_xendit_webhook_validates_token_and_marks_booking_confirmed_on_paid(): void
    {
        config(['services.xendit.webhook_secret' => 'test-webhook-secret']);

        $booking = Booking::factory()->create([
            'status' => 'pending_payment',
            'total_price' => 700000,
        ]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'provider_invoice_id' => 'inv_paid_999',
            'amount' => 700000,
            'status' => 'pending',
            'proof_image_path' => null,
        ]);

        // Token tidak valid harus ditolak 401
        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_paid_999',
            'external_id' => $payment->number,
            'status' => 'PAID',
            'amount' => 700000,
        ], ['x-callback-token' => 'wrong-token'])->assertStatus(401);

        // Token valid harus memproses PAID dan mengonfirmasi pesanan
        $response = $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_paid_999',
            'external_id' => $payment->number,
            'status' => 'PAID',
            'amount' => 700000,
        ], ['x-callback-token' => 'test-webhook-secret']);

        $response->assertOk()
            ->assertJson([
                'payment_status' => 'completed',
                'booking_status' => 'confirmed',
            ]);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_xendit_webhook_marks_booking_cancelled_on_expired(): void
    {
        config(['services.xendit.webhook_secret' => 'test-webhook-secret']);

        $booking = Booking::factory()->create([
            'status' => 'pending_payment',
            'total_price' => 500000,
        ]);
        $payment = Payment::factory()->create([
            'booking_id' => $booking->id,
            'provider_invoice_id' => 'inv_expired_888',
            'amount' => 500000,
            'status' => 'pending',
            'proof_image_path' => null,
        ]);

        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_expired_888',
            'external_id' => $payment->number,
            'status' => 'EXPIRED',
            'amount' => 500000,
        ], ['x-callback-token' => 'test-webhook-secret'])->assertOk();

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'expired',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_payment_success_redirect_creates_booking_and_payment_from_invoice_metadata(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $car = Car::factory()->create(['price_per_day' => 300000, 'status' => 'active']);

        $start = now()->addDays(2)->setTime(9, 0);
        $end = now()->addDays(4)->setTime(9, 0);

        $fakeInvoice = (new Invoice())
            ->setId('inv_sync_777')
            ->setAmount(600000)
            ->setStatus(new InvoiceStatus(InvoiceStatus::PAID))
            ->setMetadata((object) [
                'user_id' => (string) $user->id,
                'car_id' => (string) $car->id,
                'pickup_location' => 'Bandara',
                'dropoff_location' => 'Stasiun',
                'start_time' => $start->toIso8601String(),
                'end_time' => $end->toIso8601String(),
                'total_price' => '600000',
                'customer_note' => 'Catatan test',
            ]);

        $mockXendit = Mockery::mock(XenditService::class)->makePartial();
        $mockXendit->shouldReceive('getInvoice')
            ->once()
            ->with('inv_sync_777')
            ->andReturn($fakeInvoice);
        $this->app->instance(XenditService::class, $mockXendit);

        $response = $this->actingAs($user)
            ->withSession(['pending_xendit_invoice_id' => 'inv_sync_777'])
            ->get(route('payment.success'));

        $response->assertOk();
        $this->assertDatabaseHas('bookings', [
            'user_id' => $user->id,
            'car_id' => $car->id,
            'status' => 'confirmed',
            'total_price' => 600000,
        ]);
        $this->assertDatabaseHas('payments', [
            'provider_invoice_id' => 'inv_sync_777',
            'amount' => 600000,
            'status' => 'completed',
        ]);
    }

    public function test_user_can_cancel_own_pending_booking_and_cannot_access_others_booking(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $booking = Booking::factory()->create([
            'user_id' => $owner->id,
            'status' => 'pending_payment',
        ]);

        $this->actingAs($other)
            ->get(route('landing.booking.show', $booking))
            ->assertStatus(403);

        $this->actingAs($owner)
            ->post(route('landing.booking.cancel', $booking))
            ->assertRedirect(route('landing.booking.show', $booking));

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_payment_success_and_failed_pages_are_accessible_directly(): void
    {
        $this->get(route('payment.success'))
            ->assertOk()
            ->assertSee('Pembayaran Berhasil');

        $this->get(route('payment.failed'))
            ->assertOk()
            ->assertSee('Pembayaran Belum Selesai');
    }

    public function test_pesanan_saya_requires_login_and_shows_only_own_bookings(): void
    {
        $this->get(route('pesanan-saya.index'))
            ->assertRedirect(route('login'));

        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $ownPending = Booking::factory()->create([
            'user_id' => $owner->id,
            'booking_code' => 'BK-OWN-001',
            'status' => 'pending_payment',
        ]);
        $ownConfirmed = Booking::factory()->confirmed()->create([
            'user_id' => $owner->id,
            'booking_code' => 'BK-OWN-002',
        ]);
        $otherBooking = Booking::factory()->create([
            'user_id' => $other->id,
            'booking_code' => 'BK-OTHER-999',
        ]);

        $this->actingAs($owner)
            ->get(route('pesanan-saya.index'))
            ->assertOk()
            ->assertSee($ownPending->booking_code)
            ->assertSee($ownConfirmed->booking_code)
            ->assertDontSee($otherBooking->booking_code);

        $this->actingAs($owner)
            ->get(route('pesanan-saya.index', ['status' => 'confirmed']))
            ->assertOk()
            ->assertSee($ownConfirmed->booking_code)
            ->assertDontSee($ownPending->booking_code);
    }

    public function test_riwayat_requires_login_and_shows_only_own_finished_bookings(): void
    {
        $this->get(route('riwayat.index'))
            ->assertRedirect(route('login'));

        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);

        $ownCompleted = Booking::factory()->completed()->create([
            'user_id' => $owner->id,
            'booking_code' => 'BK-HIST-001',
        ]);
        $ownCancelled = Booking::factory()->cancelled()->create([
            'user_id' => $owner->id,
            'booking_code' => 'BK-HIST-002',
        ]);
        $ownPending = Booking::factory()->create([
            'user_id' => $owner->id,
            'booking_code' => 'BK-ACTIVE-003',
            'status' => 'pending_payment',
        ]);
        $otherCompleted = Booking::factory()->completed()->create([
            'user_id' => $other->id,
            'booking_code' => 'BK-OTHER-888',
        ]);

        $this->actingAs($owner)
            ->get(route('riwayat.index'))
            ->assertOk()
            ->assertSee($ownCompleted->booking_code)
            ->assertSee($ownCancelled->booking_code)
            ->assertDontSee($ownPending->booking_code)
            ->assertDontSee($otherCompleted->booking_code);

        $this->actingAs($owner)
            ->get(route('riwayat.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee($ownCompleted->booking_code)
            ->assertDontSee($ownCancelled->booking_code);
    }

    public function test_login_redirects_according_to_user_role(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('landing.index'));

        $this->post(route('logout'))->assertRedirect(route('landing.index'));

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.home'));
    }
}

