<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Asignua\FilamentMailLog\Concerns\HasMailLogs;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Keyed like the workbench User: by UUIDs when FILAMENT_MAIL_LOG_TEST_USER_KEY=uuid (`relations.key_type` = auto).
 *
 * @property int|string $id
 * @property string $number
 * @property string $customer_name
 * @property string $customer_email
 * @property int $total_cents
 * @property string $status
 */
class Order extends Model
{
    use HasMailLogs;
    use HasUuids;

    protected $guarded = [];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return User::usesUuidKeys() ? [$this->getKeyName()] : [];
    }
}
