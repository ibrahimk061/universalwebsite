<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\StaffRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only place staff accounts and their roles are created or changed,
 * so the safety rules and the audit trail apply everywhere (admin UI,
 * console commands, future APIs).
 */
class StaffService
{
    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @param  list<StaffRole>  $roles
     */
    public function create(array $data, array $roles, ?User $actor): User
    {
        $this->assertHasRole($roles);

        return DB::transaction(function () use ($data, $roles, $actor) {
            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'is_staff' => true,
                'is_active' => true,
            ])->save();

            $user->syncRoles(array_map(fn (StaffRole $r) => $r->value, $roles));

            activity('staff')
                ->performedOn($user)
                ->causedBy($actor)
                ->event('staff.created')
                ->withProperties(['roles' => $this->roleValues($roles)])
                ->log('Staff member created');

            return $user;
        });
    }

    /**
     * @param  array{name?: string, email?: string, password?: string|null, is_active?: bool}  $data
     * @param  list<StaffRole>  $roles
     */
    public function update(User $staff, array $data, array $roles, User $actor): User
    {
        if (! $staff->is_staff) {
            throw new StaffRuleViolation('This account is not a staff account.');
        }
        $this->assertHasRole($roles);

        return DB::transaction(function () use ($staff, $data, $roles, $actor) {
            // Lock owners so two admins cannot remove the last two owners at once.
            User::query()->role(StaffRole::Owner->value)->lockForUpdate()->get();

            $staff->refresh();
            $oldRoles = $staff->getRoleNames()->sort()->values()->all();
            $newRoles = $this->roleValues($roles);
            $active = $data['is_active'] ?? $staff->is_active;

            if ($staff->is($actor)) {
                if (! $active) {
                    throw new StaffRuleViolation('You cannot deactivate your own account.');
                }
                if ($oldRoles !== $newRoles) {
                    throw new StaffRuleViolation('You cannot change your own roles. Ask another Owner.');
                }
            }

            $losesOwner = in_array(StaffRole::Owner->value, $oldRoles, true)
                && (! in_array(StaffRole::Owner->value, $newRoles, true) || ! $active);
            if ($losesOwner && $this->activeOwnerCount() <= 1) {
                throw new StaffRuleViolation('The store must keep at least one active Owner.');
            }

            $attributes = array_intersect_key($data, array_flip(['name', 'email', 'is_active']));
            if (isset($attributes['email'])) {
                $attributes['email'] = mb_strtolower($attributes['email']);
            }
            if (! empty($data['password'])) {
                $attributes['password'] = $data['password'];
            }
            $staff->forceFill($attributes)->save();

            if ($oldRoles !== $newRoles) {
                $staff->syncRoles($newRoles);
                activity('staff')
                    ->performedOn($staff)
                    ->causedBy($actor)
                    ->event('staff.roles_changed')
                    ->withProperties(['old' => $oldRoles, 'new' => $newRoles])
                    ->log('Staff roles changed');
            }

            if (! empty($data['password'])) {
                activity('staff')->performedOn($staff)->causedBy($actor)
                    ->event('staff.password_changed')->log('Staff password changed');
            }

            return $staff;
        });
    }

    private function activeOwnerCount(): int
    {
        return User::query()
            ->where('is_staff', true)
            ->where('is_active', true)
            ->role(StaffRole::Owner->value)
            ->count();
    }

    /** @param list<StaffRole> $roles */
    private function assertHasRole(array $roles): void
    {
        if ($roles === []) {
            throw new StaffRuleViolation('Choose at least one role.');
        }
    }

    /**
     * @param  list<StaffRole>  $roles
     * @return list<string>
     */
    private function roleValues(array $roles): array
    {
        $values = array_values(array_unique(array_map(fn (StaffRole $r) => $r->value, $roles)));
        sort($values);

        return $values;
    }
}
