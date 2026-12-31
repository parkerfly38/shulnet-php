<?php

namespace App\Providers;

use App\Database\SqlServer\Connection as SqlServerConnection;
use App\Database\SqlServer\Connector as SqlServerConnector;
use App\Database\SqlServer\DeleteRules;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\Event;
use App\Models\Meeting;
use App\Observers\EventObserver;
use App\Observers\MeetingObserver;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use App\Models\EmailSetting;
use App\Services\EmailDelivery\SkipBouncedAddresses;
use App\Services\SettingsService;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Sendgrid\Transport\SendgridTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind('db.connector.sqlsrv', SqlServerConnector::class);
        Connection::resolverFor('sqlsrv', fn (...$arguments) => new SqlServerConnection(...$arguments));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Force HTTPS globally if running behind your production domain proxy
        if (config('app.env') !== 'local' || request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }
        
        // Register model observers
        Event::observe(EventObserver::class);
        Meeting::observe(MeetingObserver::class);

        // SQL Server's cascade deletes are triggers, rewritten whenever migrations change the tables
        EventFacade::listen(function (MigrationsEnded $event) {
            $connection = app('db')->connection();
            if ($connection instanceof SqlServerConnection && ! ($event->options['pretend'] ?? false)) {
                (new DeleteRules($connection))->apply();
            }
        });

        // Audit log: sign-ins, failed sign-ins, sign-outs, lockouts and password resets
        EventFacade::subscribe(RecordAuthenticationEvents::class);

        // Laravel's built-in emails (password reset, etc.) sign off with config('app.name');
        // use the synagogue name from Settings instead. Runs per send, so queue workers see edits.
        // All mail (password resets, yahrzeit reminders, invoices...) uses the provider from
        // Admin → Email Settings, not only campaigns and the test button. Applied when mail is first
        // used, and again before each queued job so long-running workers pick up changes.
        $this->app->afterResolving('mail.manager', function (MailManager $manager) {
            // Laravel has no SendGrid driver of its own.
            $manager->extend('sendgrid', fn () => (new SendgridTransportFactory(null, HttpClient::create()))
                ->create(new Dsn('sendgrid+api', 'default', config('services.sendgrid.api_key'))));
            EmailSetting::applyIfConfigured();
        });
        EventFacade::listen(MessageSending::class, SkipBouncedAddresses::class);
        EventFacade::listen(JobProcessing::class, function () {
            if ($this->app->resolved('mail.manager') && EmailSetting::applyIfConfigured()) {
                $this->app['mail.manager']->forgetMailers();
            }
        });

        $appName = config('app.name');
        EventFacade::listen(function (NotificationSending $event) use ($appName) {
            if ($event->channel === 'mail') {
                config(['app.name' => $appName]); // so a cleared setting falls back to APP_NAME, not a previous value
                config(['app.name' => app(SettingsService::class)->organizationName()]);
            }
        });

        // Configure Scramble API documentation
        Scramble::extendOpenApi(function (OpenApi $openApi) {
            $openApi->secure(
                SecurityScheme::http('bearer', 'sanctum')
            );
        });
    }
}
