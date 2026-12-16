<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');

        $users = User::query()
            ->with('company:id,user_id,company_name,city,state')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when(in_array($role, [User::ROLE_ADMIN, User::ROLE_OWNER, User::ROLE_BUYER], true), fn ($q) => $q->where('role', $role))
            ->when(in_array($status, [User::STATUS_ACTIVE, User::STATUS_BLOCKED], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $selectedUser = null;
        $selectedId = $request->integer('user');
        if ($selectedId > 0) {
            $selectedUser = User::query()
                ->with(['company.machines:id,company_id,name,machine_code,approval_status,operational_status'])
                ->find($selectedId);
        }

        $summary = [
            'total' => User::query()->count(),
            'owners' => User::query()->where('role', User::ROLE_OWNER)->count(),
            'buyers' => User::query()->where('role', User::ROLE_BUYER)->count(),
            'active' => User::query()->where('status', User::STATUS_ACTIVE)->count(),
            'blocked' => User::query()->where('status', User::STATUS_BLOCKED)->count(),
        ];

        return view('admin.users', [
            'users' => $users,
            'selectedUser' => $selectedUser,
            'search' => $search,
            'role' => $role,
            'status' => $status,
            'summary' => $summary,
        ]);
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): RedirectResponse
    {
        $newStatus = (string) $request->validated('status');
        $actor = $request->user();

        DB::transaction(function () use ($actor, $user, $newStatus): void {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor && (int) $actor->getKey() === (int) $locked->getKey()) {
                throw ValidationException::withMessages([
                    'status' => 'You cannot change the status of your own admin account.',
                ])->errorBag('userStatus');
            }

            if ($locked->status === $newStatus) {
                return;
            }

            if ($locked->isAdmin() && $locked->isActive() && $newStatus === User::STATUS_BLOCKED) {
                $otherActiveAdmins = User::query()
                    ->where('role', User::ROLE_ADMIN)
                    ->where('status', User::STATUS_ACTIVE)
                    ->whereKeyNot($locked->getKey())
                    ->lockForUpdate()
                    ->exists();

                if (! $otherActiveAdmins) {
                    throw ValidationException::withMessages([
                        'status' => 'The last active admin account cannot be deactivated.',
                    ])->errorBag('userStatus');
                }
            }

            $locked->forceFill(['status' => $newStatus])->save();
        });

        $message = $newStatus === User::STATUS_ACTIVE
            ? 'User account activated successfully.'
            : 'User account deactivated successfully.';

        return redirect()
            ->route('admin.users', array_filter([
                'search' => $request->input('return_search'),
                'role' => $request->input('return_role'),
                'status_filter' => $request->input('return_status_filter'),
                'user' => $user->getKey(),
            ], fn ($v) => $v !== null && $v !== ''))
            ->with('admin_user_status', $message);
    }
}
