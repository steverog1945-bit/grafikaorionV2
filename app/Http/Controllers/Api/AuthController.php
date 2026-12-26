<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Autentikasi API publik (API-5).
 *
 * - POST /api/auth/token - Verifikasi username/password, lalu TERBITKAN
 *   token Bearer baru (rotasi ATOMIK: token lama user dicabut pada
 *   commit yang sama). Body: { username, password }.
 *   Aset kembalian: `token` (plaintext, sekali saja - server hanya
 *   menyimpan SHA-256-nya di users.api_token_hash) dan `expires_at`
 *   (kedaluwarsa eksplisit, default 24 jam, config
 *   orion_api.token_masa_aktif_jam).
 * - POST /api/auth/logout - Cabut token aktif (hash + kedaluwarsa di
 *   hapus). Header: Authorization: Bearer <token>. Setelah logout token
 *   tidak bisa dipakai lagi.
 *
 * LIMIT: jalur /auth/token di-throttle api-token (5/menit per
 * username+IP, AppServiceProvider) sebagai rem kegagalan kredensial,
 * DITAMBAH hard lockout yang sama dengan /login web: 10 kegagalan dalam
 * 15 menit untuk satu username atau satu IP mengunci 15 menit (cache
 * key login_fail_ip/login_fail_user/login_lock_ip/login_lock_user dipakai
 * bersama login web). CAPTCHA
 * tetap khusus form web (API stateless tidak punya sesi); sebagai
 * gantinya API mengembalikan 429 saat terkunci.
 *
 * Tabel users tidak punya kolom email; autentikasi lewat
 * username + password. Kolom lama users.api_token (plaintext) tidak lagi
 * berfungsi: kode ini tidak pernah mencocokkannya. Pemegang token era
 * sebelum API-5 WAJIB menerima token baru lewat endpoint ini pada
 * cutover yang disetujui owner (lihat docs/API_TOKEN_CUTOVER.md).
 * Akun nonaktif (users.is_active=0) tidak bisa mint token, dan token
 * lamanya ikut mati di sisi ApiTokenService::cocokkan().
 */
class AuthController extends Controller
{
    public function __construct(private ApiTokenService $tokenService)
    {
    }

    public function generateToken(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            // min:8 tahan penuh tidak ditetapkan di sini supaya tidak
            // mengunci akun lama yang kebetulan pendek; password salah
            // tetap ditolak Hash::check dan jalur ini tak pernah bocor
            // pola panjang mana pun.
            'password' => 'required|string',
        ]);

        $ip = (string) $request->ip();
        $lower = strtolower((string) $credentials['username']);
        $lockIp = 'login_lock_ip:' . $ip;
        $lockUser = 'login_lock_user:' . $lower;

        // Lockout dipakai bersama dengan AuthController web (key cache sama),
        // jadi serangan yang bergantian lewat /login dan /api/auth/token tetap
        // berhenti. Password benar pun ditolak selama terkunci.
        if (Cache::get($lockIp) || Cache::get($lockUser)) {
            return response()->json(['error' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.'], 429);
        }

        $user = User::where('username', $credentials['username'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password) || !$user->is_active) {
            $failIpKey = 'login_fail_ip:' . $ip;
            $failUserKey = 'login_fail_user:' . $lower;
            $failsIp = (int) Cache::get($failIpKey, 0) + 1;
            $failsUser = (int) Cache::get($failUserKey, 0) + 1;
            Cache::put($failIpKey, $failsIp, now()->addMinutes(15));
            Cache::put($failUserKey, $failsUser, now()->addMinutes(15));
            if ($failsIp >= 10) {
                Cache::put($lockIp, now()->toIso8601String(), now()->addMinutes(15));
            }
            if ($failsUser >= 10) {
                Cache::put($lockUser, now()->toIso8601String(), now()->addMinutes(15));
            }

            return response()->json(['error' => 'Username atau password salah.'], 401);
        }

        // Sukses: reset counter kegagalan (sama seperti login web).
        Cache::forget('login_fail_ip:' . $ip);
        Cache::forget('login_fail_user:' . $lower);

        $hasil = $this->tokenService->terbitkan($user);

        return response()->json([
            'status'  => 'success',
            'token'   => $hasil['token'],
            'user'    => [
                'id'       => $user->id_user,
                'username' => $user->username,
                'role'     => optional($user->role)->nama_role,
            ],
            'expires_at' => $hasil['expires_at']->toISOString(),
        ]);
    }

    public function logout(Request $request)
    {
        $this->tokenService->cabut($request->user());

        return response()->json(['status' => 'success', 'message' => 'Token API dicabut.']);
    }
}
