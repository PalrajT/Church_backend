<?php

namespace App\Providers;

use App\Events\Child\ChildStatusChanged;
use App\Events\Receipt\ReceiptIssued;
use App\Listeners\Audit\LogSentEmail;
use App\Listeners\Child\SendStatusChangedNotification;
use App\Listeners\Payment\SendReceiptEmailNotification;
use App\Models\Child\Child;
use App\Models\Child\Receipt;
use App\Models\Settings\EmailTemplate;
use App\Observers\ChildObserver;
use App\Observers\EmailTemplateObserver;
use App\Observers\ReceiptObserver;
use App\Helpers\Payment\PaymentGatewayInterface;
use App\Helpers\Payment\PaymentGatewayManager;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentGatewayManager::class, function ($app) {
            return new PaymentGatewayManager($app);
        });

        $this->app->bind(PaymentGatewayInterface::class, function ($app) {
            return $app->make(PaymentGatewayManager::class)->driver();
        });

        // Legacy aliases for backward compatibility
        $aliases = [
            'App\Services\Payment\PaymentGatewayManager' => \App\Helpers\Payment\PaymentGatewayManager::class,
            'App\Services\Payment\PaymentGatewayInterface' => \App\Helpers\Payment\PaymentGatewayInterface::class,
            'App\Services\Payment\PaymentIntentService' => \App\Helpers\Payment\PaymentIntentService::class,
            'App\Services\Payment\PaymentFinalizationService' => \App\Helpers\Payment\PaymentFinalizationService::class,
            'App\Services\Payment\PaymentLinkService' => \App\Helpers\Payment\PaymentLinkService::class,
            'App\Services\Payment\PaymentErrorService' => \App\Helpers\Payment\PaymentErrorService::class,
            'App\Services\Payment\StripeGatewayAdapter' => \App\Helpers\Payment\StripeGatewayAdapter::class,
            'App\Services\Payment\AibGatewayAdapter' => \App\Helpers\Payment\AibGatewayAdapter::class,
            'App\Services\Payment\PaymentResult' => \App\Helpers\Payment\PaymentResult::class,
            'App\Services\Payment\FinalizationResult' => \App\Helpers\Payment\FinalizationResult::class,
            'App\Services\Email\EmailService' => \App\Helpers\EmailHelper::class,
            'App\Services\Settings\ChurchDatabaseManager' => \App\Helpers\ChurchDatabaseManager::class,
            'App\Services\Settings\ChurchDatabaseProvisioner' => \App\Helpers\ChurchDatabaseProvisioner::class,
            'App\Services\Child\ChildService' => \App\Models\Child\Child::class,
            'App\Services\Registration\BaptismService' => \App\Models\Child\Child::class,
            'App\Services\Registration\SubmittedListService' => \App\Models\Child\Tray\SubmittedList::class,
            'App\Services\Child\ChildReportService' => \App\Models\Child\ChildReport::class,
            'App\Services\Child\ChildPaymentListService' => \App\Models\Child\ChildPaymentList::class,
            'App\Services\Child\ReceiptService' => \App\Models\Child\Receipt::class,
            'App\Services\Child\TeacherTrayService' => \App\Models\Child\Tray\TeacherTray::class,
            'App\Services\ExternalForm\EnrolmentFormService' => \App\Models\ExternalForm\EnrolmentForm::class,
            'App\Services\Child\AttachmentService' => \App\Models\Child\Attachment::class,
            'App\Services\Child\NoteService' => \App\Models\Child\Note::class,
            'App\Services\Child\EmailLogService' => \App\Models\Child\EmailLog::class,
            'App\Services\EmailLogService' => \App\Models\Child\EmailLog::class,
            'App\Services\Audit\AuditService' => \App\Models\System\Audit::class,
            'App\Services\Auth\UserService' => \App\Models\User\User::class,
        ];

        foreach ($aliases as $alias => $original) {
            if (! class_exists($alias, false) && ! interface_exists($alias, false)) {
                class_alias($original, $alias);
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Cache duration for formData responses (5 minutes)
        if (! defined('FORMDATA_CACHE_TTL')) {
            define('FORMDATA_CACHE_TTL', 300);
        }

        // Rate limiters
        RateLimiter::for('payment', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('payment-resolve', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(200)->by($request->ip());
        });

        RateLimiter::for('verify-email', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('webhook', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('refresh-token', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->id ?? $request->ip());
        });

        RateLimiter::for('password-change', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?? $request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?? $request->ip());
        });

        // Register model observers
        Child::observe(ChildObserver::class);
        Receipt::observe(ReceiptObserver::class);
        EmailTemplate::observe(EmailTemplateObserver::class);

        // Log every outbound email automatically
        Event::listen(MessageSent::class, LogSentEmail::class);

        // Email dispatch listeners based on template conditions
        Event::listen(ChildStatusChanged::class, SendStatusChangedNotification::class);
        Event::listen(ReceiptIssued::class, SendReceiptEmailNotification::class);

        // Serve OpenAPI docs UI at /api/docs and JSON spec at /api/docs.json
        // Deduplicate /api/v1/* aliases (identical handlers to /api/*) so generation stays fast and under 128M.
        Scramble::configure()
            ->routes(fn (RoutingRoute $route) => Str::startsWith($route->uri, 'api/') && ! Str::startsWith($route->uri, 'api/v1/'))
            ->expose(ui: 'api/docs', document: 'api/docs.json')
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer', 'JWT'));
            });
    }
}
