<?php

namespace App\Providers;

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use App\Support\Auth\PasswordResetMail;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;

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
        // Local preview / tests on SQLite: provide the MySQL functions the queries use (no effect on MySQL)
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() !== 'sqlite') {
                return;
            }
            $pdo = $event->connection->getPdo();
            $functions = [
                'field' => function ($needle, ...$list) {
                    $i = array_search((string) $needle, array_map('strval', $list), true);

                    return $i === false ? 0 : $i + 1;
                },
                // MySQL returns NULL when any argument is NULL
                'least' => fn (...$args) => in_array(null, $args, true) ? null : min($args),
                'greatest' => fn (...$args) => in_array(null, $args, true) ? null : max($args),
            ];
            foreach ($functions as $name => $fn) {
                method_exists($pdo, 'createFunction') ? $pdo->createFunction($name, $fn) : $pdo->sqliteCreateFunction($name, $fn);
            }
        });

        // Admin panel: legacy administrator + editor (WP edit_others_posts)
        Gate::define('admin', fn (User $user) => $user->canModerate());

        // Error pages can render outside the web middleware (e.g. 404s from /storage/*),
        // where ShareErrorsFromSession never runs; give every view an empty bag by default.
        View::share('errors', new ViewErrorBag);

        // Security headers on every response (bootstrap/app.php is a shared file, so the
        // global middleware is pushed from here); password reset routes (routes/auth.php).
        $this->app->make(Kernel::class)->pushMiddleware(SecurityHeaders::class);
        $this->loadRoutesFrom(base_path('routes/auth.php'));
        PasswordResetMail::register();
    }
}
