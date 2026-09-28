<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'username' => ['required', 'string', 'max:50', 'unique:users,username'],
        'password' => ['required', Password::defaults()],
    ]);

        $user = User::create([
        'name' => $data['name'],
        'username' => $data['username'],
        'password' => Hash::make($data['password']),
    ]);

        $user->assignRole('employee');

        return redirect()->route('admin.users.create')
            ->with('status', 'Employee account created.');
    }
}