<?php

namespace App\Models;

/**
 * Header medical template (versi per kode + tanggal_efektif). Dikelola di api-hris; di sini hanya dibaca untuk nama template
 * saldo karyawan.
 */
class TemplateMedicalModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_template_medical';
    }
}
