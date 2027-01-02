<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Accounts: search, create, change the role, disable. */
class UserController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $search = trim(self::text($request, 'q'));
        $role = in_array($r = self::text($request, 'role'), self::roles(), true) ? $r : '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('admin.users', [
            'users' => User::query()
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)))
                ->when($role !== '', fn ($query) => $query->where('role', $role))
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            'roles' => self::roles(),
            'search' => $search,
            'role' => $role,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(self::text($request, 'email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:filter', 'max:190', Rule::unique(User::class)],
            'role' => ['required', Rule::in(self::roles())],
        ], [
            'name' => __('admin.err_name'),
            'email' => __('auth.err_email'),
            'email.unique' => __('admin.err_email_taken'),
            'role' => __('admin.invalid'),
        ]);
        Invitations::create($data['name'], $data['email'], $request->user(), $data['role']);

        return to_route('admin.users')->with('flash', ['type' => 'success', 'message' => __('admin.created', ['email' => $data['email']])]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {                                // an administrator cannot lock themselves out
            return back()->with('flash', ['type' => 'warning', 'message' => __('admin.self_protect')]);
        }
        $data = $request->validate(['role' => ['required', Rule::in(self::roles())], 'status' => ['required', Rule::in(['active', 'disabled'])]], [
            'role' => __('admin.invalid'), 'status' => __('admin.invalid'),
        ]);
        $user->forceFill($data)->save();

        return back()->with('flash', ['type' => 'success', 'message' => __('admin.saved')]);
    }

    /** @return list<string> */
    private static function roles(): array
    {
        return array_keys(config('roles'));
    }
}
