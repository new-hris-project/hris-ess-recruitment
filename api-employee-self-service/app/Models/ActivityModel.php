<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActivityModel extends ParentModel
{
    protected $casts = [
        'id' => 'string',
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_activity';
    }

    /** How far ahead of today the leave form (mobile and HRIS) lets a day be picked. */
    public const DAYS_AHEAD = 30;

    /**
     * 30 days, except a leave of its own quota longer than that (hajj 45, maternity 90): also the length of the leave, times 1.5
     * because only working days are picked (weekends and holidays fall in between).
     */
    public static function daysAhead(int $max_day, bool $is_plafon_cuti): int
    {
        return self::DAYS_AHEAD + (! $is_plafon_cuti && $max_day > self::DAYS_AHEAD ? (int) ceil($max_day * 1.5) : 0);
    }
}
