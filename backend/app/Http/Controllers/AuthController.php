<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:200', 'password' => 'required|string|max:200']);
        $email = strtolower(trim($data['email']));
        if (! Auth::attempt(['email' => $email, 'password' => $data['password'], 'active' => true])) {
            DB::table('audit_log')->insert(['action' => 'login_falhou', 'entity' => 'user', 'details' => json_encode(['email' => $email]), 'ip' => $request->ip()]);

            return response()->json(['error' => 'E-mail ou senha incorretos'], 401);
        }
        $request->session()->regenerate();
        /** @var User $user */
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('login', 'user', $user->id);

        return $user->toPublic();
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }

    public function me(Request $request)
    {
        return $request->user()->toPublic();
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current' => 'required|string',
            'next' => 'required|string|min:8|max:200',
        ], ['next.min' => 'A senha precisa ter pelo menos 8 caracteres']);
        $user = $request->user();
        if (! Hash::check($data['current'], $user->password)) {
            return response()->json(['error' => 'Senha atual incorreta'], 400);
        }
        $user->forceFill(['password' => $data['next'], 'must_change_password' => false])->save();
        Audit::log('trocou_senha', 'user', $user->id);

        return ['ok' => true];
    }
}
