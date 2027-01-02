<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffRole;
use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Role templates (Super Admin only): a named set of permissions and limits,
 * from the smallest role (view one page) to the biggest (everything), with
 * the Telegram username staff of that role contact for approvals.
 */
class StaffRoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => $this->sortedRoles(StaffRole::query()->withCount('users')->get()),
        ]);
    }

    /**
     * Every role side by side: each permission as an on / off switch per
     * role, plus each role's limits and approval contact, on one page.
     */
    public function matrix(): View
    {
        $roles = $this->sortedRoles(StaffRole::query()->with(['users' => fn ($q) => $q->orderBy('name')])->get());

        return view('admin.roles.matrix', [
            'roles' => $roles,
            'superAdmins' => User::query()->where('role', User::ROLE_SUPER)->orderBy('name')->get(['id', 'name', 'is_active']),
            'customStaff' => User::query()->where('role', '!=', User::ROLE_SUPER)->whereNotNull('permissions')->with('staffRole')->orderBy('name')->get(),
        ]);
    }

    /** Switch one or more permissions on / off for a role (from the matrix). */
    public function setPermissions(Request $request, StaffRole $role): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => [Rule::in(Permissions::all())],
            'on' => ['required', 'boolean'],
        ]);

        $before = $role->permissionList();
        $after = $request->boolean('on')
            ? array_values(array_unique([...$before, ...$data['keys']]))
            : array_values(array_diff($before, $data['keys']));
        // Keep the catalogue order so lists stay readable.
        $after = array_values(array_intersect(Permissions::all(), $after));

        $role->forceFill(['permissions' => $after])->save();
        Audit::log('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $after]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'count' => count($after), 'total' => count(Permissions::all())]);
        }

        return redirect()->route('admin.roles.matrix')->with('success', __('Role ":name" updated.', ['name' => $role->name]));
    }

    /** Save every role's limits and approval contact from the matrix. */
    public function saveLimits(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'array'],
            'limits.*.*' => ['nullable', 'numeric', 'min:0'],
            'contact' => ['nullable', 'array'],
            'contact.*' => ['nullable', 'string', 'max:64', 'regex:/^@?[A-Za-z0-9_]{3,32}$/'],
        ], [
            'contact.*.regex' => __('Enter a Telegram username, e.g. @zpay_admin.'),
        ]);

        foreach (StaffRole::query()->get() as $role) {
            $role->fill([
                'limits' => Permissions::cleanLimits($data['limits'][$role->id] ?? []),
                'contact_telegram' => filled($data['contact'][$role->id] ?? null) ? '@'.ltrim(trim($data['contact'][$role->id]), '@') : null,
            ]);
            if ($role->isDirty()) {
                $role->save();
                Audit::log('role.updated', $role, ...Audit::changes($role));
            }
        }

        return redirect()->to(route('admin.roles.matrix').'#limits')->with('success', __('Limits and contacts saved.'));
    }

    /** A person with custom permissions goes back to following their role. */
    public function followRole(User $user): RedirectResponse
    {
        if ($user->isSuperAdmin() || ! $user->staffRole) {
            return back()->with('error', __('This person has no role to follow.'));
        }

        $before = $user->permissions;
        $user->forceFill(['permissions' => null])->save();
        Audit::log('staff.follows_role', $user, ['permissions' => $before], ['permissions' => null, 'role' => $user->staffRole->name]);

        return back()->with('success', __(':name now follows the ":role" role.', ['name' => $user->name, 'role' => $user->staffRole->name]));
    }

    public function create(Request $request): View
    {
        $copy = $request->integer('copy') ? StaffRole::query()->find($request->integer('copy')) : null;

        return view('admin.roles.create', [
            'role' => new StaffRole([
                'level' => $copy?->level ?? 'agent',
                'permissions' => $copy?->permissions ?? Permissions::defaultsFor('agent'),
                'limits' => $copy?->limits ?? [],
                'contact_telegram' => $copy?->contact_telegram,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = new StaffRole($this->validated($request));
        $role->save();

        Audit::log('role.created', $role, [], ['name' => $role->name, 'level' => $role->level, 'permissions' => $role->permissions, 'limits' => $role->limits]);

        return redirect()->route('admin.roles.index')->with('success', __('Role ":name" created.', ['name' => $role->name]));
    }

    public function edit(StaffRole $role): View
    {
        return view('admin.roles.edit', ['role' => $role->loadCount('users')]);
    }

    public function update(Request $request, StaffRole $role): RedirectResponse
    {
        $data = $this->validated($request, $role);
        if ($role->is_system) {
            $data['level'] = $role->level; // built-in roles keep their level
        }

        $role->fill($data)->save();

        // Staff following this role take its level, so downline / admin-level
        // checks match the role they are on.
        $role->users()->where('role', '!=', $role->level)->update(['role' => $role->level]);

        Audit::log('role.updated', $role, ...Audit::changes($role));

        return redirect()->route('admin.roles.index')->with('success', __('Role ":name" saved.', ['name' => $role->name]));
    }

    public function destroy(StaffRole $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', __('Built-in roles cannot be deleted.'));
        }

        if ($role->users()->exists()) {
            return back()->with('error', __('Move the staff on this role to another role first.'));
        }

        Audit::log('role.deleted', $role, ['name' => $role->name], []);
        $role->delete();

        return redirect()->route('admin.roles.index')->with('success', __('Role deleted.'));
    }

    /** Built-in first, then by rank (admin → manager → agent), then name. */
    private function sortedRoles(Collection $roles): Collection
    {
        return $roles->sortBy(fn (StaffRole $r) => [
            $r->is_system ? 0 : 1, array_search($r->level, array_keys(Permissions::LEVELS), true), $r->name,
        ])->values();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?StaffRole $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('staff_roles', 'name')->ignore($role?->id)],
            'level' => ['required', Rule::in(array_keys(Permissions::LEVELS))],
            'description' => ['nullable', 'string', 'max:255'],
            'contact_telegram' => ['nullable', 'string', 'max:64', 'regex:/^@?[A-Za-z0-9_]{3,32}$/'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(Permissions::all())],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0'],
        ], [
            'contact_telegram.regex' => __('Enter a Telegram username, e.g. @zpay_admin.'),
        ]);

        return [
            'name' => trim($data['name']),
            'level' => $data['level'],
            'description' => $data['description'] ?? null,
            'contact_telegram' => filled($data['contact_telegram'] ?? null) ? '@'.ltrim(trim($data['contact_telegram']), '@') : null,
            'permissions' => array_values(array_intersect($data['permissions'] ?? [], Permissions::all())),
            'limits' => Permissions::cleanLimits($data['limits'] ?? []),
        ];
    }
}
