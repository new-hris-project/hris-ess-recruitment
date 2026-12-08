<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\GoldenTicketModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Who a mobile user may create a business trip for: only themselves (a guest trip is sponsored by the user too). Dinas Special
 * Access and "create for all" are HRIS web only (api-hris DinasSpecialAccessService); the mobile API reads no role and no
 * pair, so the checks are a plain comparison and GET employee_option lists the user alone, which makes the app hide its
 * "Employee" choice.
 */
class DinasSpecialAccessService
{
    public function allowed_niks(string $requester_nik): array
    {
        return $requester_nik === '' ? [] : [$requester_nik];
    }

    public function can_request_for(string $requester_nik, string $target_nik): bool
    {
        return $requester_nik !== '' && $target_nik === $requester_nik;
    }

    public function options_for(string $requester_nik, string $text = '', int $page = 1, int $limit = 50): LengthAwarePaginator
    {
        $query = BiodataModel::whereIn('nik', $this->allowed_niks($requester_nik));
        if ($text !== '') {
            $query->where(static fn (Builder $q): Builder => $q->where('nik', 'like', '%'.$text.'%')->orWhere('nama', 'like', '%'.$text.'%'));
        }
        $data = $query->orderBy('nama')->orderBy('nik')->paginate($limit, ['nik', 'nama'], 'page', $page);
        $tickets = GoldenTicketModel::where('active', 1)->where('for_dinas', 1)->whereIn('nik', $data->getCollection()->pluck('nik'))->pluck('nik')->all();
        $data->setCollection($data->getCollection()->map(static fn (BiodataModel $row): array => [
            'nik' => (string) $row->nik, 'nama' => $row->nama, 'is_golden_ticket' => in_array((string) $row->nik, $tickets, true),
        ]));

        return $data;
    }
}
