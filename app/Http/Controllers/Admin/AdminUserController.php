<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\StaffRole;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Staff, roles and permissions. Super admins have full access; managers and
 * agents get a per-user permission set, an optional supervisor and their pay.
 */
class AdminUserController extends Controller
{
    public function index(): View
    {
        return view('admin.admins.index', [
            'users' => User::query()->with(['parent', 'staffRole'])->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.admins.create', [
            'user' => new User(['role' => User::ROLE_AGENT, 'is_active' => true, 'staff_role_id' => StaffRole::systemFor(User::ROLE_AGENT)?->id]),
            'managers' => $this->managers(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['email'] = strtolower($request->validate(['email' => ['required', 'email', 'max:150', 'unique:users,email']])['email']);
        $request->validate(['password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]]);
        $data['password'] = $request->input('password');
        $data['is_active'] = true;

        $user = User::query()->create($data);

        Audit::log('staff.created', $user, [], ['name' => $user->name, 'email' => $user->email, 'role' => $user->role]);

        return redirect()->route('admin.admins.index')->with('success', __(':role ":name" created.', ['role' => __($user->roleLabel()), 'name' => $user->name]));
    }

    public function edit(User $user): View
    {
        return view('admin.admins.edit', [
            'user' => $user,
            'managers' => $this->managers()->reject(fn ($m) => $m->is($user)),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', __('You cannot change your own role or permissions.'));
        }

        $data = $this->validated($request);
        $data['email'] = strtolower($request->validate([
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
        ])['email']);

        if ($request->filled('password')) {
            $request->validate(['password' => ['confirmed', Password::min(10)->letters()->numbers()]]);
            $data['password'] = $request->input('password');
        }

        $user->fill($data)->save();

        Audit::log('staff.updated', $user, ...Audit::changes($user));

        return redirect()->route('admin.admins.index')->with('success', __('":name" updated.', ['name' => $user->name]));
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', __('You cannot disable your own account.'));
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();
        Audit::log($user->is_active ? 'staff.enabled' : 'staff.disabled', $user);

        return back()->with('success', $user->is_active ? __('Account enabled.') : __('Account disabled.'));
    }

    /**
     * Common validation and normalisation for create / update.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'role' => ['required', 'string', 'max:20'],
            'parent_id' => ['nullable', 'integer', 'exists:users,id'],
            'permissions_mode' => ['nullable', Rule::in(['role', 'custom'])],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(Permissions::all())],
            'limits' => ['nullable', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:0'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            'payin_commission' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payout_commission' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        // "super_admin", a role id ("r12") or a level ("agent" = the built-in Agent role).
        $choice = $data['role'];
        $template = null;
        if ($choice !== User::ROLE_SUPER) {
            $template = str_starts_with($choice, 'r') && ctype_digit(substr($choice, 1))
                ? StaffRole::query()->find((int) substr($choice, 1))
                : (array_key_exists($choice, Permissions::LEVELS) ? StaffRole::systemFor($choice) : null);

            if (! $template && ! array_key_exists($choice, Permissions::LEVELS)) {
                throw ValidationException::withMessages(['role' => __('Pick a role.')]);
            }
        }

        $isSuper = $choice === User::ROLE_SUPER;
        $mode = $data['permissions_mode'] ?? ($request->has('permissions') || ! $template ? 'custom' : 'role');
        $limits = Permissions::cleanLimits($data['limits'] ?? []);

        return [
            'name' => $data['name'],
            'role' => $isSuper ? User::ROLE_SUPER : ($template?->level ?? $choice),
            'staff_role_id' => $isSuper ? null : $template?->id,
            // A super admin bypasses the list, so store nothing for them. null =
            // follow the role; a list = this person's own custom permissions.
            'permissions' => $isSuper ? [] : ($mode === 'role' && $template
                ? null
                : array_values(array_intersect($data['permissions'] ?? [], Permissions::all()))),
            'limits' => $isSuper || $limits === [] ? null : $limits,
            'parent_id' => $isSuper ? null : ($data['parent_id'] ?? null),
            'salary' => $data['salary'] ?? null,
            'payin_commission' => $data['payin_commission'] ?? null,
            'payout_commission' => $data['payout_commission'] ?? null,
        ];
    }

    private function managers()
    {
        return User::query()
            ->whereIn('role', [User::ROLE_SUPER, User::ROLE_MANAGER])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}
