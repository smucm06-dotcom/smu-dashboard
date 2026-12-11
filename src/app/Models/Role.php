<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role as SpatieRole;

// A department role only says which department a user belongs to. It holds no permissions:
// initiatives are given to each user directly, so people in one department can differ.
//
// Every user who is not an admin also has one user type role, which decides what they can do on the
// initiatives they open (see InitiativePolicy):
// - SMU user: SMU staff. Uploads and downloads report PDFs, downloads every other file.
// - Department user: the department's own staff. Submits replies on the page (Submit response), and
//   downloads the reports and the latest response file (with PDF letters) only.
class Role extends SpatieRole
{
    public const ADMIN = 'admin';

    public const SMU_USER = 'smu-user';

    public const DEPARTMENT_USER = 'department-user';

    // The user type roles, in the order the Users screen lists them.
    public const USER_TYPES = [self::SMU_USER => 'SMU user', self::DEPARTMENT_USER => 'Department user'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function isAdmin(): bool
    {
        return $this->name === self::ADMIN;
    }

    public function isUserType(): bool
    {
        return isset(self::USER_TYPES[$this->name]);
    }

    public function isDepartment(): bool
    {
        return $this->department_id !== null;
    }

    public function label(): string
    {
        if ($this->isAdmin()) {
            return 'Administrator';
        }

        return self::USER_TYPES[$this->name] ?? $this->department?->name ?? $this->name;
    }

    // Administrator first, then the user types, then the departments by name.
    public static function forSelection(): Collection
    {
        $types = array_keys(self::USER_TYPES);

        return static::query()
            ->with('department')
            ->get()
            ->sortBy(fn (self $role) => [
                $role->isAdmin() ? 0 : ($role->isUserType() ? 1 : 2),
                $role->isUserType() ? array_search($role->name, $types, true) : 0,
                $role->label(),
            ])
            ->values();
    }
}
