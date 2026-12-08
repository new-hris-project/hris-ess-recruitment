<?php

namespace App\Http\Controllers;

use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessController extends BaseController
{
	/** Key that lets a user read and manage other users' access. */
	const MANAGE_USER_ACCESS = 'access.admin.user_access.manage';

	/** GET /api/access/me: effective access of the logged-in user. */
	public function me(Request $request): JsonResponse
	{
		$nik = (string) $this->nik($request);
		// Use the verified token's application, never an app_name supplied in the request.
		if ($request->attributes->get('token_app_name') === 'ess_mobile') {
			Access::grantDefaultEssRole($nik);
		}

		return $this->jsonTrue(['data' => Access::summary($nik)]);
	}

	/** GET /api/access/users/{nik}: own NIK, or anyone for holders of access.admin.user_access.manage. */
	public function user(Request $request, string $nik)
	{
		$caller = (string) $this->nik($request);
		if ($nik !== $caller && !Access::has($caller, self::MANAGE_USER_ACCESS)) {
			return $this->jsonFalse("You can only view your own access", 403);
		}

		return $this->jsonTrue(['data' => Access::summary($nik)]);
	}
}
