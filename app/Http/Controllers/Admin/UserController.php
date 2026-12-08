<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AccountPinMail;
use App\Models\User;
use App\Services\PinGenerator;
use App\Services\UserAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class UserController extends Controller
{
    public function __construct(private PinGenerator $pins) {}

    public function index(Request $request)
    {
        $request->validate(['tab' => ['nullable', 'in:current,archive']]);
        $archived = $request->query('tab') === 'archive';
        $users = User::with('roles')->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->orderByDesc('is_active')->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users', 'archived'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'in:employee,admin'],
        ]);

        $pin = $this->pins->generate();

        // forceCreate: no changes needed in the User model's fillable list
        $user = User::forceCreate([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $pin, // hashed automatically by the model cast
            'must_change_password' => true,
        ]);
        $user->assignRole($data['role']);

        return $this->afterPin($user, $pin, false, 'Account created.');
    }

    public function resetPin(User $user)
    {
        abort_if($user->id === Auth::id() || $user->archived_at, 403);

        $pin = $this->pins->generate();
        $user->password = $pin;
        $user->must_change_password = true;
        $user->save();

        return $this->afterPin($user, $pin, true, 'New PIN generated.');
    }

    public function toggle(Request $request, User $user, UserAccessService $access)
    {
        $access->change($request->user(), $user, 'toggle');

        return back()->with('status', 'Account access updated.');
    }

    public function archive(Request $request, User $user, UserAccessService $access)
    {
        $access->change($request->user(), $user, 'archive');

        return back()->with('status', 'Account archived. Sales and activity history are preserved.');
    }

    public function restore(Request $request, User $user, UserAccessService $access)
    {
        $access->change($request->user(), $user, 'restore');

        return back()->with('status', $user->fresh()->is_active
            ? 'Account is already active. No change was made.'
            : 'Account restored as inactive. Activate it from the Current tab when access is needed.');
    }

    public function destroy(Request $request, User $user, UserAccessService $access)
    {
        return $this->archive($request, $user, $access);
    }

    /** Emails the PIN. If the email cannot be sent, the PIN is shown once on screen instead. */
    private function afterPin(User $user, string $pin, bool $isReset, string $prefix)
    {
        $roleLabel = $user->hasRole('admin') ? 'Administrator' : 'Employee';

        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if (in_array($transport, ['log', 'array'], true)) {
            return redirect()->route('admin.users.index')
                ->with('status', "{$prefix} Email delivery is disabled. Share the PIN directly.")
                ->with('new_pin', ['name' => $user->name, 'pin' => $pin]);
        }

        try {
            Mail::to($user->email)->send(
                new AccountPinMail($user->name, $user->username, $pin, $roleLabel, $isReset)
            );

            return redirect()->route('admin.users.index')
                ->with('status', "{$prefix} The PIN was emailed to {$user->email}.");
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('admin.users.index')
                ->with('error', "{$prefix} The email could not be sent (check the internet and mail settings). Give the PIN below to {$user->name} directly.")
                ->with('new_pin', ['name' => $user->name, 'pin' => $pin]);
        }
    }
}
