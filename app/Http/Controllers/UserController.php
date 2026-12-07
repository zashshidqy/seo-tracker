<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $users = User::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when(in_array($role, UserRole::values(), true), fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => UserRole::cases(),
            'filters' => [
                'q' => $search,
                'role' => $role,
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('users.create', [
            'roles' => UserRole::cases(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = User::query()->create([
            'name' => trim((string) $validated['name']),
            'email' => strtolower(trim((string) $validated['email'])),
            'role' => $validated['role'],
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active', true),
            'email_verified_at' => now(),
        ]);

        $this->activityLogger->log(
            action: 'user.created',
            actor: $request->user(),
            subject: $user,
            metadata: ['role' => $user->role->value, 'is_active' => $user->is_active],
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('status', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        return view('users.edit', [
            'managedUser' => $user,
            'roles' => UserRole::cases(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $isSelf = $request->user()->is($user);
        $nextActive = $isSelf ? true : $request->boolean('is_active', false);

        $attributes = [
            'name' => trim((string) $validated['name']),
            'email' => strtolower(trim((string) $validated['email'])),
            'role' => $validated['role'],
            'is_active' => $nextActive,
        ];

        if (filled($validated['password'] ?? null)) {
            $attributes['password'] = $validated['password'];
        }

        $user->update($attributes);

        $this->activityLogger->log(
            action: 'user.updated',
            actor: $request->user(),
            subject: $user,
            metadata: ['role' => $user->role->value, 'is_active' => $user->is_active],
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('status', "Pengguna {$user->name} berhasil diperbarui.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('deactivate', $user);

        $user->update(['is_active' => ! $user->is_active]);

        $this->activityLogger->log(
            action: $user->is_active ? 'user.activated' : 'user.deactivated',
            actor: $request->user(),
            subject: $user,
            metadata: ['is_active' => $user->is_active],
            ipAddress: $request->ip()
        );

        return redirect()
            ->route('users.index')
            ->with('status', $user->is_active
                ? "Akun {$user->name} berhasil diaktifkan kembali."
                : "Akun {$user->name} berhasil dinonaktifkan.");
    }
}
