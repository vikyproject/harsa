<?php

namespace App\Providers;

use App\Services\Activity\ActivityDescriber;
use App\Services\Activity\ActivityRecorder;
use App\Services\Activity\ModelActivity;
use Illuminate\Support\ServiceProvider;

class ActivityLogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ActivityRecorder::class);
        $this->app->singleton(ActivityDescriber::class);
        $this->app->singleton(ModelActivity::class);
    }

    public function boot(): void
    {
        $activity = $this->app->make(ModelActivity::class);

        foreach (config('activity.models', []) as $class) {
            $class::created(fn ($model) => $activity->handle('created', $model));
            $class::updated(fn ($model) => $activity->handle('updated', $model));
            $class::deleted(fn ($model) => $activity->handle('deleted', $model));

            if (method_exists($class, 'restored')) {
                $class::restored(fn ($model) => $activity->handle('restored', $model));
            }
        }
    }
}