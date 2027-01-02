<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffRole;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'roles' => StaffRole::query()->withCount('users')->get()->sortBy(fn (StaffRole $r) => [
                $r->is_system ? 0 : 1, array_search($r->level, array_keys(Permissions::LEVELS), true), $r->name,
            ])->values(),
        ]);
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
