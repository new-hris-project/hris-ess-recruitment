<?php

namespace App\Models;

/** Setting koreksi kehadiran per perusahaan (docs/sql/2026-11-09-mst-setting-attendance.sql). */
class SettingAttendanceModel extends ParentModel
{
    protected $primaryKey = 'kode_perusahaan';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_mst.'mst_setting_attendance';
    }
}
