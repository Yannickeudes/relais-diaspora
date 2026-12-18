<?php

namespace App\Providers;

use App\Events\MessagePosted;
use App\Events\MissionStepDeclared;
use App\Events\PaymentStatusChanged;
use App\Listeners\SendMissionPush;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Domain\Payment\PspClient::class, fn () => \App\Domain\Payment\PspClient::fromConfig());
        $this->app->singleton(\App\Domain\Calls\LiveKitTokenService::class, fn () => \App\Domain\Calls\LiveKitTokenService::fromConfig());
        $this->app->singleton(\App\Domain\Moderation\ContactDetector::class);
        $this->app->singleton(\App\Domain\Moderation\ContactGuard::class);
        $this->app->singleton(\App\Domain\Identity\OtpService::class);
    }

    public function boot(): void
    {
        // F15 — Web Push : les événements métier alimentent les notifications.
        Event::listen(
            [MessagePosted::class, MissionStepDeclared::class, PaymentStatusChanged::class],
            SendMissionPush::class,
        );
    }
}
