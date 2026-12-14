<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Users\UserManagementException;
use App\Services\Users\UserManagementService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Utenti del tenant corrente. Accesso: permesso users.manage (middleware "can").
 * Il binding {user} passa dal TenantScope: un ID di un altro tenant risponde 404.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserManagementService $users) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('stato');

        $users = User::query()->people()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when(in_array($status, array_column(UserStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $u) => $this->row($u));

        return Inertia::render('Gestionale/Users/Index', [
            'users' => $users,
            'filters' => ['q' => $search, 'stato' => $status],
            'statuses' => collect(UserStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Gestionale/Users/Form', ['user' => null, ...$this->formOptions()]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $this->validated($request, $context);

        try {
            $result = $this->users->invite($data, $request->user());
        } catch (UserManagementException $e) {
            return back()->withErrors(['permissions' => $e->getMessage()])->withInput();
        }

        return redirect()->route('gestionale.users.edit', $result['user'])
            ->with('status', $result['emailed'] ? 'Utente invitato: gli abbiamo inviato il link di attivazione via email.' : 'Utente invitato.')
            ->with('access_link', $result['link']);
    }

    public function edit(User $user, Request $request): Response
    {
        return Inertia::render('Gestionale/Users/Form', [
            'user' => [...$this->row($user), 'permissions' => $user->permissions ?? []],
            'isSelf' => $request->user()->is($user),
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, User $user, TenantContext $context): RedirectResponse
    {
        $data = $this->validated($request, $context, $user);

        try {
            $this->users->update($user, $data, $request->user());
        } catch (UserManagementException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Utente aggiornato.');
    }

    public function disable(Request $request, User $user): RedirectResponse
    {
        try {
            $this->users->disable($user, $request->user());
        } catch (UserManagementException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Utente disattivato: le sue sessioni sono state chiuse.');
    }

    public function enable(User $user): RedirectResponse
    {
        $this->users->enable($user);

        return back()->with('status', 'Utente riattivato.');
    }

    public function accessLink(Request $request, User $user): RedirectResponse
    {
        try {
            $result = $this->users->sendAccessLink($user, $request->user());
        } catch (UserManagementException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()
            ->with('status', $result['emailed'] ? 'Link inviato via email. I link precedenti non sono più validi.' : 'Nuovo link generato. I link precedenti non sono più validi.')
            ->with('access_link', $result['link']);
    }

    /**
     * @return array{name: string, email: string, role: UserRole, permissions: list<string>}
     */
    private function validated(Request $request, TenantContext $context, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->where('tenant_id', $context->idOrFail())->ignore($user?->id),
            ],
            'role' => ['required', Rule::enum(UserRole::class)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_map(fn ($p) => $p->value, Permission::grantableToOperator()))],
        ], [
            'email.unique' => 'Esiste già un utente con questa email.',
            'permissions.*.in' => 'Permesso non concedibile.',
        ]);

        return [
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'role' => UserRole::from($data['role']),
            'permissions' => array_values($data['permissions'] ?? []),
        ];
    }

    /** @return array<string, mixed> */
    private function row(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role->value,
            'role_label' => $u->role->label(),
            'status' => $u->status->value,
            'status_label' => $u->status->label(),
            'last_login_at' => $u->last_login_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'roles' => collect(UserRole::cases())->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]),
            'grantable' => collect(Permission::grantableToOperator())->map(fn ($p) => ['value' => $p->value, 'label' => $p->label()]),
            'operatorDefaults' => collect(Permission::forRole(UserRole::Operator))->map(fn ($p) => $p->label()),
        ];
    }
}
