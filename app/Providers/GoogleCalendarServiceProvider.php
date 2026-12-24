<?php

namespace App\Providers;

use App\Services\GoogleCalendar\AttendeeResolver;
use App\Services\GoogleCalendar\GoogleApiCalendarGateway;
use App\Services\GoogleCalendar\FeedTokenService;
use App\Services\GoogleCalendar\SessionPayloadBuilder;
use App\Services\GoogleCalendar\TimetableSyncService;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleClientFactory;
use App\Services\GoogleCalendar\GoogleEventMapper;
use App\Services\GoogleCalendar\IcsCalendarWriter;
use App\Services\GoogleCalendar\OAuthTokenStore;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\ServiceProvider;

class GoogleCalendarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OAuthTokenStore::class, fn ($app) => new OAuthTokenStore(
            (string) config('gcal.oauth.token_path'),
            $app->make(Encrypter::class)
        ));

        $this->app->singleton(GoogleClientFactory::class, fn ($app) => new GoogleClientFactory(
            (array) config('gcal'),
            $app->make(OAuthTokenStore::class)
        ));

        $this->app->bind(GoogleEventMapper::class, fn () => new GoogleEventMapper(
            (string) config('gcal.timezone', 'Asia/Kolkata'),
            \App\Services\GoogleCalendar\RecipientAllowlist::addresses()
        ));

        $this->app->bind(AttendeeResolver::class, fn () => new AttendeeResolver(
            (bool) config('gcal.invite_students', false)
        ));

        $this->app->bind(SessionPayloadBuilder::class, fn ($app) => new SessionPayloadBuilder(
            $app->make(AttendeeResolver::class),
            (string) config('gcal.timezone', 'Asia/Kolkata'),
            (array) config('gcal.pilot_course_ids', []),
            (bool) config('gcal.skip_inactive', false)
        ));

        $this->app->bind(TimetableSyncService::class, fn ($app) => new TimetableSyncService(
            $app->make(SessionPayloadBuilder::class),
            $app->make(GoogleCalendarGateway::class),
            (string) config('gcal.calendar_id', 'primary'),
            (bool) config('gcal.enabled', false)
        ));

        $this->app->singleton(FeedTokenService::class, fn ($app) => new FeedTokenService(
            $app->make(Encrypter::class),
            (string) config('app.key')
        ));

        $this->app->bind(IcsCalendarWriter::class, fn () => new IcsCalendarWriter(
            (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'sargam.local')
        ));

        $this->app->bind(GoogleCalendarGateway::class, fn ($app) => new GoogleApiCalendarGateway(
            $app->make(GoogleClientFactory::class),
            $app->make(GoogleEventMapper::class),
            (string) config('gcal.calendar_id', 'primary'),
            (string) config('gcal.send_updates', 'all')
        ));
    }
}
