<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\ChangeRoleRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What administrators see of the people. The routes are behind the "administer" gate.
 */
class AdminController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * Everyone, the newest first.
     */
    public function index(): View
    {
        return view('admin.index', [
            'users' => User::query()->latest()->latest('id')->paginate(self::PER_PAGE),
        ]);
    }

    public function show(User $user): View
    {
        return view('admin.show', ['person' => $user]);
    }

    /**
     * Only the role is read and saved. The rule that nobody changes their own role is in the policy of the route; this
     * is the second wall, for a request that were to meet another administrator in the middle: if after the change
     * nobody were left to administer, the change is undone.
     */
    public function updateRole(ChangeRoleRequest $request, User $user): RedirectResponse
    {
        $role = UserRole::from($request->validated('role'));

        DB::transaction(function () use ($user, $role) {
            // Two administrators demoting each other wait in line here instead of both seeing the other one as left.
            User::query()->where('role', UserRole::Admin->value)->lockForUpdate()->get();

            $user->forceFill(['role' => $role])->save();

            if (! User::query()->where('role', UserRole::Admin->value)->exists()) {
                throw ValidationException::withMessages(['role' => __('admin.last_admin')]);
            }
        });

        return redirect()->route('admin.index')->with('admin_role_changed', ['name' => $user->name, 'role' => $role->value]);
    }
}
