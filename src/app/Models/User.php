<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const DISABLED_MESSAGE = 'This account has been disabled. Please contact the administrator.';

    // The same as the database, so a user just created here already has these values.
    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'must_change_password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN);
    }

    // SMU staff (see Role): they upload report PDFs and download every file of the initiatives they open.
    public function isSmuUser(): bool
    {
        return $this->hasRole(Role::SMU_USER);
    }

    // The department's own staff (see Role): they submit replies on the page and download only the reports
    // and the latest response file.
    public function isDepartmentUser(): bool
    {
        return $this->hasRole(Role::DEPARTMENT_USER);
    }

    // The departments this user belongs to, through their roles, by name. A user can belong to several;
    // admins belong to none, because they can open everything.
    public function departments(): Collection
    {
        return new Collection($this->roles
            ->filter(fn (Role $role) => $role->department_id !== null)
            ->map(fn (Role $role) => $role->department)
            ->filter()
            ->sortBy('name')
            ->values()
            ->all());
    }

    public function belongsToDepartment(Department $department): bool
    {
        return $this->departments()->contains($department);
    }

    // A user given call center campaigns and no other initiative: their pages are all in the Call Center
    // menu, so they start there and the Departments menu has nothing for them.
    public function opensOnlyCallCenter(): bool
    {
        if ($this->isAdmin()) {
            return false;
        }

        $active = fn () => Initiative::where('is_active', true)->visibleTo($this);

        return $active()->callCenter()->exists() && ! $active()->withoutCallCenter()->exists();
    }

    public function canOpenInitiative(Initiative $initiative): bool
    {
        return $this->permissions->contains('initiative_id', $initiative->id);
    }
}
