<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property Carbon $backup_at
 * @property string $status
 * @property string|null $file_name
 * @property string|null $file_path
 * @property int $file_size
 * @property string|null $error_message
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class DatabaseBackup extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'database_backups';

    protected $fillable = [
        'backup_at',
        'status',
        'file_name',
        'file_path',
        'file_size',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'backup_at' => 'datetime',
            'file_size' => 'integer',
        ];
    }
}
