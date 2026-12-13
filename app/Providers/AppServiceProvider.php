<?php

namespace App\Providers;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Load helpers manually to avoid requiring composer dump-autoload on hosting
        if (file_exists(app_path('Helpers/WorkflowHelper.php'))) {
            require_once app_path('Helpers/WorkflowHelper.php');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! app()->runningInConsole() && request()->is('broadcasting/*') && app()->bound('debugbar')) {
            app('debugbar')->disable();
        }

        // Register Google Drive Storage Driver
        Storage::extend('google', function ($app, $config) {
            $client = new \Google_Client;

            $credentialsPath = storage_path('app/google-drive-credentials.json');
            if (file_exists($credentialsPath)) {
                // Gunakan file path langsung - paling kompatibel untuk shared hosting
                $client->setAuthConfig($credentialsPath);
                $client->setScopes([\Google_Service_Drive::DRIVE]);
                $client->setSubject(null);
            }

            $service = new \Google_Service_Drive($client);

            $adapter = new GoogleDriveAdapter($service, $config['folder'] ?? '/', ['useHasDir' => true]);

            return new FilesystemAdapter(
                new Filesystem($adapter, $config),
                $adapter,
                $config
            );
        });

        // Implicitly grant "Super Admin" role all permissions
        // This works in the app by using gate-related functions like auth()->user->can() and @can()
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });

        // Paksa HTTPS jika diakses melalui proxy Ngrok atau protokol HTTPS
        if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
            URL::forceScheme('https');
        } elseif (app()->environment('production') || str_contains(request()->getHost(), 'ngrok')) {
            URL::forceScheme('https');
        }

        // Inject Integration Settings from DB to Config
        try {
            if (! app()->runningInConsole()) {
                $settings = Cache::remember('app_integration_settings', 3600, function () {
                    return Setting::whereIn('key', [
                        'pusher_app_id',
                        'pusher_key',
                        'pusher_secret',
                        'pusher_cluster',
                        'beams_instance_id',
                        'beams_secret_key',
                    ])->pluck('value', 'key')->toArray();
                });

                if (! empty($settings['pusher_app_id']) && ! empty($settings['pusher_key']) && ! empty($settings['pusher_secret']) && ! app()->runningUnitTests()) {
                    Config::set('broadcasting.default', 'pusher');
                }

                if (! empty($settings['pusher_app_id'])) {
                    Config::set('broadcasting.connections.pusher.app_id', $settings['pusher_app_id']);
                }
                if (! empty($settings['pusher_key'])) {
                    Config::set('broadcasting.connections.pusher.key', $settings['pusher_key']);
                }
                if (! empty($settings['pusher_secret'])) {
                    Config::set('broadcasting.connections.pusher.secret', $settings['pusher_secret']);
                }
                if (! empty($settings['pusher_cluster'])) {
                    Config::set('broadcasting.connections.pusher.options.cluster', $settings['pusher_cluster']);
                    Config::set('broadcasting.connections.pusher.options.host', 'api-'.$settings['pusher_cluster'].'.pusher.com');
                }

                if (! empty($settings['beams_instance_id'])) {
                    Config::set('beams.instance_id', $settings['beams_instance_id']);
                }
                if (! empty($settings['beams_secret_key'])) {
                    Config::set('beams.secret_key', $settings['beams_secret_key']);
                }
            }
        } catch (\Exception $e) {
            // Abaikan error (misal saat DB belum di-migrate)
        }

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
