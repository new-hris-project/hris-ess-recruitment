<?php

namespace App\Http\Middleware;

use App\Models\TrnCandidatePersonalAccessTokenModel;
use Closure;
use Illuminate\Http\Request;

/**
 * Candidate routes of this service (change password, logout, me): the bearer must be a live candidate token
 * ("id|token") of a usable account. Unlike Portal 2, a temporary password is let through, so it can be changed.
 * The token row is put on the request as "candidate_token".
 */
class ValidateCandidateToken
{
	public function handle(Request $request, Closure $next)
	{
		if (!$request->bearerToken()) {
			return response()->json(['success' => false, 'expired_token' => true, 'data' => [], 'message' => "Request token can't be empty"], 401);
		}

		$token = TrnCandidatePersonalAccessTokenModel::findValid($request->bearerToken());
		if (!$token) {
			return response()->json(['success' => false, 'expired_token' => false, 'data' => [], 'message' => 'Token Invalid'], 401);
		}

		$token->forceFill(['last_used_at' => now(resolve('app_timezone'))])->save();
		$request->attributes->set('candidate_token', $token);

		return $next($request);
	}
}
