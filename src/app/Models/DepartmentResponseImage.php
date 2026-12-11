<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A photo attached to a department's reply when it was submitted on the page (see ResponseForm).
class DepartmentResponseImage extends Model
{
    // Kept on the local disk under this folder, outside initiatives/, which migrate:fresh empties
    // (RemoveUploadsAfterFreshMigration): a department's photos can't be uploaded again by SMU.
    public const FOLDER = 'response-images';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'response_id' => 'integer',
            'size' => 'integer',
            'position' => 'integer',
        ];
    }

    public function initiative(): BelongsTo
    {
        return $this->belongsTo(Initiative::class, 'initiative_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
