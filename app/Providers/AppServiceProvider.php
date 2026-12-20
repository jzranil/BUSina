<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use App\Models\Reservation;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // When APP_URL is https://, every link, form and asset uses https:// too.
        // Keep APP_URL on http:// until the host's SSL certificate is active.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceHttps();
        }

        // MAIL_MAILER=brevo sends through Brevo's HTTPS API instead of SMTP
        Mail::extend('brevo', fn () => new BrevoTransport(config('services.brevo.key')));

        // Password rule used everywhere (sign-up, reset, profile, admin): at least 8 characters with a number
        Password::defaults(fn () => Password::min(8)->numbers());

        // BUSina wording for the sign-up verification and password reset emails
        VerifyEmail::toMailUsing(fn (object $user, string $url) => (new MailMessage)
            ->subject('Verify your BUSina email address')
            ->greeting("Hi {$user->name},")
            ->line('Thanks for signing up for BUSina! Please confirm this is your email address so you can start booking bus trips.')
            ->action('Verify email address', $url)
            ->line('This link expires in '.config('auth.verification.expire', 60).' minutes. If you did not create a BUSina account, you can ignore this email.')
            ->salutation('Thank you for riding with BUSina!'));

        ResetPassword::toMailUsing(fn (object $user, string $token) => (new MailMessage)
            ->subject('Reset your BUSina password')
            ->greeting("Hi {$user->name},")
            ->line('We received a request to reset the password for your BUSina account.')
            ->action('Choose a new password', url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)))
            ->line('This link expires in '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutes. If you did not ask for this, no changes were made and you can ignore this email.')
            ->salutation('Thank you for riding with BUSina!'));

        // Pending-approval count for the "Reservations" badge in the staff sidebar
        View::composer('layouts.portal', function ($view) {
            $view->with('pendingCount', Reservation::where('status', 'pending')->count());
        });
    }
}
