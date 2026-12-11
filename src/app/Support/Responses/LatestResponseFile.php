<?php

namespace App\Support\Responses;

use App\Models\Initiative;
use App\Models\InitiativeFile;

// The department response file an initiative's replies are in now: its latest CSV or Excel upload. PDF letters
// sit beside it and never count. Replies submitted on the page are written into this file
// (ResponseFileWriter), and it is the response file a department user can download (InitiativePolicy).
class LatestResponseFile
{
    public static function of(Initiative|int $initiative): ?InitiativeFile
    {
        return InitiativeFile::query()
            ->where('initiative_id', $initiative instanceof Initiative ? $initiative->id : $initiative)
            ->where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)
            ->whereRaw('LOWER(stored_path) NOT LIKE ?', ['%.pdf'])
            ->latest('id')
            ->first();
    }

    public static function isPdf(InitiativeFile $file): bool
    {
        return strtolower(pathinfo($file->stored_path, PATHINFO_EXTENSION)) === 'pdf';
    }
}
