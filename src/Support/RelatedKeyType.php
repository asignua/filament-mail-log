<?php

declare(strict_types=1);

namespace Asignua\FilamentMailLog\Support;

use Asignua\FilamentMailLog\Models\MailLogRelation;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The type of the `related_id` column (`relations.key_type`): `int`, `uuid`, `ulid` or `string`, or `auto` (the
 * default), which follows the primary key of the user model: bigint for an integer key, `uuid` for `HasUuids`,
 * `ulid` for `HasUlids`, `string` for any other string key.
 */
final class RelatedKeyType
{
    public const array TYPES = ['int', 'uuid', 'ulid', 'string'];

    private static ?string $column = null;

    /**
     * The type a new `related_id` column gets (read by the migration).
     */
    public static function forMigration(): string
    {
        $type = config('filament-mail-log.relations.key_type', 'auto');

        return is_string($type) && in_array($type, self::TYPES, true) ? $type : self::ofUserModel();
    }

    /**
     * The type the keys are validated against. With `auto` an integer column created before (the old default) stays an
     * integer column: a UUID is then skipped instead of reaching it.
     */
    public static function current(): string
    {
        $type = config('filament-mail-log.relations.key_type', 'auto');

        if (is_string($type) && in_array($type, self::TYPES, true)) {
            return $type;
        }

        return self::columnIsInteger() ? 'int' : self::ofUserModel();
    }

    /**
     * The key type of a model class (or of the user model from `auth.providers.users.model`).
     */
    public static function ofUserModel(?string $model = null): string
    {
        $model ??= config('auth.providers.users.model');

        if (!is_string($model) || !class_exists($model) || !is_subclass_of($model, Model::class)) {
            return 'int';
        }

        $instance = new $model;

        if (in_array($instance->getKeyType(), ['int', 'integer'], true)) {
            return 'int';
        }

        $traits = class_uses_recursive($instance);

        return match (true) {
            in_array(HasUlids::class, $traits, true) => 'ulid',
            in_array(HasUuids::class, $traits, true) => 'uuid',
            default => 'string',
        };
    }

    public static function forget(): void
    {
        self::$column = null;
    }

    /**
     * Fails safe: when the column type cannot be read (no table yet, a connection problem) it counts as an integer
     * column, so a UUID never reaches a column that may be an integer one. The failure is not cached: the next call
     * probes again.
     */
    private static function columnIsInteger(): bool
    {
        if (self::$column === null) {
            try {
                $relation = new MailLogRelation;
                self::$column = strtolower(Schema::connection($relation->getConnectionName())->getColumnType($relation->getTable(), 'related_id'));
            } catch (Throwable) {
                return true;
            }
        }

        return in_array(self::$column, ['integer', 'int', 'bigint', 'int8', 'int4', 'smallint', 'mediumint', 'tinyint'], true);
    }
}
