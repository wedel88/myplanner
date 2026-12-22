<?php

namespace App\Providers;

use App\Models\Task;
use App\Observers\TaskObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Registriert Modell-Observer und sicherheitsrelevante Anfragelimits.
     */
    public function boot(): void
    {
        Task::observe(TaskObserver::class);

        // Anmeldeversuche sowohl pro IP-Adresse als auch
        // pro Kombination aus Benutzerkonto und IP-Adresse begrenzen.
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');

            $email = is_string($email)
                ? strtolower(trim($email))
                : '';

            return [
                Limit::perMinute(30)
                    ->by('login-ip:'.$request->ip()),

                Limit::perMinute(5)
                    ->by('login-account:'.hash(
                        'sha256',
                        $email.'|'.$request->ip()
                    )),
            ];
        });

        // Automatisierte Massenerstellung von Benutzerkonten erschweren.
        RateLimiter::for('register', function (Request $request) {
            return Limit::perMinute(5)
                ->by('register-ip:'.$request->ip());
        });

        // Häufige Änderungen sensibler Profildaten begrenzen.
        RateLimiter::for('profile-update', function (Request $request) {
            return Limit::perMinute(10)
                ->by('profile-user:'.$request->user()->id);
        });
    }
}
