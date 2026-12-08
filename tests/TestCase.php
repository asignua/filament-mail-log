<?php

declare(strict_types=1);

namespace Asignua\FilamentMailLog\Tests;

use Asignua\FilamentMailLog\MailLogServiceProvider;
use Asignua\FilamentMailLog\Support\TrackingSchema;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Carbon\CarbonImmutable;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Workbench\App\Models\User;
use Workbench\App\Providers\AdminPanelProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        parent::tearDown();

        Date::useDefault();
    }

    protected function setUp(): void
    {
        // Apps may opt into immutable dates; CI runs the suite that way too.
        if (getenv('FILAMENT_TEST_IMMUTABLE_DATES') === '1') {
            Date::use(CarbonImmutable::class);
        }

        parent::setUp();

        // Static schema probes survive between tests (and apps); a test that drops a table must not leak into the next.
        TrackingSchema::forget();

        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('admin');
    }

    protected function getPackageProviders($app): array
    {
        return [
            ActionsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            MailLogServiceProvider::class,
            AdminPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.mailers.array', ['transport' => 'array']);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.connections.fake', ['driver' => 'database']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../workbench/database/migrations');

        // The plugin's migration is a publishable stub: run it the way a host that published it would.
        (include __DIR__.'/../database/migrations/create_mail_logs_table.php.stub')->up();
        (include __DIR__.'/../database/migrations/add_resent_from_id_to_mail_logs_table.php.stub')->up();
        (include __DIR__.'/../database/migrations/add_delivery_status_to_mail_logs_table.php.stub')->up();
        (include __DIR__.'/../database/migrations/create_mail_log_events_table.php.stub')->up();
        (include __DIR__.'/../database/migrations/create_mail_log_suppressions_table.php.stub')->up();
        (include __DIR__.'/../database/migrations/create_mail_log_relations_table.php.stub')->up();
    }
}
