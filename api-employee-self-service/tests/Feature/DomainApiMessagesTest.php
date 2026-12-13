<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DomainApiMessagesTest extends TestCase
{
    #[DataProvider('messages')]
    public function test_domain_producers_localize_messages_and_keep_their_response_shapes(string $scenario, string $locale, int $status, string $message): void
    {
        $process = new Process([PHP_BINARY, base_path('tests/Fixtures/domain-api-message.php'), $scenario, $locale], base_path(), ['APP_ENV' => 'testing']);
        $process->setTimeout(20);
        $process->mustRun();
        $body = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($status, json_decode($process->getErrorOutput(), true, 512, JSON_THROW_ON_ERROR)['status']);
        if ($scenario === 'notification_targets') {
            $this->assertSame(['targets.0' => [$message]], $body);
        } elseif ($scenario === 'sync_validation') {
            $this->assertSame([$message], $body['data']['locations']);
            $this->assertFalse($body['success']);
        } elseif ($scenario === 'bulk_request_messages') {
            $this->assertSame($message, $body['data.*.trainee_id']);
            $this->assertStringContainsString(':input', $body['data.*.status']);
            $this->assertStringContainsString('fixture', $body['data.*.status']);
        } elseif ($scenario === 'request_messages') {
            $this->assertSame($message, $body['trainee_request_id']);
            $this->assertSame($locale === 'en' ? 'GPA is required' : 'IPK Wajib Diisi', $body['ipk.required']);
        } else {
            $this->assertSame($message, $body['message']);
            if (in_array($scenario, ['activity', 'dinas', 'city', 'informance'], true)) {
                $this->assertFalse($body['success']);
            }
            if ($scenario === 'upload') {
                $this->assertSame(['success' => false, 'path' => '', 'message' => $message], $body);
            }
            if ($scenario === 'attendance') {
                $this->assertSame(['date', 'time_in', 'time_out', 'deskripsi'], array_keys($body['errors']));
            }
            if ($scenario === 'medical') {
                $this->assertArrayHasKey('kode_medical_type', $body['errors']);
            }
            if (str_starts_with($scenario, 'medical_rule_')) {
                $this->assertFalse($body['valid']);
            }
        }
    }

    public static function messages(): array
    {
        $cases = [
            'activity' => [400, 'NIK is required', 'NIK wajib diisi'],
            'attendance' => [422, 'Validation error', 'Kesalahan validasi'],
            'medical' => [422, 'Validation error', 'Kesalahan validasi'],
            'dinas' => [400, 'This feature has moved to the new business trip request. Please update the app to the latest version.', 'Fitur ini telah dipindahkan ke pengajuan perjalanan dinas baru. Silakan perbarui aplikasi ke versi terbaru.'],
            'city' => [400, 'City is required', 'Kota wajib diisi'],
            'rule' => [200, 'Trip type, route type and request type are required', 'Jenis perjalanan, jenis rute, dan jenis pengajuan wajib diisi'],
            'rule_leg' => [200, 'Destination 1: origin city, destination city and departure date are required', 'Tujuan 1: kota asal, kota tujuan, dan tanggal keberangkatan wajib diisi'],
            'notification_targets' => [200, 'targets.0 must be an object.', 'targets.0 harus berupa objek.'],
            'informance' => [422, 'Target is required.', 'Target wajib diisi.'],
            'request_messages' => [200, 'Trainee request ID PTR42 is not registered', 'trainee request id PTR42 Tidak terdaftar'],
            'upload' => [200, "Failed upload file format text/plain doesn't support", 'Gagal mengunggah file, format text/plain tidak didukung'],
            'sync_validation' => [400, 'The field locations is required and must be array data of locations', 'Kolom locations wajib diisi dan harus berupa daftar lokasi'],
            'medical_rule_limit' => [200, 'The receipt must not be older than 5 days', 'Usia kuitansi tidak boleh melebihi 5 hari'],
            'medical_rule_self' => [200, 'This medical type cannot be claimed for yourself', 'Jenis pengobatan ini tidak dapat diklaim untuk diri sendiri'],
            'medical_rule_expense' => [200, 'Expense OTHER is not covered by this medical type', 'Biaya OTHER tidak ditanggung oleh jenis pengobatan ini'],
            'bulk_request_messages' => [200, 'Trainee ID :input is not registered', 'Trainee ID :input tidak terdaftar'],
        ];
        $result = [];
        foreach ($cases as $scenario => [$status, $english, $indonesian]) {
            $result["$scenario en"] = [$scenario, 'en', $status, $english];
            $result["$scenario id"] = [$scenario, 'id', $status, $indonesian];
        }

        return $result;
    }
}
