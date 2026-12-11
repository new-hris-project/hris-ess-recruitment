<?php

namespace App\Http\Middleware;

use App\Models\BiodataModel;
use Closure;
use Illuminate\Http\Request;

/**
 * HRIS asks on behalf of an employee (HRIS Leave Administration > Request Leave, the user 10-12-2026): HR picks the employee in
 * HRIS and the request runs the same ESS code as the mobile app, with the same checks and the same approval by the leader.
 *
 * Server to server, no employee token: the header X-Service-Key must equal HRIS_ESS_SERVICE_KEY (the secret HRIS also checks
 * for GET hris-ess/role-holders), else 404 like an unknown route. X-Nik is the employee; HRIS has already checked that its
 * user holds the menu button and may see that employee. BaseController::getNik returns this NIK and jsonTrue answers
 * without encryption (the caller is the HRIS server, not the app).
 */
class HrisOnBehalf
{
    /** request attribute with the employee's NIK; set only here, never from the request body */
    public const NIK = 'hris_on_behalf_nik';

    /** request attribute set for a route of the HRIS server itself (hrisOnBehalf:service, e.g. the leave of all employees): no X-Nik */
    public const SERVICE = 'hris_service_call';

    public function handle(Request $request, Closure $next, ?string $mode = null)
    {
        $key = (string) config('services.hris_ess.service_key');
        // the answer of an unknown route (the exception handler's 404, without ending the process)
        if ($key === '' || !hash_equals($key, (string) $request->header('X-Service-Key'))) {
            return response()->json(["success" => false, "message" => __('messages.errors.not_found'), "code" => 404], 404);
        }

        if ($mode === 'service') {
            $request->attributes->set(self::SERVICE, true);

            return $next($request);
        }

        $nik = trim((string) $request->header('X-Nik'));
        if (!preg_match('/^[A-Za-z0-9._-]{1,30}$/', $nik) || !BiodataModel::where('nik', $nik)->exists()) {
            return response()->json(["success" => false, "data" => [], "message" => __('domain.employee_not_found_70c437')], 404);
        }

        $request->attributes->set(self::NIK, $nik);

        return $next($request);
    }
}
