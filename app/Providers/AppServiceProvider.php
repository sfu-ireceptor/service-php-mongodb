<?php

namespace App\Providers;

use App\Database\MongoConnection;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // replace laravel-mongodb's connection with one that keeps _id in results
        $this->app['db']->extend('mongodb', function ($config, $name) {
            $config['name'] = $name;

            return new MongoConnection($config);
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }
}
