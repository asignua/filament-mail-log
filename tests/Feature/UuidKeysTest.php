<?php

declare(strict_types=1);

namespace Asignua\FilamentMailLog\Tests\Feature;

use Asignua\FilamentMailLog\Filament\Resources\MailLogs\Pages\ListMailLogs;
use Asignua\FilamentMailLog\Models\MailLog;
use Asignua\FilamentMailLog\Models\MailLogRelation;
use Asignua\FilamentMailLog\Repositories\MailLogRelationRepository;
use Asignua\FilamentMailLog\Support\RelatedKeyType;
use Asignua\FilamentMailLog\Support\TrackingSchema;
use Asignua\FilamentMailLog\Tests\TestCase;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Workbench\App\Mail\OrderShipped;
use Workbench\App\Models\Order;
use Workbench\App\Models\User;
use Workbench\App\Notifications\OrderPaid;

/**
 * `relations.key_type` = auto (the default) follows the user model. The whole suite also runs with UUID keys
 * (FILAMENT_MAIL_LOG_TEST_USER_KEY=uuid); these tests pin the parts that differ.
 */
class UuidKeysTest extends TestCase
{
    private const string UUID = '0198f3a2-7c1e-7d3a-9b2e-5f4a6c8d1e02';

    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('viewMailLog', fn (User $user): bool => true);
    }

    public function test_auto_follows_the_key_type_of_the_user_model(): void
    {
        $this->assertSame('int', RelatedKeyType::ofUserModel(KeyIntMember::class));
        $this->assertSame('uuid', RelatedKeyType::ofUserModel(KeyUuidMember::class));
        $this->assertSame('ulid', RelatedKeyType::ofUserModel(KeyUlidMember::class));
        $this->assertSame('string', RelatedKeyType::ofUserModel(KeyStringMember::class));
        $this->assertSame('int', RelatedKeyType::ofUserModel('Not\\A\\Model'));
    }

    public function test_an_explicit_key_type_wins_over_auto(): void
    {
        config()->set('auth.providers.users.model', KeyUuidMember::class);
        config()->set('filament-mail-log.relations.key_type', 'int');

        $this->assertSame('int', RelatedKeyType::forMigration());
        $this->assertSame('int', RelatedKeyType::current());
    }

    public function test_the_column_of_this_run_follows_the_workbench_user(): void
    {
        $type = strtolower(Schema::getColumnType('mail_log_relations', 'related_id'));

        if (User::usesUuidKeys()) {
            $this->assertNotContains($type, ['integer', 'int', 'bigint', 'int8']);
            $this->assertSame('uuid', RelatedKeyType::current());
        } else {
            $this->assertContains($type, ['integer', 'int', 'bigint', 'int8']);
            $this->assertSame('int', RelatedKeyType::current());
        }
    }

    public function test_a_uuid_user_model_gets_a_uuid_column_and_its_notifiable_is_linked(): void
    {
        $this->remigrate(KeyUuidMember::class);

        $this->assertSame('uuid', RelatedKeyType::current());

        $log = MailLog::query()->create(['ulid' => 'U1', 'status' => 'sent', 'recipient' => 'a@example.test']);
        app(MailLogRelationRepository::class)->attach($log, [['App\\Member', self::UUID], ['App\\Member', 'not-a-uuid'], ['App\\Order', 7]]);

        $this->assertSame([self::UUID], MailLogRelation::query()->pluck('related_id')->all());
    }

    public function test_an_integer_column_from_before_keeps_working_with_a_uuid_user_model(): void
    {
        // Installed with the old default (`int`), the user model switched to UUIDs later: no migration needed,
        // a UUID is skipped instead of reaching the integer column.
        $this->remigrate(KeyUuidMember::class, 'int');
        config()->set('filament-mail-log.relations.key_type', 'auto');
        RelatedKeyType::forget();

        $this->assertSame('int', RelatedKeyType::current());

        $log = MailLog::query()->create(['ulid' => 'U2', 'status' => 'sent', 'recipient' => 'a@example.test']);
        app(MailLogRelationRepository::class)->attach($log, [['App\\Member', self::UUID], ['App\\Order', 7]]);

        $this->assertSame([7], MailLogRelation::query()->pluck('related_id')->map(fn ($v): int => (int) $v)->all());
    }

    public function test_a_failed_column_probe_counts_as_an_integer_column_and_is_not_cached(): void
    {
        $this->remigrate(KeyUuidMember::class);

        // The probe fails (the table cannot be read): fail safe, a UUID must not reach a column that may be an integer.
        config()->set('filament-mail-log.relations.table', 'mail_log_relations_missing');
        $this->assertSame('int', RelatedKeyType::current());

        // The failure was not cached: once the column can be read, its real type counts.
        config()->set('filament-mail-log.relations.table', 'mail_log_relations');
        $this->assertSame('uuid', RelatedKeyType::current());
    }

    public function test_a_user_and_an_order_are_linked_and_found_by_their_keys(): void
    {
        $order = Order::query()->create(['number' => 'SO-U', 'customer_name' => 'Ann', 'customer_email' => 'ann@example.test', 'total_cents' => 1000]);
        $user = User::factory()->create();

        $user->notify((new OrderPaid)->relatedTo($order));

        $log = MailLog::query()->sole();
        $this->assertSame([$log->id], $user->mailLogs()->pluck('mail_logs.id')->all());
        $this->assertSame([$log->id], $order->mailLogs()->pluck('mail_logs.id')->all());
        $this->assertSame(1, User::query()->whereHas('mailLogs')->count());
        $this->assertSame(1, Order::query()->withCount('mailLogs')->findOrFail($order->getKey())->mail_logs_count);

        Livewire::test(ListMailLogs::class)
            ->filterTable('related', ['related_type' => $user->getMorphClass(), 'related_id' => (string) $user->getKey()])
            ->assertCountTableRecords(1);
    }

    public function test_a_resend_inherits_string_keys(): void
    {
        $order = Order::query()->create(['number' => 'SO-R', 'customer_name' => 'Ann', 'customer_email' => 'ann@example.test', 'total_cents' => 1000]);
        Mail::to('ann@example.test')->send(new OrderShipped($order));
        $original = MailLog::query()->sole();
        $copy = MailLog::query()->create(['ulid' => 'R1', 'status' => 'sent', 'recipient' => 'a@example.test']);

        app(MailLogRelationRepository::class)->copy($original->id, $copy);

        $this->assertSame(2, $order->mailLogs()->count());
    }

    /**
     * @param class-string<Model> $userModel
     */
    private function remigrate(string $userModel, string $keyType = 'auto'): void
    {
        Schema::drop('mail_log_relations');
        config()->set('auth.providers.users.model', $userModel);
        config()->set('filament-mail-log.relations.key_type', $keyType);
        (include __DIR__.'/../../database/migrations/create_mail_log_relations_table.php.stub')->up();
        TrackingSchema::forget();
        RelatedKeyType::forget();
    }
}

class KeyIntMember extends Model
{
    protected $table = 'members';
}

class KeyUuidMember extends Model
{
    use HasUuids;

    protected $table = 'members';
}

class KeyUlidMember extends Model
{
    use HasUlids;

    protected $table = 'members';
}

class KeyStringMember extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'members';
}
