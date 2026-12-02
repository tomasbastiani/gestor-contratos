<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $users = User::where('company_id', $request->user()->company_id)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'daily_digest', 'created_at']);

        return response()->json(['data' => $users]);
    }

    public function store(UserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::create(array_merge($data, [
            'company_id' => $request->user()->company_id,
            'email' => strtolower($data['email']),
            'password' => Hash::make($data['password']),
        ]));

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'is_active', 'daily_digest'])], 201);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'is_active', 'daily_digest'])]);
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);
        $data = $request->validated();
        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        $user->update($data);

        return response()->json(['data' => $user->only(['id', 'name', 'email', 'role', 'is_active', 'daily_digest'])]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);
        // No se borran usuarios con historia: se desactivan.
        $user->update(['is_active' => false]);
        $user->tokens()->delete();

        return response()->json(['message' => 'Usuario desactivado.']);
    }

    /** Lista simple para asignar responsables (owner y operadores). */
    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => User::where('company_id', $request->user()->company_id)
            ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role'])]);
    }
}
