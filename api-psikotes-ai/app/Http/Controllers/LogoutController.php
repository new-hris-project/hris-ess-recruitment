<?php

namespace App\Http\Controllers;

use App\Http\Controllers\BaseController as BaseController;

class LogoutController extends BaseController
{

    /**
     * Logout api
     *
     * way to find personal access token, $token = hash('sha256', $token);
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
		$auth =  auth('sanctum')->user();
        $this->expiringToken($auth);
        $res = [];
        $res['message'] = "Berhasil Logout";
        $res['expired_token'] = true;
        $this->jsonTrue($res);
    }
}
