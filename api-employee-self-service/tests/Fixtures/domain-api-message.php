<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['api_localization.enabled' => true, 'app.debug' => false, 'logging.default' => 'null', 'cache.default' => 'array']);
$app->instance('user_agent', 'PostmanRuntime/domain-message-test');
$request = Illuminate\Http\Request::create('/api/_domain_fixture', 'POST', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => $argv[2], 'HTTP_ACCEPT' => 'application/json']);
$app->instance('request', $request);
register_shutdown_function(fn () => fwrite(STDERR, json_encode(['status' => http_response_code() ?: 200])));

$result = $app->make(App\Support\ApiLocale::class)->run($request, function () use ($argv, $request) {
    switch ($argv[1]) {
        case 'activity':
            $controller = new class extends App\Http\Controllers\ActivityController
            {
                public function getNik($token)
                {
                    return null;
                }
            };

            return $controller->team_activity($request);
        case 'attendance': return (new App\Http\Controllers\AttendanceController())->create_attendance($request);
        case 'medical': return (new App\Http\Controllers\MedicalController())->create_medical($request);
        case 'dinas': return (new App\Http\Controllers\DinasController())->create_dinas($request);
        case 'city': return (new App\Http\Controllers\DinasRequestController())->locations($request);
        case 'rule':
            $trip = new App\Models\TrnDinasNewModel();
            foreach (['route_type', 'trip_type', 'request_type'] as $relation) {
                $trip->setRelation($relation, null);
            }

            return ['message' => (new App\Services\DinasRuleService())->check($trip)?->getMessage()];
        case 'rule_leg':
            $trip = new App\Models\TrnDinasNewModel();
            $trip->start_date = '2026-11-03';
            $trip->end_date = '2026-11-05';
            $trip->origin_city = 'JKT';
            $trip->setRelation('route_type', (object) ['min_legs' => 1]);
            $trip->setRelation('destinations', collect([(object) ['seq' => 1, 'origin_city' => 'JKT', 'destination_city' => '', 'departure_date' => '2026-11-03', 'canceled_at' => null]]));

            return ['message' => (new ReflectionMethod(App\Services\DinasRuleService::class, 'check_legs'))->invoke(new App\Services\DinasRuleService(), $trip, true)?->getMessage()];
        case 'notification_targets': return (new App\Services\NotificationService(new App\Services\PushNotificationService()))->target_errors(['invalid']);
        case 'informance': return (new App\Http\Controllers\InformanceUploadController())->idp_actual($request);
        case 'request_messages':
            // Schema enum discovery is the external boundary, not part of message rendering.
            $form = new class extends App\Http\Requests\TraineeSelectionRequest
            {
                public function __construct()
                {
                    $this->initialize(['trainee_request_id' => 'PTR42', 'kode_universitas' => 'U42', 'domisili' => 'D42']);
                    $this->jenis_kelamin_str = $this->pendidikan_str = $this->pernah_ikut_test_str = $this->pekerjaan_orangtua_str = 'fixture';
                }
            };

            return $form->messages();
        case 'bulk_request_messages':
            $form = new class extends App\Http\Requests\TraineePsikotestUploadRequest
            {
                public function __construct()
                {
                    $this->initialize();
                    $this->status_str = 'fixture';
                }
            };

            return $form->messages();
        case 'upload': return (new App\Http\Controllers\UploadController())->upload('unused-path', base64_encode('plain text'));
        case 'sync_validation':
            $form = new App\Http\Requests\GetSyncDataSizeRequest();
            $validator = Illuminate\Support\Facades\Validator::make([], ['locations' => 'required|array']);
            try {
                (new ReflectionMethod($form, 'failedValidation'))->invoke($form, $validator);
            } catch (Illuminate\Http\Exceptions\HttpResponseException $e) {
                return $e->getResponse();
            }
            break;
        case 'medical_rule_limit':
            $valid = App\Models\TemplateMedicalDetailModel::cek_batas_klaim((object) ['batas_hari_klaim' => 5], '2026-10-20', '2026-11-03', $reason);

            return ['message' => $reason, 'valid' => $valid];
        case 'medical_rule_self':
            $valid = App\Models\TemplateMedicalDetailModel::cek_pasien((object) ['allow_self' => false], '001', null, null, '2026-11-03', [], $reason);

            return ['message' => $reason, 'valid' => $valid];
        case 'medical_rule_expense':
            $detail = (object) ['expense' => collect([(object) ['kode_expense' => 'ALLOWED']])];
            $valid = App\Models\TemplateMedicalDetailModel::cek_expense($detail, ['OTHER'], $reason);

            return ['message' => $reason, 'valid' => $valid];
    }
});
if ($result instanceof Symfony\Component\HttpFoundation\Response) {
    http_response_code($result->getStatusCode());
    echo $result->getContent();
} else {
    http_response_code(200);
    echo json_encode($result, JSON_THROW_ON_ERROR);
}
