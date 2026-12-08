<?php

namespace App\Http\Middleware;

use App\Models\PesertaModel;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ValidateBearerToken
{
    public function handle($request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!$token) {
            return redirect('/expired');
        }

        $token_ = explode('|', $token);

        $id = $token_[0];

        $peserta = PesertaModel::with('batch')->where('id', $id)->first();

        $id_search = explode('|', $peserta->token);

        if (!$peserta || $peserta->id != $id || $token != $peserta->token || Carbon::parse($peserta->login_at)->addMinutes((int) $peserta->token_lifetime) < Carbon::now()) {
            return redirect()->route('expired');
        }

        if (isset($peserta->setting()->tanggal_akhir) && !Carbon::now()->lt(Carbon::parse($peserta->setting()->tanggal_akhir))) {
             return redirect()->route('lewat');
        }

        return $next($request);
    }

    private function failed_auth($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => true,
                "data" => [],
                "message" => "Request token can't be empty"
            ];
            return response()->json($res, 401);
        }

    }
}
