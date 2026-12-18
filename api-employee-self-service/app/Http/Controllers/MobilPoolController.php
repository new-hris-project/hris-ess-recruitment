<?php

namespace App\Http\Controllers;

use App\Services\MobilPoolRefusal;
use App\Services\MobilPoolService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Mobil Pool of mobile ESS (the user, 18-12-2026). The employee is the one of the token.
 * - GET   mobil_pool/form?id_dinas=: the locations that have pool cars and the one to start with
 * - GET   mobil_pool?id_dinas=&status=: the requests from the menu Mobil Pool, or those of one trip
 * - GET   mobil_pool/detail?id=
 * - POST  mobil_pool {id_dinas?, kode_lokasi, tanggal, jam_mulai, jam_selesai, tujuan, jumlah_penumpang, jumlah_mobil}
 * - PATCH mobil_pool/cancel {id}
 */
class MobilPoolController extends BaseController
{
	public function form(Request $request): void
	{
		$this->jsonTrue(['data' => $this->answer(fn () => $this->service($request)->form($this->id_dinas($request)))]);
	}

	public function list(Request $request): void
	{
		$status = in_array($request->input('status'), ['pending', 'approved', 'rejected', 'canceled'], true) ? $request->input('status') : null;
		$this->jsonTrue(['data' => $this->answer(fn () => $this->service($request)->list($this->id_dinas($request), $status))]);
	}

	public function detail(Request $request): void
	{
		$this->jsonTrue(['data' => $this->answer(fn () => $this->service($request)->detail((int) $request->input('id')))]);
	}

	public function create(Request $request): void
	{
		$data = $this->answer(fn () => $this->service($request)->create($request->only(['kode_lokasi', 'tanggal', 'jam_mulai', 'jam_selesai', 'tujuan', 'jumlah_penumpang', 'jumlah_mobil']), $this->id_dinas($request)));
		$this->jsonTrue(['message' => __(!empty($data['waiting_trip']) ? 'domain.mobil_pool_sent_after_trip' : 'domain.mobil_pool_sent'), 'data' => $data]);
	}

	public function cancel(Request $request): void
	{
		$data = $this->answer(fn () => $this->service($request)->cancel((int) $request->input('id')));
		$this->jsonTrue(['message' => __('domain.mobil_pool_canceled'), 'data' => $data]);
	}

	private function id_dinas(Request $request): ?string
	{
		$id = trim((string) $request->input('id_dinas', ''));

		return $id === '' ? null : $id;
	}

	private function service(Request $request): MobilPoolService
	{
		$nik = (string) $this->getNik((string) $request->bearerToken());
		if ($nik === '') {
			$this->jsonFalse(__('domain.mobil_pool_not_available'), 401);
		}

		return new MobilPoolService($nik);
	}

	/** a refusal goes out with its own message; HRIS not reachable is 503 */
	private function answer(callable $work): mixed
	{
		try {
			return $work();
		} catch (MobilPoolRefusal $e) {
			$this->jsonFalse($e->getMessage(), $e->getCode() ?: 422);
		} catch (RuntimeException) {
			$this->jsonFalse(__('domain.mobil_pool_not_available'), 503);
		}
	}
}
