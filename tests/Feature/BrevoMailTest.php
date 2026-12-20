<?php

namespace Tests\Feature;

use App\Mail\BrevoTransport;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\User;
use App\Notifications\ReservationStatusNotification;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BrevoMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'brevo',
            'services.brevo.key' => 'test-brevo-key',
            'mail.from.address' => 'busina.sender@example.com',
            'mail.from.name' => 'BUSina',
        ]);
    }

    public function test_mail_is_sent_through_the_brevo_api(): void
    {
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        Mail::html('<p>Hello rider</p>', fn ($m) => $m->to('rider@example.com', 'Rider One')->subject('Test trip'));

        Http::assertSent(fn (Request $request) => $request->url() === BrevoTransport::ENDPOINT
            && $request->hasHeader('api-key', 'test-brevo-key')
            && $request['sender'] === ['email' => 'busina.sender@example.com', 'name' => 'BUSina']
            && $request['to'] === [['email' => 'rider@example.com', 'name' => 'Rider One']]
            && $request['subject'] === 'Test trip'
            && str_contains($request['htmlContent'], 'Hello rider')
            && ! isset($request['textContent']));
    }

    public function test_plain_text_mail_uses_text_content(): void
    {
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        Mail::raw('Plain hello', fn ($m) => $m->to('rider@example.com')->subject('Plain'));

        Http::assertSent(fn (Request $request) => $request['textContent'] === 'Plain hello'
            && ! isset($request['htmlContent'])
            && $request['to'] === [['email' => 'rider@example.com']]);
    }

    public function test_a_brevo_error_is_reported_as_a_mail_failure(): void
    {
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['code' => 'unauthorized', 'message' => 'Key not found'], 401)]);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Key not found');

        Mail::raw('Hi', fn ($m) => $m->to('rider@example.com')->subject('Hi'));
    }

    public function test_booking_emails_go_through_brevo(): void
    {
        Http::fake([BrevoTransport::ENDPOINT => Http::response(['messageId' => '<abc@brevo>'], 201)]);

        $customer = User::factory()->customer()->create(['email' => 'juan@example.com']);
        $reservation = app(ReservationService::class)->create(
            $customer,
            Schedule::factory()->create(),
            [['seat_number' => 4, 'passenger_name' => 'Juan Dela Cruz']],
            'Juan Dela Cruz',
            '09171234567',
        );

        $customer->notify(new ReservationStatusNotification($reservation, 'submitted'));

        Http::assertSent(fn (Request $request) => $request['to'][0]['email'] === 'juan@example.com'
            && str_contains($request['subject'], $reservation->booking_code)
            && str_contains($request['htmlContent'], 'Seat 4: Juan Dela Cruz'));
        $this->assertInstanceOf(Reservation::class, $reservation);
    }

    public function test_a_missing_api_key_fails_clearly(): void
    {
        config(['services.brevo.key' => null]);
        Mail::forgetMailers();

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('BREVO_API_KEY is not set');

        Mail::raw('Hi', fn ($m) => $m->to('rider@example.com')->subject('Hi'));
    }
}
