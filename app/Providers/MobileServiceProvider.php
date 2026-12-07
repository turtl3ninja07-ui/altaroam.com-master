<?php

namespace App\Providers;

use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\SnapshotGenerator;
use App\Models\Action;
use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteCollection;
use App\Models\TrailReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Mobile API wiring: snapshot regeneration on content changes, raw request input, token revocation. */
class MobileServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningUnitTests()) {
            config(['mobile.auto_snapshot' => false]);
        }

        // The legacy API received request values untouched (WP sanitized per field)
        $isMobile = fn (Request $request) => $request->is('wp-json/altaroam-mobile/*');
        TrimStrings::skipWhen($isMobile);
        ConvertEmptyStringsToNull::skipWhen($isMobile);

        // Same triggers as the legacy save_post / transition_post_status hooks
        $regenerate = fn () => SnapshotGenerator::queue();
        foreach ([Route::class, Refuge::class, Guide::class, GuideSection::class, Action::class, Organization::class] as $model) {
            $model::saved($regenerate);
            $model::deleted($regenerate);
            if (method_exists($model, 'restored')) {
                $model::restored($regenerate);
            }
        }

        // Field intelligence: only when something enters or leaves the published state
        $published = [TrailReport::class => 'moderation_status', WaterReport::class => 'moderation_status', WaterPoint::class => 'status', RouteCollection::class => 'status'];
        foreach ($published as $model => $column) {
            $model::saved(function (Model $record) use ($column) {
                if (in_array('published', [$record->getAttribute($column), $record->getPrevious()[$column] ?? null], true)) {
                    SnapshotGenerator::queue();
                }
            });
            $model::deleted(function (Model $record) use ($column) {
                if ($record->getAttribute($column) === 'published') {
                    SnapshotGenerator::queue();
                }
            });
        }

        // Anything unexpected under the namespace still answers in the WP_Error shape (the PWA shows body.message)
        $this->callAfterResolving(ExceptionHandler::class, function ($handler) use ($isMobile) {
            if (! method_exists($handler, 'renderable')) {
                return;
            }
            $handler->renderable(function (Throwable $e, Request $request) use ($isMobile) {
                if ($e instanceof MobileError || ! $isMobile($request)) {
                    return null;
                }
                $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

                return match (true) {
                    $status === 404 || $status === 405 => MobileError::noRoute()->render(),
                    $status === 500 => (new MobileError('internal_server_error', 'There has been a critical error on this website.', 500))->render(),
                    default => (new MobileError('rest_error', $e->getMessage() ?: 'Request failed.', $status))->render(),
                };
            });
        });

        // after_password_reset revoked every mobile token of the user
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => MobileAuth::revokeAll((int) $event->user->getAuthIdentifier()));
    }
}
