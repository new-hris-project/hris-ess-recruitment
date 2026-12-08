<?php

return [

	/*
	| Access check on the routes that carry `access:<key>` (App\Http\Middleware\CheckAccess), like api-hris.
	|   off     : no check
	|   log     : never blocks, logs "access would deny" for every request that enforce would refuse
	|   enforce : 403 when the user lacks the key, 503 when api-users-new cannot answer
	| Unlike api-hris the default is enforce (a missing setting must not open the routes). Use log while the access SQL is not run yet.
	*/
	'mode' => env('ACCESS_CHECK', 'enforce'),

	// How long the user's key list is kept per NIK. A revoke takes effect within this time.
	'cache_seconds' => 60,

];
