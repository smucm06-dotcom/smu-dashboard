<?php

namespace App\Policies;

use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\User;
use App\Support\Responses\Forms\ResponseForm;
use App\Support\Responses\LatestResponseFile;

// Admins pass every check before reaching these methods (see AppServiceProvider). Everyone else opens only
// the initiatives given to them, and what they can do there depends on their user type (see Role):
//
//                      SMU user                    Department user
// Visit files          download                    hidden
// Department list      download                    hidden
// Reports              upload and download         download
// Department response  download every file         download the latest file and PDF letters
// Submit response      no                          yes
//
// Deleting files, and uploading anything but reports, stays with admins.
class InitiativePolicy
{
    // Opening the page and its data.
    public function view(User $user, Initiative $initiative): bool
    {
        return $user->canOpenInitiative($initiative);
    }

    // Uploading and deleting files, which only admins can do.
    public function manage(User $user, Initiative $initiative): bool
    {
        return false;
    }

    // Uploading report PDFs: SMU users. Deleting them stays with admins.
    public function uploadReport(User $user, Initiative $initiative): bool
    {
        return $user->isSmuUser() && $user->canOpenInitiative($initiative);
    }

    // Submitting a department reply on the page (Submit response), where the initiative takes them
    // (config/response_forms.php): department users.
    public function submitResponse(User $user, Initiative $initiative): bool
    {
        return $user->isDepartmentUser() && $user->canOpenInitiative($initiative) && ResponseForm::for($initiative) !== null;
    }

    // Seeing a kind of file at all (its button on the page): department users see only reports and responses.
    public function seeFiles(User $user, Initiative $initiative, string $type): bool
    {
        if (! $user->canOpenInitiative($initiative)) {
            return false;
        }

        return ! $user->isDepartmentUser()
            || in_array($type, [InitiativeFile::TYPE_OUR_REPORT, InitiativeFile::TYPE_DEPARTMENT_RESPONSE], true);
    }

    // Downloading one file. Department users get the reports, and of the response files only the latest one
    // (the one their replies are written into) and PDF letters.
    public function downloadFile(User $user, Initiative $initiative, InitiativeFile $file): bool
    {
        if (! $this->seeFiles($user, $initiative, $file->type)) {
            return false;
        }

        if (! $user->isDepartmentUser() || $file->type !== InitiativeFile::TYPE_DEPARTMENT_RESPONSE || LatestResponseFile::isPdf($file)) {
            return true;
        }

        return LatestResponseFile::of($initiative)?->is($file) ?? false;
    }
}
