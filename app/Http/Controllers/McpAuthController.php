<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class McpAuthController extends Controller
{
    public function start()
    {
        $deviceCode = Str::random(64);
        $userCode = strtoupper(Str::random(8));

        Cache::put("mcp_device:{$deviceCode}", [
            'status' => 'pending',
            'user_code' => $userCode,
        ], now()->addMinutes(10));

        Cache::put("mcp_code:{$userCode}", $deviceCode, now()->addMinutes(10));

        return response()->json([
            'device_code' => $deviceCode,
            'user_code' => $userCode,
            'verification_url' => url("/admin/mcp-authorize?code={$userCode}"),
            'expires_in' => 600,
        ]);
    }

    public function approve(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string',
        ]);

        $user = $request->user();
        if (! $user || $user->role_id !== 1) {
            abort(403);
        }

        $code = strtoupper(trim($validated['code']));
        $deviceCode = Cache::pull("mcp_code:{$code}");

        if (! $deviceCode) {
            return response()->json(['message' => 'El código expiró o no es válido.'], 404);
        }

        $entry = Cache::get("mcp_device:{$deviceCode}");
        if (! $entry) {
            return response()->json(['message' => 'La solicitud de autorización ha expirado.'], 404);
        }

        $token = $user->createToken('marsella-accounting-mcp', ['accounting:mcp'])->plainTextToken;

        Cache::put("mcp_device:{$deviceCode}", [
            'status' => 'approved',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ], now()->addMinutes(3));

        return response()->json([
            'message' => 'Acceso MCP autorizado correctamente. Ya puedes volver a tu asistente.',
        ]);
    }

    public function poll(Request $request)
    {
        $validated = $request->validate([
            'device_code' => 'required|string',
        ]);

        $deviceCode = $validated['device_code'];
        $entry = Cache::get("mcp_device:{$deviceCode}");

        if (! $entry) {
            return response()->json(['status' => 'expired'], 404);
        }

        if (($entry['status'] ?? null) === 'approved') {
            Cache::forget("mcp_device:{$deviceCode}");

            return response()->json([
                'status' => 'approved',
                'token' => $entry['token'],
                'user' => $entry['user'],
            ]);
        }

        return response()->json(['status' => 'pending']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'authenticated' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_id' => $user->role_id,
            ],
        ]);
    }
}
