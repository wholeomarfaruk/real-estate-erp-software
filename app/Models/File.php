<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    protected $table = 'files';
    protected $fillable = [
        'name',
        'caption',
        'type',
        'extension',
        'user_id',
    ];

    /** People may delete what they uploaded; admins may delete any file. */
    public function isDeletableBy(?User $user): bool
    {
        return $user !== null
            && ((int) $this->user_id === (int) $user->id || $user->hasAnyRole(['admin', 'superadmin']));
    }

    public function items()
    {
        return $this->hasMany(FileItem::class);
    }

}
