<?php

use App\Http\Middleware\SetLocale;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every page is answered in a language, so this runs on all of them
        // — including the sign-in screen, which nobody has chosen yet.
        $middleware->web(append: [
            SetLocale::class,
        ]);

        // Somebody already signed in who asks for the sign-in screen is
        // sent to the front door rather than straight to the dashboard:
        // the dashboard is the financial reports, and which screen is
        // this person's first one is the matrix's answer to give
        // (HomeController).
        $middleware->redirectUsersTo('/');
    })
    ->withSchedule(function (Schedule $schedule): void {
        // §13's daily backup. Needs one line in the server's cron:
        // `* * * * * php artisan schedule:run`.
        $schedule->command('backup:daily')->dailyAt(config('backups.at'))->withoutOverlapping();

        // The rent and the clients' packages, on their day (P14.10).
        $schedule->command('recurring:run')->dailyAt('06:00')->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
