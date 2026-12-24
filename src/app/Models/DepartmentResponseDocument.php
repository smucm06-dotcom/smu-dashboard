<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// An evidence PDF attached to a department's reply when it was submitted on the page (see ResponseForm and
// ResponseEvidence). Photos sent before PDFs replaced them are DepartmentResponseImage.
class DepartmentResponseDocument extends Model
{
    // Kept on the local disk under this folder, outside initiatives/, which migrate:fresh empties
    // (RemoveUploadsAfterFreshMigration): a department's evidence can't be uploaded again by SMU.
    public const FOLDER = 'response-evidence';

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
