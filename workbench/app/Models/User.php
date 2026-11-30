<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Asignua\FilamentMailLog\Concerns\HasMailLogs;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Workbench\Database\Factories\UserFactory;

/**
 * The suite runs with integer keys, and with UUID keys when FILAMENT_MAIL_LOG_TEST_USER_KEY=uuid
 * (HasUuids is always used; uniqueIds() switches it on only then).
 *
 * @property int|string $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasMailLogs;
    use HasUuids;
    use Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    public static function usesUuidKeys(): bool
    {
        return getenv('FILAMENT_MAIL_LOG_TEST_USER_KEY') === 'uuid';
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return self::usesUuidKeys() ? [$this->getKeyName()] : [];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'password' => 'hashed'];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
