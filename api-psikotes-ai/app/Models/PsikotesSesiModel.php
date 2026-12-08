<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Table trn_psikotes_sesi: one attempt of a participant (made by api-portal-recruitment: a recruitment psikotes, a retest, another
 * PTK, or a batch). The participant logs in on, and saves its answers to, its latest attempt (id_sesi on trn_psikotes /
 * trn_psikotes_isi); older attempts stay as history. A batch attempt reads the tests and the schedule from its batch.
 */
class PsikotesSesiModel extends Model
{
    protected $table = 'trn_psikotes_sesi';

    protected $fillable = ['tanggal_tes', 'umur', 'level_edukasi', 'status_pernikahan', 'posisi', 'poh'];

    public function batch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(BatchPesertaModel::class, 'id_batch_peserta', 'id');
    }

    /** Where the tests given (is_*) and the schedule (tanggal_awal, tanggal_akhir) are read: the batch, or this attempt. */
    public function setting()
    {
        return $this->id_batch_peserta && $this->batch ? $this->batch : $this;
    }

    /**
     * The folder of this attempt's camera photos under psikotes_foto/ (config psikotes.photo_path), one sub-folder per test code;
     * api-portal-recruitment reads the same path (its PsikotesSesiModel::photoFolder()).
     */
    public function photoFolder(): string
    {
        $safe = fn($value) => preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $value);
        $base = $this->id_batch_peserta
            ? 'batch/' . $safe($this->id_batch_peserta) . '/' . $safe($this->id_peserta)
            : 'ptk/' . $safe($this->kode_ptk ?: 'no-ptk') . '/' . $safe($this->kode_candidate ?: $this->id_peserta);

        return "$base/attempt-" . (int) $this->ke;
    }
}
