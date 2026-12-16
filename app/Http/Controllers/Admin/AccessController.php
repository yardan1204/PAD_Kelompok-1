<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ModuleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccessController extends Controller
{
    public function index(Request $request): View
    {
        $roles = User::selectableRoles();
        $role = $request->query('role');
        $role = is_string($role) && isset($roles[$role]) ? $role : (config('access.superadmin_only') ? User::ROLE_SUPERADMIN : User::ROLE_ADMIN);
        $modules = ModuleAccess::configurable($role);
        $module = $request->query('module');
        $module = is_string($module) && isset($modules[$module]) ? $module : array_key_first($modules);
        $tab = $request->query('tab') === 'permissions' ? 'permissions' : 'preview';
        $disabled = $role === User::ROLE_SUPERADMIN ? [] : ModuleAccess::disabled($role);

        return view('admin.rbac', compact('role', 'module', 'modules', 'tab') + [
            'accounts' => config('access.superadmin_only') ? null : User::orderBy('name')->orderBy('id')->paginate(15)->withQueryString(),
            'roles' => User::selectableRoles(),
            'disabled' => $disabled,
        ]);
    }

    public function switchRole(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['role' => ['required', Rule::in($user->assignedRoles())]]);
        $request->session()->put('active_role.' . $user->id, $data['role']);

        return redirect()->route($data['role'] === User::ROLE_BORROWER ? 'dashboard.borrower' : 'dashboard.admin');
    }

    public function assign(Request $request, User $user): RedirectResponse
    {
        abort_if(config('access.superadmin_only'), 403);
        $data = $request->validate([
            'roles' => 'sometimes|array',
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(User::selectableRoles()))],
        ]);
        $user->extra_roles = array_values(array_diff($data['roles'] ?? [], [$user->role]));
        $user->save();

        return back()->with('success', 'Peran tambahan disimpan.');
    }

    public function modules(Request $request, string $role): RedirectResponse
    {
        abort_if(config('access.superadmin_only') || $role === User::ROLE_SUPERADMIN, 403);
        abort_unless(isset(User::selectableRoles()[$role]), 404);
        $available = array_keys(ModuleAccess::configurable($role));
        if ($request->has('module')) {
            $data = $request->validate([
                'module' => ['required', 'string', Rule::in($available)],
                'enabled' => ['sometimes', 'boolean'],
            ]);
            DB::transaction(function () use ($data, $role, $request) {
                $settings = DB::table('role_module_settings')->where('role', $role);
                DB::table('role_module_settings')->insertOrIgnore(['role' => $role, 'disabled_modules' => '[]']);
                $disabled = json_decode($settings->lockForUpdate()->value('disabled_modules'), true, flags: JSON_THROW_ON_ERROR);
                $disabled = array_diff($disabled, [$data['module']]);
                if (! $request->boolean('enabled')) {
                    $disabled[] = $data['module'];
                }
                $settings->update(['disabled_modules' => json_encode(array_values($disabled))]);
            }, 3);

            return redirect()->route('admin.rbac.index', ['role' => $role, 'module' => $data['module'], 'tab' => 'permissions'])
                ->with('success', 'Hak akses modul disimpan.');
        }

        $data = $request->validate([
            'modules' => 'sometimes|array',
            'modules.*' => ['string', 'distinct', Rule::in($available)],
        ]);
        DB::table('role_module_settings')->upsert([[
            'role' => $role,
            'disabled_modules' => json_encode(array_values(array_diff($available, $data['modules'] ?? []))),
        ]], ['role'], ['disabled_modules']);

        return back()->with('success', 'Hak akses modul disimpan.');
    }
}
