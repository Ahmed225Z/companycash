<?php

namespace App\Models;

use App\Domain\Access\Enums\Ability;
use App\Domain\Access\Enums\Role;
use App\Domain\Organization\Models\Employee;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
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
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Whether this person is allowed to do this.
     *
     * The single question the whole system asks about permissions: the
     * Gates are defined as a call to this method, so `can()`, `@can`,
     * `authorize()` and the `can:` middleware all end up here.
     *
     * Two answers are no before the matrix is consulted. An account that
     * has been switched off can do nothing even while a session of its
     * own is still open — that is the point of switching it off — and an
     * account with no role at all can do nothing either, which is what
     * makes the nullable column a safe failure rather than a hole.
     */
    public function allows(Ability $ability): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return $this->role?->allows($ability) === true;
    }

    /**
     * Whether this is the role in question.
     *
     * For the places that are genuinely about identity rather than about
     * permission — the badge beside a name, the filter on the users
     * screen. A screen that asks this to decide what somebody may do is
     * asking the wrong question; `allows()` is that one.
     */
    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    /**
     * The employee this account belongs to, if it belongs to one.
     *
     * The only bridge between an account and the payroll, and null is an
     * ordinary answer on both sides: most employees never sign in, and an
     * account may be opened before anybody is put on the payroll for it.
     * The commission in P14.2 travels this way — client →
     * `sales_user_id` → here → the employee and their department that
     * month (P12.7, D-078).
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }
}
