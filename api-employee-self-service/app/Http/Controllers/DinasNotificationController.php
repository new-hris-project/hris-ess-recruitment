<?php

namespace App\Http\Controllers;

use App\Services\DinasRefusal;
use App\Services\DinasInboxService;
use Illuminate\Http\Request;

/**
 * The caller's own business trip inbox on mobile: only the events addressed to them. Events for Office Management are shown
 * on the HRIS web, so they are never visible here, even to a user who holds an OM seat.
 */
class DinasNotificationController extends BaseController
{
    public function index(Request $request): void
    {
        $nik = (string) $this->getNik($request->bearerToken());
        $inbox = new DinasInboxService();
        $visible = $inbox->visible($nik, false);
        $unread_count = $inbox->unread(clone $visible, $nik)->count();
        $query = (clone $visible)->orderByDesc('id');
        if ($request->query('unread') === '1') {
            $inbox->unread($query, $nik);
        }
        $page = $query->paginate(20);

        $this->jsonTrue(['data' => $inbox->present($page->getCollection(), $nik), 'unread_count' => $unread_count,
            'current_page' => $page->currentPage(), 'total_page' => $page->lastPage()]);
    }

    /** Body: ids (list of notification ids) or all = true. Only this user's own read state changes. */
    public function read(Request $request): void
    {
        $nik = (string) $this->getNik($request->bearerToken());
        $input = $request->all();
        $all = ($input['all'] ?? false) === true;
        $ids = $input['ids'] ?? null;
        if (! $all && (! is_array($ids) || $ids === [] || array_filter($ids, fn (mixed $id): bool => ! is_int($id)) !== [])) {
            $this->jsonFalse(DinasRefusal::key('notification_ids_must_be_a_list_or_all_must_be_true')->payload());
        }
        $inbox = new DinasInboxService();
        $marked = $inbox->mark_read($inbox->visible($nik, false), $nik, $all ? null : $ids);

        $this->jsonTrue(['message' => __('domain.dinas_notifications_marked_as_read'), 'marked' => $marked]);
    }
}
