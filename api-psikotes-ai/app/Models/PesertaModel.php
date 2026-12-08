<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class PesertaModel extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table;

    protected $fillable = [
        'username',
        'nama_lengkap',
        'tanggal_tes',
        'tanggal_lahir',
        'umur',
        'gender',
        'level_edukasi',
        'status_pernikahan',
        'posisi',
        'poh',
        'created_at',
        'updated_at'
    ];

    protected $hidden = [
        'password'
    ];

    public function __construct()
    {
        parent::__construct();
		$this->table = 'mst_peserta';
    }

    public function batch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('\App\Models\BatchPesertaModel', 'id_batch_peserta', 'id');
    }

    /**
     * The attempt the participant takes now: its latest (trn_psikotes_sesi, made by api-portal-recruitment), or null for an
     * account from before the attempts (then its own columns / batch are read, and answers are saved without an attempt).
     */
    public function attempt(): ?PsikotesSesiModel
    {
        if (!array_key_exists('attempt', $this->relations)) {
            $this->setRelation('attempt', PsikotesSesiModel::with('batch')->where('id_peserta', $this->id)->orderByDesc('ke')->first());
        }

        return $this->relations['attempt'];
    }

    /**
     * Where the tests given (is_cfit, is_papi, is_kraeplin, is_ist_ra, is_ist_zr) and the schedule (tanggal_awal, tanggal_akhir)
     * are read: the latest attempt (its batch, or itself), else the batch, else the participant itself.
     */
    public function setting()
    {
        if ($attempt = $this->attempt()) return $attempt->setting();

        return $this->id_batch_peserta ? $this->batch : $this;
    }

    /** The mst_soal kode_test values answered in the latest attempt (all the answers for an account without attempts). */
    public function answeredCodes(): array
    {
        $attempt = $this->attempt();
        $codes = [];
        foreach ([TrnPsikotes::class, TrnPsikotesIsi::class] as $answers) {
            $table = (new $answers)->getTable();
            $codes = array_merge($codes, \Illuminate\Support\Facades\DB::table($table)
                ->join('mst_soal', 'mst_soal.id', '=', "$table.id_soal")
                ->when($attempt, fn($q) => $q->where("$table.id_sesi", $attempt->id), fn($q) => $q->where("$table.id_peserta", $this->id))
                ->distinct()->pluck('mst_soal.kode_test')->all());
        }

        return array_values(array_unique($codes));
    }

    /** The data diri is filled for the latest attempt (each attempt fills it again: test date, age, education, position, ...). */
    public function dataDiriFilled(): bool
    {
        $source = $this->attempt() ?? $this;
        if (!($this->tanggal_lahir && $this->gender)) return false;

        return (bool) ($source->umur && $source->level_edukasi && $source->status_pernikahan && $source->posisi);
    }
}
