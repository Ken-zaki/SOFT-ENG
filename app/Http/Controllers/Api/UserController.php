<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        abort_unless(request()->user()->role === 'admin', 403);

        return response()->json(User::query()->latest()->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'role' => ['required', 'in:staff,manager,admin'],
        ]);
        $data['password'] = Hash::make($data['password']);

        return response()->json(User::create($data), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'in:staff,manager,admin'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $user->update($data);

        return response()->json($user);
    }

    public function destroy(User $user): JsonResponse
    {
        abort_unless(request()->user()->role === 'admin', 403);
        $user->update(['active' => false]);

        return response()->json(['message' => 'User disabled.']);
    }
}
