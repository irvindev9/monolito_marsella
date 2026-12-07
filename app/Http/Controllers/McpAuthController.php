<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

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

    public function bundle(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if (! ($token instanceof PersonalAccessToken) || ! $token->can('accounting:mcp')) {
            return response()->json([
                'message' => 'Acceso exclusivo para clientes MCP autenticados.',
            ], 403);
        }

        $indexPath = base_path('mcp/marsella-accounting/index.js');
        $packagePath = base_path('mcp/marsella-accounting/package.json');

        if (! is_file($indexPath) || ! is_file($packagePath)) {
            return response()->json([
                'message' => 'No se encontraron los archivos del conector MCP.',
            ], 404);
        }

        $indexContent = str_replace("\r\n", "\n", file_get_contents($indexPath));
        $packageContent = str_replace("\r\n", "\n", file_get_contents($packagePath));
        $version = json_decode($packageContent, true)['version'] ?? '1.0.0';

        $indexSha = hash('sha256', $indexContent);
        $packageSha = hash('sha256', $packageContent);
        $bundleSha = hash('sha256', $indexSha.':'.$packageSha);

        return response()->json([
            'version' => $version,
            'sha256' => $bundleSha,
            'index_sha256' => $indexSha,
            'package_sha256' => $packageSha,
            'updated_at' => gmdate('c', max(filemtime($indexPath), filemtime($packagePath))),
            'files' => [
                'index.js' => $indexContent,
                'package.json' => $packageContent,
            ],
        ]);
    }
}
