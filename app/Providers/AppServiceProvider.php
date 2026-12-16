<?php

namespace App\Providers;

use App\Models\Category;
use Aws\CommandInterface;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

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
        $this->configureDefaults();
        Storage::extend('private-bucket', function ($app, array $config): AwsS3V3Adapter {
            $diskName = $config['disk'] ?: config('filesystems.default');
            $diskConfig = config('filesystems.disks.'.$diskName);
            if (! is_array($diskConfig) || ($diskConfig['driver'] ?? null) !== 's3') {
                throw new RuntimeException('Il disco privato deve usare S3.');
            }

            $disk = Storage::build(array_replace($diskConfig, ['throw' => true, 'stream_reads' => true]));
            if (! $disk instanceof AwsS3V3Adapter) {
                throw new RuntimeException('Impossibile configurare il disco privato.');
            }

            $disk->getClient()->getHandlerList()->appendInit(
                static fn (callable $handler): callable => static function (CommandInterface $command, ?RequestInterface $request = null) use ($handler) {
                    if (isset($command['ACL'])) {
                        if ($command['ACL'] !== 'private') {
                            throw new RuntimeException('Il disco deve rimanere privato.');
                        }
                        unset($command['ACL']);
                    }

                    return $handler($command, $request);
                },
                'private-bucket-uploads',
            );

            return $disk;
        });
        View::composer('components.site-header', function ($view): void {
            $view->with('navigationCategories', Category::orderBy('position')->orderBy('id')->get());
        });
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
