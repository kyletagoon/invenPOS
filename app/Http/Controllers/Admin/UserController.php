<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PinGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Sale;
use App\Models\StockMovement;

class UserController extends Controller
{
    public function __construct(private PinGenerator $pins) {}

    public function index()
    {
        $users = User::with('roles')->orderBy('name')->paginate(15);

        return view('admin.users.index', compact('users'));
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
        ]);

        $pin = $this->pins->generate();

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password' => $pin, // hashed automatically by the model cast
        ]);
        $user->assignRole('employee');

        return redirect()->route('admin.users.index')
            ->with('new_pin', ['name' => $user->name, 'pin' => $pin]);
    }

    public function resetPin(User $user)
    {
        abort_if($user->hasRole('admin'), 403);

        $pin = $this->pins->generate();
        $user->password = $pin;
        $user->save();

        return back()->with('new_pin', ['name' => $user->name, 'pin' => $pin]);
    }

    public function toggle(User $user)
    {
       abort_if($user->id === Auth::id(), 403);

        $user->is_active = ! $user->is_active;
        $user->save();

        return back()->with('status', $user->name . ($user->is_active ? ' activated.' : ' deactivated.'));
    }

    public function destroy(User $user)
{
    abort_if($user->hasRole('admin') || $user->id === Auth::id(), 403);

    if (Sale::where('user_id', $user->id)->exists()
        || StockMovement::where('user_id', $user->id)->exists()) {
        return back()->with('error', "{$user->name} has sales history and can't be deleted. Deactivate the account instead.");
    }

    $user->delete();

    return back()->with('status', "{$user->name} deleted.");
}
}