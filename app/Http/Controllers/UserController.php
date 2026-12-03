<?php

namespace App\Http\Controllers;

use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            // Optional search by name, email, or role
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('role', 'like', "%{$search}%");
                });
            })
            // Optional filter by role
            ->when($request->filled('role'), function ($query) use ($request) {
                $query->where('role', $request->role);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString(); // keeps search/filter values in pagination links

        return view('users.index', [
            'users' => $users,
            'roles' => User::roles(),
        ]);
    }

    /**
     * Role -> default permission keys map passed to user create/edit checkboxes.
     *
     * @return array<string, array<int, string>>
     */
    private function rolePermissionDefaultsMap(): array
    {
        $map = [];
        foreach (array_keys(User::roles()) as $roleKey) {
            $map[$roleKey] = RolePermission::getForRole($roleKey);
        }

        return $map;
    }

    public function create()
    {
        return view('users.create', [
            'roles' => User::roles(),
            'allPermissions' => RolePermission::allPermissions(),
            'rolePermissionDefaults' => $this->rolePermissionDefaultsMap(),
        ]);
    }

    public function store(Request $request)
    {
        $validKeys = array_keys(RolePermission::allPermissions());

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,doctor,accountant,receptionist,staff',
            'custom_permissions_enabled' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|in:'.implode(',', $validKeys),
        ]);

        $customPermissions = null;
        if ($validated['role'] !== User::ROLE_ADMIN && $request->has('permissions_form_present')) {
            $submittedPerms = array_values(array_unique(array_intersect($request->input('permissions', []), $validKeys)));

            if ($request->boolean('apply_to_role')) {
                RolePermission::syncForRole($validated['role'], $submittedPerms);
            } else {
                $roleDefaults = RolePermission::getForRole($validated['role']);
                $sortedSubmitted = $submittedPerms;
                $sortedDefaults = $roleDefaults;
                sort($sortedSubmitted);
                sort($sortedDefaults);

                if ($sortedSubmitted !== $sortedDefaults) {
                    $customPermissions = $submittedPerms;
                }
            }
        }

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'], // hashed automatically by the model cast
            'role' => $validated['role'],
            'permissions' => $customPermissions,
        ]);

        return redirect()
            ->route('users.index')
            ->with('success', 'User created successfully.');
    }

    public function edit(User $user)
    {
        return view('users.edit', [
            'user' => $user,
            'roles' => User::roles(),
            'allPermissions' => RolePermission::allPermissions(),
            'rolePermissionDefaults' => $this->rolePermissionDefaultsMap(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $isSelf = $user->id === auth()->id();
        $validKeys = array_keys(RolePermission::allPermissions());

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8', // optional: leave blank to keep current
            'role' => $isSelf ? 'nullable|in:admin,doctor,accountant,receptionist,staff' : 'required|in:admin,doctor,accountant,receptionist,staff',
            'custom_permissions_enabled' => 'nullable|boolean',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|in:'.implode(',', $validKeys),
        ];

        $validated = $request->validate($rules);

        $user->name = $validated['name'];
        $user->email = $validated['email'];

        if ($request->filled('password')) {
            $user->password = $request->password; // hashed automatically by the model cast
        }

        // Safety: you cannot change your own role
        if (! $isSelf && ! empty($validated['role'])) {
            $user->role = $validated['role'];
        }

        // Update custom permissions whenever the permissions checkbox grid is submitted
        if (! $isSelf && $request->has('permissions_form_present')) {
            if ($user->role === User::ROLE_ADMIN) {
                $user->permissions = null;
            } else {
                $submittedPerms = array_values(array_unique(array_intersect($request->input('permissions', []), $validKeys)));

                if ($request->boolean('apply_to_role')) {
                    RolePermission::syncForRole($user->role, $submittedPerms);
                    $user->permissions = null;
                } else {
                    $user->permissions = $submittedPerms;
                }
            }
        }

        $user->save();

        return redirect()
            ->route('users.index')
            ->with('success', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        // Safety: you cannot delete your own account
        if ($user->id === auth()->id()) {
            return redirect()
                ->route('users.index')
                ->with('error', 'You cannot delete your own account.');
        }

        $user->delete(); // soft delete

        return redirect()
            ->route('users.index')
            ->with('success', 'User deleted successfully.');
    }

    /**
     * Interactive checkbox matrix to view and assign permissions per role.
     */
    public function roles()
    {
        $roles = User::roles();
        $permissions = RolePermission::allPermissions();

        $rolePermissions = [];
        foreach (array_keys($roles) as $roleKey) {
            $rolePermissions[$roleKey] = RolePermission::getForRole($roleKey);
        }

        return view('users.roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'rolePermissions' => $rolePermissions,
        ]);
    }

    /**
     * Save role permissions from the checkbox matrix and sync all users of each role.
     */
    public function updateRoles(Request $request)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('role_permissions')) {
            return redirect()
                ->route('users.roles')
                ->with('error', 'Database table role_permissions is missing. Please run php artisan migrate.');
        }

        if ($request->boolean('reset_defaults')) {
            RolePermission::resetAllToDefaults();
            User::where('role', '!=', User::ROLE_ADMIN)->update(['permissions' => null]);

            return redirect()
                ->route('users.roles')
                ->with('success', 'All role permissions have been reset to default settings.');
        }

        $validKeys = array_keys(RolePermission::allPermissions());
        $editableRoles = array_diff(array_keys(User::roles()), [User::ROLE_ADMIN]);

        $submitted = $request->input('permissions', []);

        foreach ($editableRoles as $roleKey) {
            $rolePerms = isset($submitted[$roleKey]) && is_array($submitted[$roleKey])
                ? array_values(array_unique(array_intersect($submitted[$roleKey], $validKeys)))
                : [];

            RolePermission::syncForRole($roleKey, $rolePerms);
        }

        return redirect()
            ->route('users.roles')
            ->with('success', 'Role permissions updated successfully.');
    }
}
